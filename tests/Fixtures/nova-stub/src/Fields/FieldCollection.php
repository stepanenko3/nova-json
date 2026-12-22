<?php

namespace Laravel\Nova\Fields;

use Illuminate\Support\Collection;

/** Test stub of Nova's FieldCollection. */
class FieldCollection extends Collection
{
    public function resolve($resource): static
    {
        $this->each->resolve($resource);

        return $this;
    }
}
