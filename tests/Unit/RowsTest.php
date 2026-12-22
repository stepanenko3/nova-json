<?php

namespace Stepanenko3\NovaJson\Tests\Unit;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Nova\Fields\Image;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Http\Requests\NovaRequest;
use Stepanenko3\NovaJson\Fields\JsonRepeatable;
use Stepanenko3\NovaJson\Tests\TestCase;

/** Rows filled one by one: uploads (#32), stored rows kept by origin, table (#13), dependsOn sync helpers (#19). */
class RowsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    private function gallery(): JsonRepeatable
    {
        return JsonRepeatable::make('Gallery', 'data->gallery')->fields([
            Text::make('Caption', 'caption'),
            Image::make('Photo', 'photo'),
        ]);
    }

    // #32: the upload reached the row field (it was dropped with the sub-request) and is
    // stored in the row (Nova's File stores under its own attribute, i.e. on the model).
    public function test_an_image_uploaded_in_a_row_is_stored_in_that_row(): void
    {
        $model = $this->model();

        $this->gallery()->fill($this->request(
            ['data->gallery' => ['row-1' => ['caption' => 'Sea']]],
            ['data->gallery' => ['row-1' => ['photo' => UploadedFile::fake()->image('sea.jpg')]]],
        ), $model);

        $row = $model->data['gallery'][0];
        $this->assertSame('Sea', $row['caption']);
        Storage::disk('public')->assertExists($row['photo']);
        $this->assertArrayNotHasKey('photo', $model->getAttributes(), 'not stored on the model itself');
    }

    // #32: a stored row keeps what the form does not send again (the file it already has),
    // found by its index in the stored value, also after rows were reordered or deleted.
    public function test_stored_rows_keep_their_files_by_origin(): void
    {
        $model = $this->model(['data' => ['gallery' => [
            ['caption' => 'A', 'photo' => 'files/a.jpg', 'extra' => 'kept'],
            ['caption' => 'B', 'photo' => 'files/b.jpg'],
            ['caption' => 'C', 'photo' => 'files/c.jpg'],
        ]]]);

        $this->gallery()->fill($this->request(['data->gallery' => [
            'row-9' => ['caption' => 'C2', JsonRepeatable::ORIGIN => '2'],
            'row-4' => ['caption' => 'A2', JsonRepeatable::ORIGIN => '0'],
            'row-7' => ['caption' => 'New'],
        ]]), $model);

        $this->assertSame([
            ['caption' => 'C2', 'photo' => 'files/c.jpg'],
            ['caption' => 'A2', 'photo' => 'files/a.jpg', 'extra' => 'kept'],
            ['caption' => 'New'],
        ], $model->data['gallery']);
    }

    public function test_replacing_a_prunable_file_returns_the_after_save_callback(): void
    {
        Storage::disk('public')->put('files/old.jpg', 'x');
        $model = $this->model(['data' => ['gallery' => [['photo' => 'files/old.jpg']]]]);

        $field = JsonRepeatable::make('Gallery', 'data->gallery')->fields([
            tap(Image::make('Photo', 'photo')->prunable(), fn ($image) => $image->value = 'files/old.jpg'),
        ]);

        $callback = $field->fill($this->request(
            ['data->gallery' => ['row-1' => [JsonRepeatable::ORIGIN => '0']]],
            ['data->gallery' => ['row-1' => ['photo' => UploadedFile::fake()->image('new.jpg')]]],
        ), $model);

        $this->assertIsCallable($callback);
        $callback();
        Storage::disk('public')->assertMissing('files/old.jpg');
    }

    public function test_uploads_reach_a_repeatable_nested_in_a_row(): void
    {
        $model = $this->model();

        JsonRepeatable::make('Sections', 'data->sections')->fields([
            JsonRepeatable::make('Gallery', 'gallery')->fields([Image::make('Photo', 'photo')]),
        ])->fill($this->request(
            ['data->sections' => ['row-1' => ['gallery' => ['row-2' => ['x' => '']]]]],
            ['data->sections' => ['row-1' => ['gallery' => ['row-2' => ['photo' => UploadedFile::fake()->image('n.jpg')]]]]],
        ), $model);

        Storage::disk('public')->assertExists($model->data['sections'][0]['gallery'][0]['photo']);
    }

    // #32: preview URLs of each stored row's file go to the form and detail page.
    public function test_row_overrides_carry_each_stored_files_preview(): void
    {
        $field = JsonRepeatable::make('Sections', 'data->sections')->fields([
            Image::make('Photo', 'photo'),
            JsonRepeatable::make('Gallery', 'gallery')->fields([Image::make('Photo', 'photo')]),
        ]);
        $field->resolve($this->model(['data' => ['sections' => [
            ['photo' => 'files/a.jpg', 'gallery' => [['photo' => 'files/g.jpg']]],
            ['photo' => null],
        ]]]));

        $overrides = json_decode(json_encode($field), true)['rowOverrides'];
        $url = fn ($path) => Storage::disk('public')->url($path);

        $this->assertSame($url('files/a.jpg'), $overrides[0]['photo']['thumbnailUrl']);
        $this->assertNull($overrides[1]['photo']['previewUrl']);
        $this->assertSame($url('files/g.jpg'), $overrides[0]['gallery']['rowOverrides'][0]['photo']['previewUrl']);
        $this->assertNull($field->fields[0]->value, 'the row field is left unresolved');
    }

    // #13
    public function test_table_is_serialized(): void
    {
        $this->assertFalse(json_decode(json_encode($this->gallery()), true)['table']);
        $this->assertTrue(json_decode(json_encode($this->gallery()->table()), true)['table']);
    }

    public function test_validation_messages_name_row_fields(): void
    {
        $names = JsonRepeatable::make('Items', 'items')->fields([
            Text::make('Title', 'title'),
            JsonRepeatable::make('Links', 'links')->fields([Text::make('Url', 'url')]),
        ])->getValidationAttributeNames(new NovaRequest());

        $this->assertSame([
            'items' => 'Items',
            'items.*.title' => 'Title',
            'items.*.links' => 'Links',
            'items.*.links.*.url' => 'Url',
        ], $names);
    }

    // #19: what RowFieldSyncController uses.
    public function test_find_in_follows_the_path_of_repeatables(): void
    {
        $links = JsonRepeatable::make('Links', 'links')->fields([Text::make('Url', 'url')]);
        $fields = [Text::make('Name', 'name'), JsonRepeatable::make('Items', 'data->items')->fields([$links])];

        $this->assertSame($links, JsonRepeatable::findIn($fields, ['data->items', 'links']));
        $this->assertNull(JsonRepeatable::findIn($fields, ['data->items', 'missing']));
        $this->assertNull(JsonRepeatable::findIn($fields, ['name']));
    }

    public function test_row_input_takes_one_rows_values_under_their_field_names(): void
    {
        $this->assertSame(['country' => 'UA', 'attributes->x' => 1], JsonRepeatable::rowInput([
            'items[row-1][country]' => 'UA',
            'items[row-1][attributes->x]' => 1,
            'items[row-2][country]' => 'PL',
            'editing' => 'true',
        ], 'items[row-1]'));
    }

    public function test_row_field_overrides(): void
    {
        $request = new NovaRequest();

        $this->assertSame(['stacked' => true, 'fullWidth' => true, 'compact' => true], $this->gallery()->rowFieldOverrides($request));
        $this->assertSame(
            ['stacked' => true, 'fullWidth' => true, 'compact' => true, 'withLabel' => false, 'readonly' => true],
            $this->gallery()->table()->readonly()->rowFieldOverrides($request),
        );
    }
}
