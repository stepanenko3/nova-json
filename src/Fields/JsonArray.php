<?php

namespace Stepanenko3\NovaJson\Fields;

use Laravel\Nova\Fields\Field;
use Laravel\Nova\Fields\SupportsDependentFields;
use Laravel\Nova\Http\Requests\NovaRequest;

class JsonArray extends Field
{
    use ResolvesRowFields;
    use SupportsDependentFields;

    public Field $field;

    public $component = 'nova-json-array-field';

    public function field(Field $field): self
    {
        $this->field = $field;

        return $this;
    }

    public function fill(NovaRequest $request, $model)
    {
        return $this->fillAttribute($request, $this->attribute, $model, $this->attribute);
    }

    /**
     * Fills each value through the field. Called by fill() for this field, and by a
     * parent JsonRepeatable when this field is nested in one of its rows.
     */
    public function fillAttribute(NovaRequest $request, $requestAttribute, $model, $attribute): mixed
    {
        if (isset($this->fillCallback)) {
            return parent::fillAttribute($request, $requestAttribute, $model, $attribute);
        }

        $model->{$attribute} = null;

        $rows = $this->rowsFromRequest($request, $requestAttribute, onlyArrays: false);
        $rowsRequest = new NovaRequest($rows);

        foreach (array_keys($rows) as $index) {
            $this->field->fillAttribute(
                request: $rowsRequest,
                requestAttribute: (string) $index,
                model: $model,
                attribute: "{$attribute}->{$index}",
            );
        }

        return null;
    }

    public function getRules(NovaRequest $request): array
    {
        return $this->nestedRules($request, $this->attribute);
    }

    /** This field's rules and its value field's rules, keyed under $key (e.g. "items.*.tags"). */
    public function nestedRules(NovaRequest $request, string $key): array
    {
        return array_merge(
            [$key => $this->rulesOf($this, $request)],
            $this->childRules($this->field, $request, "{$key}.*"),
        );
    }

    public function jsonSerialize(): array
    {
        return array_merge(parent::jsonSerialize(), [
            'field' => $this->serializeRowField($this->field, app(NovaRequest::class)),
        ]);
    }
}
