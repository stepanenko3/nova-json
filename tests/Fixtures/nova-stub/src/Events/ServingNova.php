<?php

namespace Laravel\Nova\Events;

/**
 * Test-only stand-in for Laravel\Nova\Events\ServingNova.
 */
class ServingNova
{
    public function __construct(public $app = null, public $request = null) {}
}
