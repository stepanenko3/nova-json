<?php

namespace Stepanenko3\NovaJson\Fields;

use Closure;
use Illuminate\Support\Arr;
use Laravel\Nova\Fields\Field;
use Laravel\Nova\Fields\FieldCollection;
use Laravel\Nova\Fields\File;
use Laravel\Nova\Fields\SupportsDependentFields;
use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Support\Fluent;
use Laravel\Nova\Util;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class JsonRepeatable extends Field
{
    use ResolvesRowFields;
    use SupportsDependentFields;

    /**
     * Form key of a row's index in the stored value, sent by the form for rows that were
     * already saved: their stored values (e.g. a file not uploaded again) are kept.
     */
    public const ORIGIN = '__origin';

    public $fields;

    public $component = 'nova-json-repeatable-field';

    /** Show the rows as a table (one column per field) instead of stacked panels. */
    public bool $table = false;

    public function fields(array $fields): self
    {
        $this->fields = new FieldCollection($fields);

        return $this;
    }

    public function table(bool $table = true): self
    {
        $this->table = $table;

        return $this;
    }

    protected function resolveAttribute($resource, $attribute): mixed
    {
        return Util::value(data_get($resource, str_replace('->', '.', $attribute)));
    }

    public function fill(NovaRequest $request, $model)
    {
        return $this->fillAttribute($request, $this->attribute, $model, $this->attribute);
    }

    /**
     * Fills each row through the child fields, into a row of its own, then stores the
     * rows. Called by fill() for this field, and by a parent JsonRepeatable / JsonArray
     * when this field is nested in one of its rows. Returns the child fields' after-save
     * callbacks (e.g. a File field pruning the file it replaced) as one callback.
     */
    public function fillAttribute(NovaRequest $request, $requestAttribute, $model, $attribute): mixed
    {
        if (isset($this->fillCallback)) {
            return parent::fillAttribute($request, $requestAttribute, $model, $attribute);
        }

        $stored = data_get($model, str_replace('->', '.', $attribute));
        $stored = is_array($stored) ? array_values($stored) : [];

        $rows = [];
        $callbacks = [];

        foreach ($this->rowsFromRequest($request, $requestAttribute) as $row) {
            $origin = $row[static::ORIGIN] ?? null;
            unset($row[static::ORIGIN]);

            $rowModel = new Fluent(
                is_numeric($origin) && is_array($stored[(int) $origin] ?? null) ? $stored[(int) $origin] : [],
            );
            $rowRequest = $this->rowRequest($row);

            foreach ($this->fields as $field) {
                $callback = $field->fillAttribute(
                    request: $rowRequest,
                    requestAttribute: $field->attribute,
                    model: $rowModel,
                    attribute: $field->attribute,
                );

                if ($callback instanceof Closure) {
                    $callbacks[] = $callback;
                }
            }

            $rows[] = $this->rowAttributes($rowModel);
        }

        $value = $rows === [] ? null : $rows;

        method_exists($model, 'forceFill')
            ? $model->forceFill([$attribute => $value])
            : $model->{$attribute} = $value;

        return $callbacks === [] ? null : static function () use ($callbacks): void {
            foreach ($callbacks as $callback) {
                $callback();
            }
        };
    }

    public function getRules(NovaRequest $request): array
    {
        return $this->nestedRules($request, $this->attribute);
    }

    /** This field's rules and its child fields' rules, keyed under $key (e.g. "items.*.links"). */
    public function nestedRules(NovaRequest $request, string $key): array
    {
        $rules = [$key => $this->rulesOf($this, $request)];

        foreach ($this->fields as $field) {
            $rules = array_merge($rules, $this->childRules($field, $request, "{$key}.*.{$field->attribute}"));
        }

        return $rules;
    }

    /** Names row fields by their own name in validation messages ("The Url field ..."). */
    public function getValidationAttributeNames(NovaRequest $request): array
    {
        return array_merge(parent::getValidationAttributeNames($request), $this->nestedAttributeNames($this->attribute));
    }

    public function nestedAttributeNames(string $key): array
    {
        $names = [];

        foreach ($this->fields as $field) {
            $childKey = "{$key}.*.{$field->attribute}";

            if (! empty($field->name)) {
                $names[$childKey] = $field->name;
            }

            if ($field instanceof self) {
                $names = array_merge($names, $field->nestedAttributeNames($childKey));
            }
        }

        return $names;
    }

    /** What every row field gets on the form, also after a dependsOn sync of that field. */
    public function rowFieldOverrides(NovaRequest $request): array
    {
        return array_merge(
            ['stacked' => true, 'fullWidth' => true, 'compact' => true],
            $this->table ? ['withLabel' => false] : [],
            $this->isReadonly($request) ? ['readonly' => true] : [],
        );
    }

    /** The JsonRepeatable at $path (attributes, outermost first) among $fields and their rows. */
    public static function findIn(iterable $fields, array $path): ?self
    {
        $field = null;

        foreach ($path as $attribute) {
            $field = collect($fields)->first(
                static fn ($candidate) => $candidate instanceof self && $candidate->attribute === $attribute,
            );

            if ($field === null) {
                return null;
            }

            $fields = $field->fields ?? [];
        }

        return $field;
    }

    /** The values of one row in a dependsOn sync payload ("items[row-1][country]" => "country"). */
    public static function rowInput(array $input, string $row): array
    {
        $prefix = "{$row}[";
        $values = [];

        foreach ($input as $key => $value) {
            if (is_string($key) && str_starts_with($key, $prefix) && str_ends_with($key, ']')) {
                $values[substr($key, strlen($prefix), -1)] = $value;
            }
        }

        return $values;
    }

    public function jsonSerialize(): array
    {
        $request = app(NovaRequest::class);

        return array_merge(parent::jsonSerialize(), [
            'fields' => $this->fields?->map(fn (Field $field) => $this->serializeRowField($field, $request))->values()->all(),
            'table' => $this->table,
            'rowOverrides' => $this->rowOverrides(),
        ]);
    }

    /**
     * Per stored row, what its fields need beyond the row's value: preview URLs of file
     * fields, and the same for repeatables nested in the row.
     */
    public function rowOverrides(): array
    {
        if (! is_array($this->value) || ! $this->fields) {
            return [];
        }

        $fields = $this->fields->filter(
            static fn ($field) => $field instanceof self || (class_exists(File::class) && $field instanceof File),
        );

        $overrides = [];

        foreach ($fields as $field) {
            foreach ($this->value as $index => $row) {
                if (! is_array($row)) {
                    continue;
                }

                // Resolved in place, not on a clone: Nova's file callbacks (e.g. Image's
                // thumbnail) are closures bound to the field itself.
                $field->resolve($row, $field->attribute);

                $overrides[$index][$field->attribute] = $field instanceof self
                    ? ['rowOverrides' => $field->rowOverrides()]
                    : ['thumbnailUrl' => $field->resolveThumbnailUrl(), 'previewUrl' => $field->resolvePreviewUrl()];
            }

            $field->value = null;
            $field->resource = null;
        }

        return $overrides;
    }

    /** A request with one row's input, its uploads in the files bag where file fields look. */
    protected function rowRequest(array $row): NovaRequest
    {
        [$input, $files] = static::splitUploads($row);

        return new NovaRequest($input, [], [], [], $files);
    }

    protected static function splitUploads(array $values): array
    {
        $input = [];
        $files = [];

        foreach ($values as $key => $value) {
            if ($value instanceof UploadedFile) {
                $files[$key] = $value;
            } elseif (is_array($value)) {
                [$input[$key], $nested] = static::splitUploads($value);

                if ($nested !== []) {
                    $files[$key] = $nested;
                }
            } else {
                $input[$key] = $value;
            }
        }

        return [$input, $files];
    }

    /** A filled row; keys a field set with arrow notation ("attributes->name") are nested. */
    protected function rowAttributes(Fluent $row): array
    {
        $attributes = $row->getAttributes();

        foreach ($attributes as $key => $value) {
            if (is_string($key) && str_contains($key, '->')) {
                unset($attributes[$key]);
                Arr::set($attributes, str_replace('->', '.', $key), $value);
            }
        }

        return $attributes;
    }
}
