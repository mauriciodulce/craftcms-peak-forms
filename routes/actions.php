<?php

use CraftCms\Cms\Http\Middleware\AddLogContext;
use CraftCms\Cms\Http\Middleware\RequireAdminChanges;
use CraftCms\Cms\Http\Middleware\RequireCpRequest;
use Illuminate\Support\Facades\Route;
use MauricioDulce\PeakForms\Http\Controllers\FormsController;
use MauricioDulce\PeakForms\Http\Controllers\NotificationsController;
use MauricioDulce\PeakForms\Models\Notification;

// Craft also registers this file under the site's action prefix, which guests can reach.
Route::middleware(['auth', 'can:accessCp', 'can:accessPlugin-craftcms-peak-forms', RequireCpRequest::class])->group(function (): void {
    Route::post('forms/save', [FormsController::class, 'store'])->middleware(RequireAdminChanges::class);

    Route::middleware('can:'.Notification::PERMISSION)
        // It writes the body of every POST to the log, and here it has the recipients.
        ->withoutMiddleware(AddLogContext::class)
        ->group(function (): void {
            Route::post('notifications/save', [NotificationsController::class, 'store']);
            Route::post('notifications/test', [NotificationsController::class, 'test']);
        });
});
