<?php

namespace Laravel\Nova\Fields;

use Laravel\Nova\Http\Requests\NovaRequest;

/** Like Nova's Boolean: stores a real bool, whatever string the form sent. */
class Boolean extends Field
{
    public $component = 'boolean-field';

    protected function fillAttributeFromRequest(NovaRequest $request, string $requestAttribute, object $model, string $attribute)
    {
        if (isset($request[$requestAttribute])) {
            $this->fillModelWithData($model, filter_var($request[$requestAttribute], FILTER_VALIDATE_BOOLEAN), $attribute);
        }
    }
}
