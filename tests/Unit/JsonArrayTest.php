<?php

namespace Stepanenko3\NovaJson\Tests\Unit;

use Laravel\Nova\Fields\Boolean;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Http\Requests\NovaRequest;
use Stepanenko3\NovaJson\Fields\JsonArray;
use Stepanenko3\NovaJson\Tests\TestCase;

class JsonArrayTest extends TestCase
{
    public function test_it_fills_each_value_through_its_field(): void
    {
        $model = $this->model(['data' => ['mails' => ['old@x.test']]]);

        JsonArray::make('Flags', 'data->flags')
            ->field(Boolean::make('Flag', 'flag'))
            ->fill($this->request(['data->flags' => ['1', '0']]), $model);

        $this->assertSame(['mails' => ['old@x.test'], 'flags' => [true, false]], $model->data);
    }

    public function test_rules(): void
    {
        $rules = JsonArray::make('Mails', 'mails')
            ->rules(['array', 'between:1,10'])
            ->field(Text::make('Email', 'value')->rules(['email']))
            ->getRules(new NovaRequest());

        $this->assertSame(['mails' => ['array', 'between:1,10'], 'mails.*' => ['email']], $rules);
    }
}
