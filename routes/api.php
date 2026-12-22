<?php

use Illuminate\Support\Facades\Route;
use Stepanenko3\NovaJson\Http\Controllers\RowFieldSyncController;

Route::patch('{resource}/sync/{resourceId?}', RowFieldSyncController::class);
