<?php

namespace MauricioDulce\PeakForms\Support;

use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Throwable;

final class MailError
{
    private const int LIMIT = 500;

    /** @param array<string> $addresses Some servers answer with only the name before the @. */
    public static function clean(Throwable $error, array $addresses = []): string
    {
        $text = (string) preg_replace('/[\p{C}\s]+/u', ' ', mb_scrub($error->getMessage()));
        $text = str_ireplace(self::secrets(), '[hidden]', $text);

        $text = (string) preg_replace([
            '~://[^/@\s]+@~',
            '/\b(username|password|secret|token|key)(\s*[=:]\s*["\']?|\s+["\'])[^\s"\',;]+/i',
            '/[^\s<>"\'(),;:]+(@|%40)[^\s<>"\'(),;:]+/i',
            '~(?<![\w+/=-])(?=[A-Za-z+/_=-]*\d)[A-Za-z0-9+/_=-]{24,}~',
        ], ['://', '$1$2[hidden]', '[address]', '[hidden]'], $text);

        foreach ($addresses as $address) {
            $name = preg_quote(Str::before($address, '@'), '/');
            $text = (string) preg_replace("/(?<![\\w.-]){$name}(?![\\w.-])/i", '[address]', $text);
        }

        return Str::limit(trim($text), self::LIMIT) ?: class_basename($error);
    }

    /** @return list<string> */
    private static function secrets(): array
    {
        $values = Arr::dot([config('mail.mailers', []), config('services', [])]);
        $secrets = array_filter(
            $values,
            fn (mixed $value, string $key): bool => is_string($value) && strlen($value) > 3
                && preg_match('/(user|pass|secret|key|token|login|dsn|url)\w*$/i', $key) === 1,
            ARRAY_FILTER_USE_BOTH,
        );

        return array_values($secrets);
    }
}
