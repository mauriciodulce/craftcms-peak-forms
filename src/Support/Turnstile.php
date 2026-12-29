<?php

namespace MauricioDulce\PeakForms\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use MauricioDulce\PeakForms\Plugin;

/** The visitor's IP is not sent to Cloudflare from here; it is optional. */
class Turnstile
{
    public const string INPUT = 'cf-turnstile-response';

    private const string URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public function passes(#[\SensitiveParameter] mixed $token): bool
    {
        $settings = Plugin::getInstance()->getSettings();

        if (! $settings->hasTurnstileKeys()) {
            Log::error('A form uses Turnstile, but its keys are missing.');

            return false;
        }

        if (! is_string($token) || $token === '' || strlen($token) > 2048) {
            return false;
        }

        try {
            $response = Http::asForm()->connectTimeout(3)->timeout(5)->post(self::URL, [
                'secret' => $settings->turnstileSecretKey(),
                'response' => $token,
            ]);
        } catch (ConnectionException) {
            Log::error('Turnstile could not be reached.');

            return false;
        }

        if ($response->json('success') === true) {
            return true;
        }

        Log::notice('Turnstile refused a submission.', [
            'status' => $response->status(),
            'codes' => $response->json('error-codes'),
        ]);

        return false;
    }
}
