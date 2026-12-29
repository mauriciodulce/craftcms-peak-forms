<?php

namespace MauricioDulce\PeakForms;

use CraftCms\Cms\Database\Table;
use CraftCms\Cms\Element\Eloquent\ModelLinks;
use CraftCms\Cms\Email\Data\EmailSettings;
use Illuminate\Contracts\Mail\Factory as MailFactory;
use Illuminate\Mail\Mailer;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use MauricioDulce\PeakForms\Enums\DeliveryStatus;
use MauricioDulce\PeakForms\Exceptions\DeliveryFailed;
use MauricioDulce\PeakForms\Jobs\SendNotification;
use MauricioDulce\PeakForms\Mail\SubmissionNotification;
use MauricioDulce\PeakForms\Models\Delivery;
use MauricioDulce\PeakForms\Models\Notification;
use MauricioDulce\PeakForms\Models\Submission;
use MauricioDulce\PeakForms\Support\MailError;
use MauricioDulce\PeakForms\Support\MailOutcome;
use Throwable;

class Notifications
{
    /** Shorter than the job may take, so a server that does not answer is a failure and not a dead job. */
    private const string SOCKET_TIMEOUT = '20';

    public function __construct(
        private readonly ModelLinks $links,
        private readonly MailFactory $mail,
    ) {}

    public function queue(Submission $submission): void
    {
        $id = $this->links->elementId($submission);
        $notifications = Notification::query()->where('formUid', $submission->formUid)->where('enabled', true)->orderBy('id')->get();

        foreach ($notifications as $notification) {
            $delivery = Delivery::start($notification, $submission->formName, $id);

            rescue(
                fn () => $this->dispatch(new SendNotification($delivery->id)),
                fn () => $delivery->finish(DeliveryStatus::Failed, 'It could not be added to the queue.'),
            );
        }
    }

    /** @throws DeliveryFailed */
    public function send(Delivery $delivery): void
    {
        $notification = Notification::query()->find($delivery->notificationId);
        $submission = $this->submission($delivery->submissionId);

        if ($notification === null || ! $notification->enabled || $submission === null) {
            $delivery->finish(DeliveryStatus::Skipped, $submission === null
                ? 'The submission was deleted before the email went out.'
                : 'The notification was turned off or deleted before the email went out.');

            return;
        }

        $this->mail($notification, $delivery, $submission);
    }

    /** Goes out at once, also when the notification is off. */
    public function test(Notification $notification, string $formName): Delivery
    {
        $delivery = Delivery::start($notification, $formName, null);
        $delivery->claim();

        try {
            $this->mail($notification, $delivery, null);
        } catch (DeliveryFailed $exception) {
            $delivery->finish($exception->mayHaveArrived ? DeliveryStatus::Unknown : DeliveryStatus::Failed, $exception->getMessage());
        }

        return $delivery;
    }

    private function mail(Notification $notification, Delivery $delivery, ?Submission $submission): void
    {
        $email = new SubmissionNotification($notification, $delivery, $submission);
        $mailer = null;
        $timeout = ini_set('default_socket_timeout', self::SOCKET_TIMEOUT);

        try {
            $mailer = $this->mail->mailer(EmailSettings::fromProjectConfig()->resolveForSite()->mailer);
            $sent = $mailer->sendNow($email);
        } catch (Throwable $exception) {
            $error = MailError::clean($exception, array_filter([...$notification->recipients, $notification->replyToFor($submission)]));
            $transport = $mailer instanceof Mailer ? (string) $mailer->getSymfonyTransport() : '';

            throw $email->isWritten && MailOutcome::mayHaveArrived($exception, $transport)
                ? new DeliveryFailed("It may have arrived, so it is not sent again. {$error}", mayHaveArrived: true)
                : new DeliveryFailed($error);
        } finally {
            ini_set('default_socket_timeout', (string) $timeout);
        }

        $delivery->update([
            'status' => DeliveryStatus::Sent,
            'error' => null,
            'dateSent' => now(),
            'messageId' => $sent?->getMessageId(),
        ]);
    }

    /** The job may run in the request of a person who is limited to other forms. */
    private function submission(?int $elementId): ?Submission
    {
        $exists = DB::table(Table::ELEMENTS)->where('id', $elementId)->whereNull('dateDeleted')->exists();
        $key = $exists ? $this->links->modelKeys([$elementId])[$elementId] ?? null : null;

        return $key === null ? null : Submission::query()->withoutGlobalScopes()->find($key);
    }

    /** Without a queue, the visitor would wait for the mail server. */
    private function dispatch(SendNotification $job): void
    {
        $driver = config('queue.connections.'.config('queue.default').'.driver');

        $driver === 'sync' ? Bus::dispatchAfterResponse($job) : Bus::dispatch($job->afterCommit());
    }
}
