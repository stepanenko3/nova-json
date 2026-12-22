<?php

namespace Laravel\Nova\Fields;

use Illuminate\Support\Facades\Storage;

/** Test stub of Nova's Image: URL callbacks are closures bound to the field, as in Nova. */
class Image extends File
{
    public $component = 'image-field';

    public function __construct($name, $attribute = null, ?string $disk = null, ?callable $storageCallback = null)
    {
        parent::__construct($name, $attribute, $disk, $storageCallback);

        $this->thumbnailUrlCallback = function () {
            return $this->value ? Storage::disk($this->disk)->url($this->value) : null;
        };
        $this->previewUrlCallback = $this->thumbnailUrlCallback;
    }
}
