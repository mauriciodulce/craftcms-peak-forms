<?php

namespace MauricioDulce\PeakForms\Models;

use CraftCms\Cms\Shared\BaseModel;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $formUid
 * @property string $name
 * @property bool $enabled
 * @property list<string> $recipients
 * @property string $subject
 * @property string $replyTo `NOBODY`, `FIXED_ADDRESS` or the UID of an email field
 * @property string|null $replyToAddress
 * @property string|null $text
 * @property Carbon $dateCreated
 * @property Carbon $dateUpdated
 */
class Notification extends BaseModel
{
    public const string TABLE = 'peakforms_notifications';

    public const string PERMISSION = 'craftcms-peak-forms:notifications';

    public const string NOBODY = 'none';

    public const string FIXED_ADDRESS = 'address';

    protected $table = self::TABLE;

    protected $attributes = [
        'enabled' => true,
        'recipients' => '[]',
        'replyTo' => self::NOBODY,
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'recipients' => 'array',
        ];
    }

    /** Also when the field is missing now, because it can come back. */
    public function sendsVisitorAddress(): bool
    {
        return ! in_array($this->replyTo, [self::NOBODY, self::FIXED_ADDRESS], true);
    }

    /** The answer was checked when it was submitted, maybe with other rules or as another type of field. */
    public function replyToFor(?Submission $submission): ?string
    {
        $address = match ($this->replyTo) {
            self::NOBODY => null,
            self::FIXED_ADDRESS => $this->replyToAddress,
            default => $submission?->answer($this->replyTo),
        };

        return filter_var($address, FILTER_VALIDATE_EMAIL) ?: null;
    }
}
