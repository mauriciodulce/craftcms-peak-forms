<?php

namespace MauricioDulce\PeakForms\Enums;

enum AccessAction: string
{
    case Viewed = 'viewed';
    case Exported = 'exported';
    case Deleted = 'deleted';
    case Restored = 'restored';
    case Purged = 'purged';

    public function label(): string
    {
        return match ($this) {
            self::Viewed => 'Viewed',
            self::Exported => 'Exported',
            self::Deleted => 'Moved to the trash',
            self::Restored => 'Restored',
            self::Purged => 'Deleted permanently',
        };
    }
}
