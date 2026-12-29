<?php

namespace MauricioDulce\PeakForms\Enums;

enum DeliveryStatus: string
{
    case Waiting = 'waiting';
    case Sending = 'sending';
    case Sent = 'sent';
    case Failed = 'failed';
    /** It may have arrived, so nothing sends it again. */
    case Unknown = 'unknown';
    case Skipped = 'skipped';

    public function label(): string
    {
        return match ($this) {
            self::Waiting => 'Waiting',
            self::Sending => 'Sending',
            self::Sent => 'Accepted by the mail server',
            self::Failed => 'Not sent',
            self::Unknown => 'May have arrived',
            self::Skipped => 'Not needed',
        };
    }
}
