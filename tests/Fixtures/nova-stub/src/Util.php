<?php

namespace Laravel\Nova;

/** Test stub of Nova's Util::value(): unwraps backed enums, leaves other values as they are. */
class Util
{
    public static function value(mixed $value): mixed
    {
        return $value instanceof \BackedEnum ? $value->value : $value;
    }
}
