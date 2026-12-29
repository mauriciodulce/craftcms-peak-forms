<?php

namespace MauricioDulce\PeakForms\Support;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use MauricioDulce\PeakForms\Forms;
use MauricioDulce\PeakForms\Http\FormReply;
use Symfony\Component\HttpFoundation\Response;

final class SubmissionLimit
{
    public const string NAME = 'peak-forms';

    private const int SUBMISSIONS = 10;

    private const int FIELD_CHECKS = 60;

    public static function for(Request $request): Limit
    {
        $checking = $request->isAttemptingPrecognition();
        // The key ends in the cache, where the address must not be readable.
        $visitor = hash_hmac('sha256', IpAddress::network($request->ip()), (string) config('app.key'));

        return Limit::perMinute($checking ? self::FIELD_CHECKS : self::SUBMISSIONS)
            ->by(($checking ? 'check:' : 'send:').$visitor)
            ->response(self::refuse(...));
    }

    /** @param array<string, int> $headers */
    private static function refuse(Request $request, array $headers): Response
    {
        $form = app(Forms::class)->find((string) $request->route('uid')) ?? abort(404);

        $response = FormReply::refused($request, $form, __('Too many attempts. Wait a minute and try again.'), status: 429);
        $response->headers->add($headers);

        return $response;
    }
}
