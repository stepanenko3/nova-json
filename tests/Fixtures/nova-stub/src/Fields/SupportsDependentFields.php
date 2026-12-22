<?php

namespace Laravel\Nova\Fields;

// Test stub. In Nova 5, Field itself has no dependsOn(): each field class opts in with this trait.
trait SupportsDependentFields
{
    public array $fieldDependencies = [];

    public function dependsOn(Field|array|string $attributes, callable|string $mixin): static
    {
        $this->fieldDependencies[] = ['attributes' => $attributes, 'mixin' => $mixin];

        return $this;
    }
}
