<?php

namespace MauricioDulce\PeakForms\Http;

use CraftCms\Cms\Cms;
use CraftCms\Cms\Http\Requests\TableRequest;
use CraftCms\Cms\Support\Facades\I18N;
use CraftCms\Cms\Support\Url;
use CraftCms\Cms\Ui\Nodes\Table;
use MauricioDulce\PeakForms\Elements\Submission;
use MauricioDulce\PeakForms\Models\Delivery;

final class DeliveriesTable
{
    public static function make(TableRequest $request): Table
    {
        $formatter = I18N::getFormatter();
        $deliveries = Delivery::query()
            ->latest('id')
            ->paginate(min($request->limit(), 100), pageName: Cms::config()->routing->getPageTriggerParam(), page: $request->page());

        return Table::make('peak-forms-deliveries')
            ->columns([
                ['key' => 'date', 'label' => 'Date'],
                ['key' => 'notification', 'label' => 'Notification'],
                ['key' => 'submission', 'label' => 'Submission'],
                ['key' => 'status', 'label' => 'Status'],
                ['key' => 'error', 'label' => 'Error', 'wrap' => true],
            ])
            ->rows($deliveries->getCollection()->map(fn (Delivery $delivery): array => [
                'id' => $delivery->id,
                'date' => $formatter->asDateTime($delivery->dateSent ?? $delivery->dateCreated),
                'notification' => $delivery->notificationName,
                'submission' => $delivery->submissionId === null ? "{$delivery->formName}: test" : [
                    'label' => "{$delivery->formName} #{$delivery->submissionId}",
                    'url' => Url::cpUrl(Submission::cpIndexUri()."/{$delivery->submissionId}"),
                ],
                'status' => $delivery->providerStatus ?? $delivery->status->label(),
                'error' => (string) $delivery->error,
            ]))
            ->pagination(TablePagination::of($deliveries))
            ->emptyMessage('No emails yet.');
    }
}
