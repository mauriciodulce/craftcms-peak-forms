<?php

namespace MauricioDulce\PeakForms;

use Closure;
use Illuminate\Container\Attributes\Scoped;
use MauricioDulce\PeakForms\Enums\AccessAction;
use MauricioDulce\PeakForms\Models\AccessLogEntry;
use MauricioDulce\PeakForms\Models\Submission;

use function CraftCms\Cms\currentUser;

/** Who did what to which submission, and when. Never what the submission says. */
#[Scoped]
class AccessLog
{
    /** @var array<string, true> */
    private array $recorded = [];

    private bool $automatic = false;

    /** Craft can run its own work in the request of whoever has the control panel open. */
    public function withoutUser(Closure $work): void
    {
        $this->automatic = true;

        try {
            $work();
        } finally {
            $this->automatic = false;
        }
    }

    /** Craft can draw a screen, or announce a deletion, more than once in a request. */
    public function recordOnce(AccessAction $action, int $id, Submission $submission): void
    {
        if (! isset($this->recorded["{$action->value}:{$id}"])) {
            $this->recorded["{$action->value}:{$id}"] = true;
            $this->record($action, [$id => $submission]);
        }
    }

    /** @param iterable<int, Submission> $submissions Keyed by element ID. */
    public function record(AccessAction $action, iterable $submissions): void
    {
        $user = $this->automatic ? null : currentUser()?->asElement();

        $rows = collect($submissions)->map(fn (Submission $submission, int $id): array => [
            'action' => $action->value,
            'submissionId' => $id,
            'formUid' => $submission->formUid,
            'formName' => $submission->formName,
            'userId' => $user?->id,
            'userName' => $user?->username,
            'dateCreated' => now('UTC'),
        ]);

        foreach ($rows->values()->chunk(500) as $chunk) {
            AccessLogEntry::query()->insert($chunk->all());
        }
    }
}
