<?php

namespace Stepanenko3\NovaJson\Tests\Unit;

use Laravel\Nova\Fields\Boolean;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Http\Requests\NovaRequest;
use Stepanenko3\NovaJson\Fields\JsonArray;
use Stepanenko3\NovaJson\Fields\JsonRepeatable;
use Stepanenko3\NovaJson\Tests\TestCase;

class JsonRepeatableTest extends TestCase
{
    public function test_it_fills_rows_through_each_child_field(): void
    {
        $model = $this->model(['items' => [['name' => 'old']]]);

        JsonRepeatable::make('Items', 'items')
            ->fields([Text::make('Name', 'name'), Boolean::make('Active', 'active')])
            ->fill($this->request(['items' => [
                ['name' => 'a', 'active' => '1'],
                ['name' => 'b', 'active' => '0'],
            ]]), $model);

        $this->assertSame([
            ['name' => 'a', 'active' => true],
            ['name' => 'b', 'active' => false],
        ], $model->items);
    }

    public function test_it_fills_a_json_path_attribute(): void
    {
        $model = $this->model(['data' => ['type' => 'x', 'options' => [['label' => 'old']]]]);

        JsonRepeatable::make('Options', 'data->options')
            ->fields([Text::make('Label', 'label')])
            ->fill($this->request(['data->options' => [['label' => 'new']]]), $model);

        $this->assertSame(['type' => 'x', 'options' => [['label' => 'new']]], $model->data);
    }

    public function test_removing_every_row_clears_the_attribute(): void
    {
        $model = $this->model(['items' => [['name' => 'old']]]);

        JsonRepeatable::make('Items', 'items')
            ->fields([Text::make('Name', 'name')])
            ->fill($this->request([]), $model);

        $this->assertNull($model->items);
    }

    // PR #27: a JsonRepeatable inside a JsonRepeatable copied its rows from the request
    // as they came, skipping its own child fields (and their casts).
    public function test_a_nested_repeatable_fills_its_rows_through_its_own_child_fields(): void
    {
        $model = $this->model();

        JsonRepeatable::make('Items', 'items')
            ->fields([
                Text::make('Title', 'title'),
                JsonRepeatable::make('Links', 'links')->fields([
                    Text::make('Url', 'url'),
                    Boolean::make('Blank', 'blank'),
                ]),
            ])
            ->fill($this->request(['items' => [
                ['title' => 'One', 'links' => [
                    ['url' => '/1', 'blank' => '1', 'junk' => 'not a field'],
                    ['url' => '/2', 'blank' => '0'],
                ]],
                ['title' => 'Two'],
            ]]), $model);

        $this->assertSame([
            ['title' => 'One', 'links' => [
                ['url' => '/1', 'blank' => true],
                ['url' => '/2', 'blank' => false],
            ]],
            ['title' => 'Two', 'links' => null],
        ], $model->items);
    }

    public function test_a_json_array_inside_a_repeatable_fills_through_its_field(): void
    {
        $model = $this->model();

        JsonRepeatable::make('Items', 'items')
            ->fields([
                JsonArray::make('Flags', 'flags')->field(Boolean::make('Flag', 'flag')),
            ])
            ->fill($this->request(['items' => [['flags' => ['1', '0']]]]), $model);

        $this->assertSame([['flags' => [true, false]]], $model->items);
    }

    public function test_rules_cover_child_fields(): void
    {
        $rules = JsonRepeatable::make('Items', 'items')
            ->rules(['array'])
            ->fields([
                Text::make('Name', 'name')->rules(['required']),
                Text::make('Note', 'note')->rules(fn () => ['max:10']),
            ])
            ->getRules(new NovaRequest());

        $this->assertSame([
            'items' => ['array'],
            'items.*.name' => ['required'],
            'items.*.note' => ['max:10'],
        ], $rules);
    }

    // PR #27: rules of a nested repeatable's own children were lost.
    public function test_rules_cover_nested_repeatables_and_arrays(): void
    {
        $rules = JsonRepeatable::make('Items', 'items')
            ->fields([
                JsonRepeatable::make('Links', 'links')->rules(['array', 'max:3'])->fields([
                    Text::make('Url', 'url')->rules(['required', 'url']),
                ]),
                JsonArray::make('Tags', 'tags')->field(Text::make('Tag', 'tag')->rules(['string'])),
            ])
            ->getRules(new NovaRequest());

        $this->assertSame([
            'items' => [],
            'items.*.links' => ['array', 'max:3'],
            'items.*.links.*.url' => ['required', 'url'],
            'items.*.tags' => [],
            'items.*.tags.*' => ['string'],
        ], $rules);
    }

    public function test_fill_using_is_honoured(): void
    {
        $model = $this->model();

        JsonRepeatable::make('Items', 'items')
            ->fields([Text::make('Name', 'name')])
            ->fillUsing(fn ($request, $model, $attribute) => $model->{$attribute} = ['custom'])
            ->fill($this->request(['items' => [['name' => 'a']]]), $model);

        $this->assertSame(['custom'], $model->items);
    }

    // #35: a child field's default() is sent to the form so new rows start with it,
    // on the update form too (Nova only resolves defaults for create requests).
    public function test_child_defaults_are_serialized_for_new_rows(): void
    {
        $field = JsonRepeatable::make('Items', 'items')->fields([
            Text::make('Name', 'name')->default('My default value'),
            Text::make('Code', 'code')->default(fn () => 'generated'),
            Text::make('Note', 'note'),
        ]);

        $fields = json_decode(json_encode($field), true)['fields'];

        $this->assertSame(['My default value', 'generated', null], array_column($fields, 'rowDefault'));
        $this->assertSame(['name', 'code', 'note'], array_column($fields, 'attribute'));
    }

    public function test_json_array_serializes_its_field_default(): void
    {
        $field = JsonArray::make('Tags', 'tags')->field(Text::make('Tag', 'tag')->default('new'));

        $this->assertSame('new', json_decode(json_encode($field), true)['field']['rowDefault']);
    }
}
