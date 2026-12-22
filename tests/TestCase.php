<?php

namespace Stepanenko3\NovaJson\Tests;

use Illuminate\Database\Eloquent\Model;
use Laravel\Nova\Http\Requests\NovaRequest;
use Orchestra\Testbench\TestCase as Orchestra;

/**
 * Laravel Nova is not installed in tests: tests/Fixtures/nova-stub stands in for the
 * few Nova classes this package uses (see its Field for what it mirrors).
 */
abstract class TestCase extends Orchestra
{
    protected function setUp(): void
    {
        parent::setUp();

        NovaRequest::$creating = false;
        $this->app->instance(NovaRequest::class, new NovaRequest());
    }

    /** A model with JSON columns, filled the way Nova fills it (no database needed). */
    protected function model(array $attributes = []): Model
    {
        return (new class extends Model
        {
            protected $guarded = [];

            protected $casts = ['data' => 'array', 'items' => 'array'];
        })->forceFill($attributes);
    }

    /** A request as Nova builds it from the form's FormData. */
    protected function request(array $input, array $files = []): NovaRequest
    {
        return NovaRequest::create('/nova-api/posts', 'POST', $input, [], $files);
    }
}
