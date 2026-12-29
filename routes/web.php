<?php

use CraftCms\Cms\Http\Middleware\AddLogContext;
use Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests;
use Illuminate\Support\Facades\Route;
use MauricioDulce\PeakForms\Http\Controllers\SubmitFormController;
use MauricioDulce\PeakForms\Support\SubmissionLimit;

Route::post('peak-forms/{uid}', SubmitFormController::class)
    ->whereUuid('uid')
    ->name('craftcms-peak-forms.submit')
    ->middleware(['throttle:'.SubmissionLimit::NAME, HandlePrecognitiveRequests::class])
    // It writes the body of every POST to the log.
    ->withoutMiddleware(AddLogContext::class);
