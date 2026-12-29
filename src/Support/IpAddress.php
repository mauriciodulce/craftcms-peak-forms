<?php

namespace MauricioDulce\PeakForms\Support;

use MauricioDulce\PeakForms\Enums\IpMode;
use Symfony\Component\HttpFoundation\IpUtils;

final class IpAddress
{
    private const int IPV4_BYTES_DROPPED = 1;

    private const int IPV6_BYTES_DROPPED = 10;

    /** Whoever has an IPv6 address usually has its whole /64 network. */
    public static function network(#[\SensitiveParameter] ?string $ip): string
    {
        return filter_var($ip, FILTER_VALIDATE_IP) === false ? '' : IpUtils::anonymize((string) $ip, 0, 8);
    }

    public static function prepare(#[\SensitiveParameter] ?string $ip, IpMode $mode): ?string
    {
        if ($ip === null || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return null;
        }

        return match ($mode) {
            IpMode::Full => $ip,
            IpMode::Anonymized => IpUtils::anonymize($ip, self::IPV4_BYTES_DROPPED, self::IPV6_BYTES_DROPPED),
        };
    }
}
