# Nova JSON Field

[![Latest Version on Packagist](https://img.shields.io/packagist/v/stepanenko3/nova-json.svg?style=flat-square)](https://packagist.org/packages/stepanenko3/nova-json)
[![Total Downloads](https://img.shields.io/packagist/dt/stepanenko3/nova-json.svg?style=flat-square)](https://packagist.org/packages/stepanenko3/nova-json)
[![License](https://poser.pugx.org/stepanenko3/nova-json/license)](https://packagist.org/packages/stepanenko3/nova-json)

![screenshot of field](screenshots/field.png)

## Description

The `JSON` field wrapper allows you to specify multiple fields which will be resolved into a single model attribute. This allows you to validate every information you store inside a json column seperately.

## Features

- Fields for JSON keys
- Array of fields
- Repeatable field groups, as panels or as a table (`->table()`)
- `dependsOn()` between fields of one row
- File and image fields in rows
- Works with Tabs

## Requirements

- `php: ^8.1`
- `laravel/nova: ^5.0`

For Laravel Nova 4 use the previous major version of this package.

## Installation

```bash
# Install the package
composer require stepanenko3/nova-json
```

## Usage

```php
use Stepanenko3\NovaJson\Fields\JsonArray;
use Stepanenko3\NovaJson\Fields\JsonRepeatable;
...

JsonArray::make('Mails', 'mails->main')
    ->fullWidth()
    ->rules([
        'required',
        'array',
        'between:1,10',
    ])
    ->field(
        field: Email::make('Email', 'value')
            ->fullWidth()
            ->rules([
                'required',
                'email:rfc,dns',
            ]),
    ),

JsonRepeatable::make('Mails For Countries', 'mails->countries')
    ->fullWidth()
    ->rules([
        'required',
        'array',
        'between:1,10',
    ])
    ->fields([
        Country::make('Country', 'country')
            ->fullWidth()
            ->rules([
                'required',
            ]),

        JsonArray::make('Mails', 'mails')
            ->fullWidth()
            ->rules([
                'required',
                'array',
                'between:1,10',
            ])
            ->field(
                field: Email::make('Email', 'value')
                    ->fullWidth()
                    ->rules([
                        'required',
                        'email:rfc,dns',
                    ]),
            ),
    ]),
```

### Row fields

- `->default()` on a row field fills that field in every row added with "Add Row".
- To open the create form with some empty rows, give the repeatable a default: `JsonRepeatable::make(...)->default([[], [], []])`.
- `->readonly()` on a `JsonRepeatable` / `JsonArray` hides "Add Row" and the delete buttons and makes its rows read-only.
- Row fields may use arrow notation to reach nested keys of a row: `Text::make('Name', 'attributes->name')`.
- A `JsonRepeatable` or `JsonArray` may be nested in a `JsonRepeatable` row; its own row fields and rules apply.
- Keys of a stored row that no row field covers are kept when the row is saved again.
- Row fields are submitted under a row key, not the row's position (`data->gallery[row-3][photo]`), so a row keeps its errors and files when rows above it are deleted. Give row fields their rules with `->rules()`; they are checked as `data->gallery.*.photo`.

### Table layout

`->table()` shows the rows of a `JsonRepeatable` as a table: one column per row field, with the field names as headers, on the form and on the detail page. It suits rows of a few short fields (Text, Number, Boolean, Select).

```php
JsonRepeatable::make('Lines', 'data->lines')
    ->table()
    ->fields([
        Text::make('Name', 'name')->rules('required'),
        Number::make('Qty', 'qty'),
        Boolean::make('Active', 'active'),
    ]),
```

### `dependsOn()` in a row

A row field may depend on other fields **of the same row**: its keys name row fields, and the callback gets that row's values. It runs on create and update forms.

```php
JsonRepeatable::make('Addresses', 'data->addresses')
    ->fields([
        Select::make('Country', 'country')->options(['UA' => 'Ukraine', 'PL' => 'Poland']),

        Text::make('City', 'city')
            ->readonly()
            ->dependsOn(['country'], function (Text $field, NovaRequest $request, FormData $formData) {
                if ($formData->country) {
                    $field->readonly(false);
                }
            }),
    ]),
```

Nova's own sync endpoints only know top-level fields, so row fields sync through the package's route, `PATCH /nova-vendor/stepanenko3/nova-json/{resource}/sync/{resourceId?}`. It runs under Nova's API middleware and checks the user may create or update the resource. A row field cannot depend on a field outside its row.

### File and image fields in rows

`File`, `Image` and the other Nova file fields work in `JsonRepeatable` rows: the stored path goes into the row (`{"caption": "...", "photo": "abc.png"}`), the form and detail page show each row's own file or preview, and a row keeps its file when the form is saved again, even after rows above it were deleted.

```php
JsonRepeatable::make('Gallery', 'data->gallery')
    ->fields([
        Text::make('Caption', 'caption'),
        Image::make('Photo', 'photo')->disk('public')->prunable(),
    ]),
```

Limits:

- The file of a row cannot be deleted or downloaded on its own: Nova's delete and download routes only know top-level fields. Replace it by uploading another file, or delete the row.
- With `->prunable()`, a replaced file is deleted from the disk after the model is saved. Files of deleted rows stay on the disk.
- File fields in a `JsonArray` are not supported; use a `JsonRepeatable` with one field.

## The Big Example

The tabs below are Nova 5's own (`Laravel\Nova\Tabs\Tab`).

```php
use Stepanenko3\NovaJson\Fields\JsonArray;
use Stepanenko3\NovaJson\Fields\JsonRepeatable;
use Laravel\Nova\Tabs\Tab; // Nova 5's own tabs
...

Tab::group('JSON', [
    Tab::make('Address', [
        Text::make('Country', 'settings->address->country')
            ->rules([
                'required',
            ]),

        Text::make('City', 'settings->address->city')
            ->readonly()
            ->rules([
                'required',
            ])
            ->dependsOn(
                attributes: ['settings->address->country'],
                mixin: function (Text $field, NovaRequest $request, FormData $formData) {
                    if ($formData->{'settings->address->country'}) {
                        $field->readonly(false);
                    }
                },
            ),

        Text::make('Street', 'settings->address->street')
            ->readonly()
            ->rules([
                'required',
            ])
            ->dependsOn(
                attributes: ['settings->address->city'],
                mixin: function (Text $field, NovaRequest $request, FormData $formData) {
                    if ($formData->{'settings->address->city'}) {
                        $field->readonly(false);
                    }
                },
            ),

        Heading::make('Location'),

        Text::make('Latitude', 'settings->address->location->latitude')
            ->readonly()
            ->rules([
                'required',
            ])
            ->dependsOn(
                attributes: ['settings->address->city'],
                mixin: function (Text $field, NovaRequest $request, FormData $formData) {
                    if ($formData->{'settings->address->city'}) {
                        $field->readonly(false);
                    }
                },
            ),

        Text::make('Longitude', 'settings->address->location->longitude')
            ->readonly()
            ->rules([
                'required',
            ])
            ->dependsOn(
                attributes: ['settings->address->city'],
                mixin: function (Text $field, NovaRequest $request, FormData $formData) {
                    if ($formData->{'settings->address->city'}) {
                        $field->readonly(false);
                    }
                },
            ),
    ]),
    Tab::make('Brand', [
        Color::make('Primary Color', 'settings->brand->colors->primary')
            ->rules([
                'required',
            ]),

        Color::make('Secondary Color', 'settings->brand->colors->secondary')
            ->rules([
                'required',
            ]),
    ]),
    Tab::make('Links', [
        Text::make('Website', 'settings->links->website')
            ->rules(['required', 'string', 'nullable', 'min:3', 'url']),

        Text::make('iOS', 'settings->links->ios')
            ->rules(['string', 'nullable', 'min:3', 'url']),

        Text::make('Android', 'settings->links->android')
            ->rules(['string', 'nullable', 'min:3', 'url']),
    ]),
    Tab::make('Mailing', [
        JsonArray::make('Mails', 'settings->mails->main')
            ->fullWidth()
            ->rules([
                'required',
                'array',
                'between:1,10',
            ])
            ->field(
                field: Email::make('Email', 'value')
                    ->fullWidth()
                    ->rules([
                        'required',
                        'email:rfc,dns',
                    ]),
            ),

        JsonRepeatable::make('Mails For Countries', 'settings->mails->countries')
            ->fullWidth()
            ->rules([
                // 'required',
                'array',
                'between:1,10',
            ])
            ->fields([
                Country::make('Country', 'country')
                    ->fullWidth()
                    ->rules([
                        'required',
                    ]),

                JsonArray::make('Mails', 'mails')
                    ->fullWidth()
                    ->rules([
                        'required',
                        'array',
                        'between:1,10',
                    ])
                    ->field(
                        field: Email::make('Email', 'value')
                            ->fullWidth()
                            ->rules([
                                'required',
                                'email:rfc,dns',
                            ]),
                    ),
            ]),
    ]),
    Tab::make('Tiles', [
        JsonRepeatable::make('Tiles', 'settings->tiles')
            ->fullWidth()
            ->stacked()
            ->rules([
                'required',
                'array',
                'between:2,1000',
            ])
            ->fields([
                Number::make('count', 'count')
                    ->fullWidth()
                    ->rules([
                        'required',
                        'numeric',
                        'between:0,100',
                    ]),

                Number::make('height', 'height')
                    ->fullWidth()
                    ->step(0.01)
                    ->rules([
                        'required',
                        'numeric',
                        'between:0,100',
                    ]),

                BooleanGroup::make('Settings', 'settings')
                    ->fullWidth()
                    ->options([
                        'display' => 'Display',
                        'primary' => 'Primary',
                    ]),
            ]),
    ]),
    Tab::make('Demo', [
        JsonRepeatable::make('Layouts', 'settings->layouts')
            ->fullWidth()
            ->stacked()
            ->rules([
                'required',
                'array',
                'max:3',
            ])
            ->fields([
                Currency::make('Currency', 'value1')
                    ->fullWidth()
                    ->rules(['required', 'in:100,200,300,400,500']),

                Currency::make('Currency 2', 'value2')
                    ->fullWidth()
                    ->rules(['required', 'in:100,200,300,400,500']),

                BooleanGroup::make('Demo', 'demo')
                    ->fullWidth()
                    ->options([
                        'demo' => 'Demo',
                        'demo2' => 'Demo2',
                    ]),

                Markdown::make('Demo2', 'demo2')
                    ->fullWidth(),

                JsonArray::make('Demo3', 'demo3')
                    ->fullWidth()
                    ->field(
                        field: Text::make('Value', 'value')
                            ->fullWidth(),
                    ),

                JsonArray::make('Demo4', 'demo4')
                    ->fullWidth()
                    ->field(
                        JsonRepeatable::make('Value', 'value')
                            ->fullWidth()
                            ->rules([
                                'required',
                                'array',
                                'max:3',
                            ])
                            ->fields([
                                Currency::make('Currency', 'value1')
                                    ->fullWidth()->rules(['required', 'in:100,200,300,400,500']),

                                Currency::make('Currency 2', 'value2')
                                    ->fullWidth()->rules(['required', 'in:100,200,300,400,500']),
                            ]),
                    ),
            ]),
    ]),
]),
```

## Stored json data

```json
{
    "mails": {
        "main": [
            "demo@gmail.com"
        ],
        "countries": [
            {
                "mails": [
                    "demo1@gmail.com",
                    "demo2@gmail.com"
                ],
                "country": "UA"
            },
            {
                "mails": [
                    "demo3@gmail.com"
                ],
                "country": "AS"
            }
        ]
    },
    "brand": {
        "colors": {
            "secondary": "#b1dd8c",
            "primary": "#d95000"
        }
    },
    "tiles": [
        {
            "settings": {
                "primary": false,
                "display": true
            },
            "count": "3",
            "height": "2"
        },
        {
            "settings": {
                "primary": true,
                "display": true
            },
            "count": "1",
            "height": "0.75"
        }
    ],
    "address": {
        "street": "Maidan",
        "city": "Kyiv",
        "country": "Ukraine",
        "location": {
            "longitude": "200",
            "latitude": "100"
        }
    },
    "links": {
        "android": null,
        "ios": null,
        "website": "https:\/\/laravel.com\/"
    }
}
```

## Screenshots

![screenshot of field](screenshots/field-dark.png)
![screenshot of field](screenshots/field-detail.png)
![screenshot of field](screenshots/field-index.png)
![screenshot of field](screenshots/field-mobile.png)

## Credits

- [Artem Stepanenko](https://github.com/stepanenko3)

## Contributing

Thank you for considering contributing to this package! Please create a pull request with your contributions with detailed explanation of the changes you are proposing.

## License

This package is open-sourced software licensed under the [MIT license](LICENSE.md).
