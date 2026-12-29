<?php

namespace MauricioDulce\PeakForms\Enums;

enum IpMode: string
{
    case Full = 'full';
    case Anonymized = 'anonymized';

    public function label(): string
    {
        return match ($this) {
            self::Full => 'Store the full address',
            self::Anonymized => 'Store an anonymized address',
        };
    }
}
