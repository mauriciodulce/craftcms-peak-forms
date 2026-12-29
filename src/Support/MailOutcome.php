<?php

namespace MauricioDulce\PeakForms\Support;

use GuzzleHttp\Exception\ConnectException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Throwable;

final class MailOutcome
{
    /** SMTP, sendmail, or a group of only those. They write down the conversation with the server. */
    private const string SMTP = '~^(?:\w+\()?(?:smtps?://\S+ ?)+$~';

    /** They come from a machine in between, which does not know what the provider did. */
    private const array GATEWAY_ERRORS = [502, 504];

    /** Unless something proves that the server did not take the email, a new try could repeat it. */
    public static function mayHaveArrived(Throwable $error, string $transport): bool
    {
        // The AWS SDK had no credentials to sign the request with. The class is only there on sites that use it.
        if (is_a($error, 'Aws\Exception\CredentialsException')) {
            return false;
        }

        if (! $error instanceof TransportExceptionInterface) {
            return true;
        }

        if (preg_match(self::SMTP, $transport) === 1) {
            return self::endedWithoutReply($error->getDebug());
        }

        for ($cause = $error; $cause !== null; $cause = $cause->getPrevious()) {
            if (self::refused($cause) || self::neverConnected($cause)) {
                return false;
            }
        }

        return true;
    }

    /** A line with only a dot ends the email, and the server has to say if it takes it. */
    private static function endedWithoutReply(string $conversation): bool
    {
        return preg_match('/^\[[^]]+] > \.$(?!\n\[[^]]+] < \d)/m', $conversation) === 1;
    }

    private static function refused(Throwable $error): bool
    {
        $response = self::response($error);
        $status = match (true) {
            $response !== null && method_exists($response, 'getInfo') => $response->getInfo('http_code'),
            $response !== null && method_exists($response, 'getStatusCode') => $response->getStatusCode(),
            default => null,
        };

        return is_int($status) && $status >= 400 && ! in_array($status, self::GATEWAY_ERRORS, true);
    }

    /** Guzzle 7 also calls a lost answer a `ConnectException`, but it brings the figures of cURL, as Symfony's client does. */
    private static function neverConnected(Throwable $error): bool
    {
        $response = self::response($error);
        $figures = match (true) {
            method_exists($error, 'getHandlerContext') => $error->getHandlerContext(),
            $response !== null && method_exists($response, 'getInfo') => $response->getInfo(),
            default => null,
        };

        return $figures === null
            ? $error instanceof ConnectException
            : ($figures['request_size'] ?? null) === 0 && ($figures['pretransfer_time'] ?? null) == 0;
    }

    private static function response(Throwable $error): ?object
    {
        return method_exists($error, 'getResponse') ? $error->getResponse() : null;
    }
}
