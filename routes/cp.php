<?php

use CraftCms\Cms\Http\Middleware\RequireAdminChanges;
use Illuminate\Support\Facades\Route;
use MauricioDulce\PeakForms\Elements\Submission;
use MauricioDulce\PeakForms\Http\Controllers\AccessLogController;
use MauricioDulce\PeakForms\Http\Controllers\FormsController;
use MauricioDulce\PeakForms\Http\Controllers\NotificationsController;
use MauricioDulce\PeakForms\Models\Notification;

// Craft only asks these routes for `accessCp`.
Route::prefix('craftcms-peak-forms')
    ->name('craftcms-peak-forms.')
    ->middleware('can:accessPlugin-craftcms-peak-forms')
    ->group(function (): void {
        Route::get('/', [FormsController::class, 'index'])->name('index');
        Route::get('{uid}', [FormsController::class, 'edit'])->whereUuid('uid')->name('edit');

        // They are content of each site, so they do not depend on `allowAdminChanges`.
        Route::prefix('notifications')
            ->name('notifications.')
            ->middleware('can:'.Notification::PERMISSION)
            ->controller(NotificationsController::class)
            ->group(function (): void {
                Route::get('/', 'index')->name('index');
                Route::get('new/{formUid}', 'create')->whereUuid('formUid')->name('create');
                Route::get('{id}', 'edit')->whereNumber('id')->name('edit');
                Route::delete('{id}', 'destroy')->whereNumber('id')->name('destroy');
            });

        Route::middleware(RequireAdminChanges::class)->group(function (): void {
            Route::get('new', [FormsController::class, 'create'])->name('create');
            Route::delete('{uid}', [FormsController::class, 'destroy'])->whereUuid('uid')->name('destroy');
        });
    });

Route::get('craftcms-peak-forms/log', AccessLogController::class)
    ->middleware('can:'.Submission::permission('log'))
    ->name('craftcms-peak-forms.log');
