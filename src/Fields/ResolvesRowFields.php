<?php

namespace Stepanenko3\NovaJson\Fields;

use Closure;
use Laravel\Nova\Fields\Field;
use Laravel\Nova\Http\Requests\NovaRequest;

/** What JsonRepeatable and JsonArray share about the fields inside their rows. */
trait ResolvesRowFields
{
    /** The submitted rows of $requestAttribute, keyed by their index. */
    protected function rowsFromRequest(NovaRequest $request, string $requestAttribute, bool $onlyArrays = true): array
    {
        $rows = $request[$requestAttribute] ?? [];

        if (! is_array($rows)) {
            return [];
        }

        return $onlyArrays ? array_filter($rows, 'is_array') : $rows;
    }

    protected function rulesOf(Field $field, NovaRequest $request): mixed
    {
        return is_callable($field->rules) ? call_user_func($field->rules, $request) : $field->rules;
    }

    /** A row field's rules under $key; nested JsonRepeatable / JsonArray fields add their own children's. */
    protected function childRules(Field $field, NovaRequest $request, string $key): array
    {
        if ($field instanceof JsonRepeatable || $field instanceof JsonArray) {
            return $field->nestedRules($request, $key);
        }

        return [$key => $this->rulesOf($field, $request)];
    }

    /**
     * A row field as the form gets it, plus `rowDefault`: its default() value, which the
     * form puts in rows the user adds. Nova itself resolves defaults only on create forms.
     */
    protected function serializeRowField(Field $field, NovaRequest $request): array
    {
        $default = $field->defaultCallback ?? null;

        return array_merge($field->jsonSerialize(), [
            'rowDefault' => $default instanceof Closure ? call_user_func($default, $request) : $default,
        ]);
    }
}
