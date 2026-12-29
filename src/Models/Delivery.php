<?php

namespace MauricioDulce\PeakForms\Models;

use CraftCms\Cms\Shared\BaseModel;
use CraftCms\Cms\Support\Str;
use Illuminate\Support\Carbon;
use MauricioDulce\PeakForms\Enums\DeliveryStatus;

/**
 * One email of one notification. It never holds the recipients or the text.
 *
 * @property int $id
 * @property string $uid
 * @property int $notificationId
 * @property string $notificationName
 * @property string $formUid
 * @property string $formName
 * @property int|null $submissionId The element ID, or null in a test
 * @property DeliveryStatus $status
 * @property int $attempts
 * @property string|null $error
 * @property Carbon|null $dateSent
 * @property string|null $messageId
 * @property string|null $providerStatus
 * @property Carbon|null $providerStatusDate
 * @property Carbon $dateCreated
 * @property Carbon $dateUpdated
 */
class Delivery extends BaseModel
{
    public const string TABLE = 'peakforms_deliveries';

    protected $table = self::TABLE;

    protected $attributes = ['attempts' => 0];

    protected function casts(): array
    {
        return [
            'status' => DeliveryStatus::class,
            'dateSent' => 'datetime',
            'providerStatusDate' => 'datetime',
        ];
    }

    public static function start(Notification $notification, string $formName, ?int $submissionId): self
    {
        return self::query()->create([
            'uid' => Str::uuid()->toString(),
            'notificationId' => $notification->id,
            'notificationName' => $notification->name,
            'formUid' => $notification->formUid,
            'formName' => $formName,
            'submissionId' => $submissionId,
            'status' => DeliveryStatus::Waiting,
        ]);
    }

    /** Only one process gets a delivery, and nobody gets one that may have arrived. */
    public function claim(): bool
    {
        $claimed = self::query()
            ->whereKey($this->id)
            ->whereIn('status', [DeliveryStatus::Waiting, DeliveryStatus::Failed])
            ->increment('attempts', 1, ['status' => DeliveryStatus::Sending]) === 1;

        $this->refresh();

        return $claimed;
    }

    public function finish(DeliveryStatus $status, ?string $error = null): void
    {
        $this->update(['status' => $status, 'error' => $error]);
    }

    /** Does nothing if another process has moved it on since it was read. */
    public function leave(DeliveryStatus $from, DeliveryStatus $to, string $error): void
    {
        self::query()->whereKey($this->id)->where('status', $from)->update(['status' => $to, 'error' => $error]);
    }
}
