<?php

namespace MauricioDulce\PeakForms\Http\Controllers;

use CraftCms\Cms\Http\Requests\TableRequest;
use CraftCms\Cms\Http\RespondsWithFlash;
use CraftCms\Cms\Http\Responses\CpScreenResponse;
use CraftCms\Cms\Ui\Nodes\Heading;
use CraftCms\Cms\Ui\Nodes\Table;
use CraftCms\Cms\Ui\Ui;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\RateLimiter;
use MauricioDulce\PeakForms\Enums\DeliveryStatus;
use MauricioDulce\PeakForms\Forms;
use MauricioDulce\PeakForms\Http\DeliveriesTable;
use MauricioDulce\PeakForms\Http\NotificationScreen;
use MauricioDulce\PeakForms\Http\Requests\NotificationRequest;
use MauricioDulce\PeakForms\Models\Form;
use MauricioDulce\PeakForms\Models\Notification;
use MauricioDulce\PeakForms\Notifications;
use MauricioDulce\PeakForms\Plugin;
use Symfony\Component\HttpFoundation\Response;

class NotificationsController
{
    use RespondsWithFlash;

    private const string DELETED_FORM = 'A form that does not exist now';

    private const int TESTS_PER_MINUTE = 5;

    public function __construct(private readonly Forms $forms) {}

    public function index(TableRequest $request): CpScreenResponse
    {
        return new CpScreenResponse()
            ->title('Notifications')
            ->addCrumb('Forms', Plugin::getInstance()->handle)
            ->ui(Ui::make([
                $this->table(),
                Heading::make('peak-forms-deliveries-heading', 'Sent emails')
                    ->description('Without their recipients or their text.'),
                DeliveriesTable::make($request),
            ]));
    }

    public function create(string $formUid): CpScreenResponse
    {
        $form = $this->forms->find($formUid) ?? abort(404);

        return NotificationScreen::make(
            new Notification(['formUid' => $form->uid, 'subject' => "New submission: {$form->name}"]),
            $form->name,
        );
    }

    public function edit(int $id): CpScreenResponse
    {
        $notification = Notification::query()->findOrFail($id);

        return NotificationScreen::make($notification, $this->formName($notification));
    }

    public function store(NotificationRequest $request): Response
    {
        $notification = $request->notification();
        $notification->fill($request->values())->save();

        return $this->asSuccess('Notification saved.', redirect: route('craftcms-peak-forms.notifications.edit', $notification->id));
    }

    public function destroy(int $id): Response
    {
        Notification::query()->findOrFail($id)->delete();

        return $this->asSuccess('Notification deleted.');
    }

    public function test(Request $request, Notifications $notifications): Response
    {
        $notification = Notification::query()->findOrFail($request->integer('id'));
        $limit = "peak-forms-test:{$request->user()?->getAuthIdentifier()}";

        if (RateLimiter::tooManyAttempts($limit, self::TESTS_PER_MINUTE)) {
            return $this->asFailure('Too many tests. Try again in '.RateLimiter::availableIn($limit).' seconds.');
        }

        RateLimiter::hit($limit);
        $delivery = $notifications->test($notification, $this->formName($notification));

        return match ($delivery->status) {
            DeliveryStatus::Sent => $this->asSuccess('The mail server accepted the test. Check that it arrives.'),
            DeliveryStatus::Unknown => $this->asFailure("There is no clear answer from the mail server. Check if the test arrives. {$delivery->error}"),
            default => $this->asFailure("The test was not sent. {$delivery->error}"),
        };
    }

    private function table(): Table
    {
        $forms = $this->forms->all();
        $names = $forms->pluck('name', 'uid');

        return Table::make('peak-forms-notifications')
            ->columns([
                ['key' => 'name', 'label' => 'Name'],
                ['key' => 'form', 'label' => 'Form'],
                ['key' => 'recipients', 'label' => 'Recipients', 'wrap' => true],
            ])
            ->rows($this->sorted($names)->map(fn (Notification $notification): array => [
                'id' => $notification->id,
                '_status' => $notification->enabled,
                'name' => [
                    'label' => $notification->name,
                    'url' => route('craftcms-peak-forms.notifications.edit', $notification->id),
                ],
                'form' => $names[$notification->formUid] ?? self::DELETED_FORM,
                'recipients' => implode(', ', $notification->recipients),
                '_deleteUrl' => route('craftcms-peak-forms.notifications.destroy', $notification->id),
                '_deleteConfirmMessage' => "Delete the “{$notification->name}” notification?",
            ]))
            ->createActionMenu('New notification', array_values($forms->map(fn (Form $form): array => [
                'label' => $form->name,
                'url' => route('craftcms-peak-forms.notifications.create', $form->uid),
            ])->all()))
            ->deletable()
            ->emptyMessage('No notifications yet. Nobody gets an email when somebody sends a form.');
    }

    /**
     * @param  Collection<string, string>  $names
     * @return Collection<int, Notification>
     */
    private function sorted(Collection $names): Collection
    {
        return Notification::query()->orderBy('name')->get()->toBase()
            ->sortBy(fn (Notification $notification): string => $names[$notification->formUid] ?? "\u{FFFF}")
            ->values();
    }

    private function formName(Notification $notification): string
    {
        return $this->forms->find($notification->formUid)->name ?? self::DELETED_FORM;
    }
}
