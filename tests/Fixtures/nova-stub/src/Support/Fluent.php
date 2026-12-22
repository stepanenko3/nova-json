<?php

namespace Laravel\Nova\Support;

use Illuminate\Support\Arr;

/** Test stub of Nova's Fluent: forceFill() sets "a->b" keys as nested values. */
class Fluent extends \Illuminate\Support\Fluent
{
    public function forceFill($attributes)
    {
        foreach ($attributes as $key => $value) {
            Arr::set($this->attributes, str_replace('->', '.', $key), $value);
        }

        return $this;
    }
}
