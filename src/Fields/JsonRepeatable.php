<?php

namespace Stepanenko3\NovaJson\Fields;

use Laravel\Nova\Fields\Field;
use Laravel\Nova\Fields\FieldCollection;
use Laravel\Nova\Fields\SupportsDependentFields;
use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Util;

class JsonRepeatable extends Field
{
    use ResolvesRowFields;
    use SupportsDependentFields;

    public $fields;

    public $component = 'nova-json-repeatable-field';

    public function fields(array $fields): self
    {
        $this->fields = new FieldCollection($fields);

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
     * Fills each row through the child fields. Called by fill() for this field, and by a
     * parent JsonRepeatable / JsonArray when this field is nested in one of its rows.
     */
    public function fillAttribute(NovaRequest $request, $requestAttribute, $model, $attribute): mixed
    {
        if (isset($this->fillCallback)) {
            return parent::fillAttribute($request, $requestAttribute, $model, $attribute);
        }

        $model->{$attribute} = null;

        foreach ($this->rowsFromRequest($request, $requestAttribute) as $index => $row) {
            $rowRequest = new NovaRequest($row);

            foreach ($this->fields as $field) {
                $field->fillAttribute(
                    request: $rowRequest,
                    requestAttribute: $field->attribute,
                    model: $model,
                    attribute: "{$attribute}->{$index}->{$field->attribute}",
                );
            }
        }

        return null;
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

    public function jsonSerialize(): array
    {
        $request = app(NovaRequest::class);

        return array_merge(parent::jsonSerialize(), [
            'fields' => $this->fields?->map(fn (Field $field) => $this->serializeRowField($field, $request))->values()->all(),
        ]);
    }
}
