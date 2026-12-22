<?php

namespace Laravel\Nova\Fields;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Nova\Http\Requests\NovaRequest;

/**
 * Test stub of Nova's File field: the default storage callback stores the upload under
 * the field's own attribute, fillAttribute() skips a missing upload and returns a
 * closure when it replaces a file of a prunable field, and the preview / thumbnail
 * callbacks are closures bound to the field (as in Nova's Image).
 */
class File extends Field
{
    public $component = 'file-field';

    public $disk = 'public';

    public $storageCallback;

    public $thumbnailUrlCallback;

    public $previewUrlCallback;

    public $deleteCallback;

    public $deletable = true;

    public $prunable = false;

    public function __construct($name, $attribute = null, ?string $disk = null, ?callable $storageCallback = null)
    {
        parent::__construct($name, $attribute);

        $this->disk = $disk ?? $this->disk;

        $this->storageCallback = $storageCallback ?? function ($request, $model, $attribute, $requestAttribute) {
            return [$this->attribute => $this->retrieveFileFromRequest($request, $requestAttribute)->store('files', $this->disk)];
        };

        $this->deleteCallback = function () {
            if ($this->value) {
                Storage::disk($this->disk)->delete($this->value);
            }
        };

        $this->thumbnailUrlCallback = fn () => null;
        $this->previewUrlCallback = fn () => null;
    }

    public function prunable($prunable = true): static
    {
        $this->prunable = $prunable;

        return $this;
    }

    protected function fillAttribute(NovaRequest $request, string $requestAttribute, object $model, string $attribute): mixed
    {
        if (is_null($this->retrieveFileFromRequest($request, $requestAttribute))) {
            return null;
        }

        $hasExistingFile = ! is_null($this->value);

        $result = call_user_func($this->storageCallback, $request, $model, $attribute, $requestAttribute, $this->disk, 'files');

        if ($result instanceof Closure) {
            return $result;
        }

        if (! is_array($result)) {
            return $model->{$attribute} = $result;
        }

        foreach ($result as $key => $value) {
            $model->{$key} = $value;
        }

        if ($this->prunable && $hasExistingFile) {
            return fn () => call_user_func($this->deleteCallback);
        }

        return null;
    }

    protected function retrieveFileFromRequest(Request $request, string $requestAttribute): ?UploadedFile
    {
        $file = $request->file($requestAttribute);

        return ! is_null($file) && $file->isValid() ? $file : null;
    }

    public function resolveThumbnailUrl()
    {
        return call_user_func($this->thumbnailUrlCallback, $this->value, $this->disk, $this->resource);
    }

    public function resolvePreviewUrl(): ?string
    {
        return call_user_func($this->previewUrlCallback, $this->value, $this->disk, $this->resource);
    }

    public function jsonSerialize(): array
    {
        return array_merge(parent::jsonSerialize(), [
            'thumbnailUrl' => $this->resolveThumbnailUrl(),
            'previewUrl' => $this->resolvePreviewUrl(),
            'downloadable' => ! empty($this->value),
            'deletable' => $this->deletable,
        ]);
    }
}
