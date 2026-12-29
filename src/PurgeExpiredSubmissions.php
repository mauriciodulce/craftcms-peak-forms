<?php

namespace MauricioDulce\PeakForms;

use CraftCms\Cms\GarbageCollection\Events\RunningGarbageCollection;
use MauricioDulce\PeakForms\Models\Submission;

/** Runs with Craft's garbage collection, which also empties the trash. */
class PurgeExpiredSubmissions
{
    public function handle(RunningGarbageCollection $event): void
    {
        $days = Plugin::getInstance()->getSettings()->retentionDays;

        if ($days < 1) {
            return;
        }

        app(AccessLog::class)->withoutUser(fn () => Submission::query()
            ->withoutGlobalScopes()
            ->where('dateCreated', '<', now('UTC')->subDays($days))
            ->lazyById(100)
            ->each(fn (Submission $submission) => $submission->delete()));
    }
}
