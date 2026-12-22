<?php

namespace Laravel\Nova\Fields;

use Closure;
use Illuminate\Support\Str;
use JsonSerializable;
use Laravel\Nova\Http\Requests\NovaRequest;

/**
 * Test-only stand-in for the parts of Nova's Field that nova-json relies on:
 * filling (fillUsing / fillAttribute / fillAttributeFromRequest), rules, defaults,
 * readonly and serialization. The behaviour follows Nova's Field; it is not Nova.
 */
abstract class Field implements JsonSerializable
{
    public $component;

    public $name;

    public $attribute;

    public $value;

    public $resource;

    public $resolveCallback;

    public $fillCallback;

    protected $defaultCallback;

    public $readonlyCallback;

    public $rules = [];

    public $creationRules = [];

    public $updateRules = [];

    public $meta = [];

    public function __construct($name, $attribute = null, ?callable $resolveCallback = null)
    {
        $this->name = $name;
        $this->attribute = $attribute ?? str_replace(' ', '_', Str::lower($name));
    }

    public static function make(...$arguments): static
    {
        return new static(...$arguments);
    }

    public function rules($rules): static
    {
        $this->rules = ($rules instanceof Closure || is_array($rules)) ? $rules : func_get_args();

        return $this;
    }

    public function default($callback): static
    {
        $this->defaultCallback = $callback;

        return $this;
    }

    public function readonly($callback = true): static
    {
        $this->readonlyCallback = $callback;

        return $this;
    }

    public function fillUsing($fillCallback): static
    {
        $this->fillCallback = $fillCallback;

        return $this;
    }

    public function isReadonly(NovaRequest $request): bool
    {
        return (bool) value($this->readonlyCallback, $request);
    }

    public function resolve($resource, ?string $attribute = null): void
    {
        $this->resource = $resource;
        $this->value = $this->resolveAttribute($resource, $attribute ?? $this->attribute);
    }

    public function getValidationAttributeNames(NovaRequest $request): array
    {
        return [$this->attribute => $this->name];
    }

    protected function resolveAttribute($resource, string $attribute): mixed
    {
        return data_get($resource, str_replace('->', '.', $attribute));
    }

    public function fill(NovaRequest $request, $model)
    {
        return $this->fillInto($request, $model, $this->attribute);
    }

    public function fillInto(NovaRequest $request, $model, $attribute, $requestAttribute = null)
    {
        return $this->fillAttribute($request, $requestAttribute ?? $this->attribute, $model, $attribute);
    }

    protected function fillAttribute(NovaRequest $request, string $requestAttribute, object $model, string $attribute)
    {
        if (isset($this->fillCallback)) {
            return call_user_func($this->fillCallback, $request, $model, $attribute, $requestAttribute);
        }

        return $this->fillAttributeFromRequest($request, $requestAttribute, $model, $attribute);
    }

    protected function fillAttributeFromRequest(NovaRequest $request, string $requestAttribute, object $model, string $attribute)
    {
        if ($request->exists($requestAttribute)) {
            $this->fillModelWithData($model, $request[$requestAttribute], $attribute);
        }
    }

    protected function fillModelWithData(object $model, mixed $value, string $attribute): void
    {
        $model->forceFill([Str::replace('.', '->', $attribute) => $value]);
    }

    public function getRules(NovaRequest $request): array
    {
        return [
            $this->attribute => is_callable($this->rules) ? call_user_func($this->rules, $request) : $this->rules,
        ];
    }

    protected function resolveDefaultValue(NovaRequest $request): mixed
    {
        if ($request->isCreateOrAttachRequest()) {
            if (is_null($this->value) && $this->defaultCallback instanceof Closure) {
                return call_user_func($this->defaultCallback, $request);
            }

            return $this->defaultCallback;
        }

        return null;
    }

    public function jsonSerialize(): array
    {
        $request = app(NovaRequest::class);

        return array_merge([
            'attribute' => $this->attribute,
            'component' => $this->component,
            'name' => $this->name,
            'readonly' => $this->isReadonly($request),
            'validationKey' => $this->attribute,
            'value' => $this->value ?? $this->resolveDefaultValue($request),
        ], $this->meta);
    }
}
