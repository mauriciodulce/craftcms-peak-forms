<?php

namespace MauricioDulce\PeakForms\Jobs;

use CraftCms\Cms\Queue\Job;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Support\Facades\Bus;
use MauricioDulce\PeakForms\Enums\DeliveryStatus;
use MauricioDulce\PeakForms\Exceptions\DeliveryFailed;
use MauricioDulce\PeakForms\Models\Delivery;
use MauricioDulce\PeakForms\Notifications;

class SendNotification extends Job
{
    /** Seconds before each new try: 1 minute, 5 minutes, half an hour and 2 hours. */
    private const array DELAYS = [60, 300, 1800, 7200];

    /** Each new try is a new job. Without a worker, Craft does not see a job that went back to the queue. */
    public int $tries = 1;

    /** Under `retry_after`, when another worker gets the job: 90 seconds in a new Laravel site. */
    public int $timeout = 60;

    public function __construct(public int $deliveryId)
    {
        parent::__construct();
    }

    protected function defaultDescription(): string
    {
        return 'Sending a form notification';
    }

    public function handle(Notifications $notifications): void
    {
        $delivery = Delivery::query()->find($this->deliveryId);

        if ($delivery === null || ! $delivery->claim()) {
            return;
        }

        try {
            $notifications->send($delivery);
        } catch (DeliveryFailed $exception) {
            $this->tryLater($delivery, $exception);
        }
    }

    /** A delivery that nobody claimed was not sent, so a person may retry it. */
    public function failed(): void
    {
        $delivery = Delivery::query()->find($this->deliveryId);

        $delivery?->leave(DeliveryStatus::Sending, DeliveryStatus::Unknown, 'The job stopped halfway. The email may have arrived, so it is not sent again.');
        $delivery?->leave(DeliveryStatus::Waiting, DeliveryStatus::Failed, trim("The job stopped before it could send the email, so it was not sent. {$delivery->error}"));
    }

    private function tryLater(Delivery $delivery, DeliveryFailed $reason): void
    {
        $delay = $this->job instanceof SyncJob ? null : self::DELAYS[$delivery->attempts - 1] ?? null;

        if ($reason->mayHaveArrived || $delay === null) {
            $delivery->finish($reason->mayHaveArrived ? DeliveryStatus::Unknown : DeliveryStatus::Failed, $reason->getMessage());

            throw $reason;
        }

        $delivery->finish(DeliveryStatus::Waiting, $reason->getMessage());
        Bus::dispatch(new self($delivery->id)->delay($delay));
    }
}
