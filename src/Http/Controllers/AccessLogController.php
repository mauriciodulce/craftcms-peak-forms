<?php

namespace MauricioDulce\PeakForms\Http\Controllers;

use CraftCms\Cms\Cms;
use CraftCms\Cms\Http\Requests\TableRequest;
use CraftCms\Cms\Http\Responses\CpScreenResponse;
use CraftCms\Cms\Support\Facades\I18N;
use CraftCms\Cms\Ui\Nodes\Table;
use CraftCms\Cms\Ui\Ui;
use MauricioDulce\PeakForms\FormAccess;
use MauricioDulce\PeakForms\Http\TablePagination;
use MauricioDulce\PeakForms\Models\AccessLogEntry;
use MauricioDulce\PeakForms\Plugin;

class AccessLogController
{
    public function __invoke(TableRequest $request): CpScreenResponse
    {
        $formatter = I18N::getFormatter();
        $limit = FormAccess::limit();
        $submission = $request->integer('submission');

        $entries = AccessLogEntry::query()
            ->when($limit !== null, fn ($query) => $query->whereIn('formUid', $limit ?? []))
            ->when($submission > 0, fn ($query) => $query->where('submissionId', $submission))
            ->latest('id')
            ->paginate(min($request->limit(), 100), pageName: Cms::config()->routing->getPageTriggerParam(), page: $request->page())
            ->appends($submission > 0 ? ['submission' => $submission] : []);

        $table = Table::make('peak-forms-log')
            ->columns([
                ['key' => 'date', 'label' => 'Date'],
                ['key' => 'user', 'label' => 'User'],
                ['key' => 'action', 'label' => 'Action'],
                ['key' => 'submission', 'label' => 'Submission'],
            ])
            ->rows($entries->getCollection()->map(fn (AccessLogEntry $entry): array => [
                'id' => $entry->id,
                'date' => $formatter->asDateTime($entry->dateCreated),
                'user' => $entry->userName ?? 'Automatic',
                'action' => $entry->action->label(),
                'submission' => "{$entry->formName} #{$entry->submissionId}",
            ]))
            ->pagination(TablePagination::of($entries))
            ->emptyMessage('Nobody has opened a submission yet.');

        return new CpScreenResponse()
            ->title($submission > 0 ? "Access log of submission #{$submission}" : 'Access log')
            ->addCrumb('Forms', Plugin::getInstance()->handle)
            ->ui(Ui::make([$table]));
    }
}
