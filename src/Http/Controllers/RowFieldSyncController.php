<?php

namespace Stepanenko3\NovaJson\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Laravel\Nova\Http\Requests\NovaRequest;
use Stepanenko3\NovaJson\Fields\JsonRepeatable;

/**
 * dependsOn for a field in a JsonRepeatable row. Nova's own sync endpoints only look at
 * the resource's top-level fields, so a row field's form sends its sync request here
 * (its syncEndpoint), with the row's values under their form names. This finds the
 * row field's definition, runs its dependsOn with the row's values under the field
 * names it depends on, and answers like Nova does, with the row's names put back.
 */
class RowFieldSyncController extends Controller
{
    public function __invoke(NovaRequest $request): JsonResponse
    {
        $updating = $request->isUpdateOrUpdateAttachedRequest();

        if ($updating) {
            $resource = $request->findResourceOrFail($request->route('resourceId'));
            $resource->authorizeToUpdate($request);
            $fields = $resource->updateFields($request);
        } else {
            $resource = $request->newResource();
            $resource::authorizeToCreate($request);
            $fields = $resource->creationFields($request);
        }

        $repeatable = JsonRepeatable::findIn($fields, (array) json_decode((string) $request->query('jsonPath'), true));
        $field = $repeatable?->fields->first(static fn ($field) => $field->attribute === $request->query('jsonField'));

        abort_if($field === null || ! method_exists($field, 'syncDependsOn'), 404);

        $request->replace(JsonRepeatable::rowInput($request->all(), (string) $request->query('jsonRow')));

        $field->syncDependsOn($request);

        return response()->json(array_merge($field->jsonSerialize(), $repeatable->rowFieldOverrides($request), [
            'attribute' => (string) $request->query('field'),
            'validationKey' => (string) $request->query('jsonValidationKey'),
        ]));
    }
}
