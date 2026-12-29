<?php

use GuzzleHttp\Exception\BadResponseException;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\NetworkException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use MauricioDulce\PeakForms\Support\MailOutcome;
use Symfony\Component\Mailer\Exception\TransportException;

const TIME = '[2026-12-28T10:00:00.000000Z]';

/** What cURL counts when it could not connect, and when the request left. */
const NO_REQUEST = ['http_code' => 0, 'request_size' => 0, 'pretransfer_time' => 0.0];
const REQUEST_LEFT = ['http_code' => 0, 'request_size' => 5125, 'pretransfer_time' => 0.0002];

function wrapped(Throwable $reason): TransportException
{
    return new TransportException('Request to the API failed.', 0, new RuntimeException('The SDK failed', 0, $reason));
}

/** @param array<string, mixed> $figures */
function guzzle7(array $figures): Throwable
{
    return new class($figures) extends RuntimeException
    {
        /** @param array<string, mixed> $figures */
        public function __construct(private readonly array $figures)
        {
            parent::__construct('cURL error');
        }

        /** @return array<string, mixed> */
        public function getHandlerContext(): array
        {
            return $this->figures;
        }
    };
}

/** @param array<string, mixed> $figures */
function symfonyApi(array $figures): TransportException
{
    return new class($figures) extends TransportException
    {
        /** @param array<string, mixed> $figures */
        public function __construct(private readonly array $figures)
        {
            parent::__construct('Could not reach the remote server.');
        }

        public function getResponse(): object
        {
            return new readonly class($this->figures)
            {
                /** @param array<string, mixed> $figures */
                public function __construct(private array $figures) {}

                public function getInfo(?string $type = null): mixed
                {
                    return $type === null ? $this->figures : $this->figures[$type] ?? null;
                }
            };
        }
    };
}

it('only says that an email did not arrive when the API or the connection proves it', function (Closure $error, bool $mayHaveArrived) {
    expect(MailOutcome::mayHaveArrived($error(), 'ses'))->toBe($mayHaveArrived);
})->with(function () {
    $request = new Request('POST', 'https://email.example.com');
    $answer = fn (int $status): Closure => fn () => wrapped(BadResponseException::create($request, new Response($status)));

    return [
        'refused with 400' => [$answer(400), false],
        'too many requests' => [$answer(429), false],
        'error 500' => [$answer(500), false],
        'not available' => [$answer(503), false],
        'a gateway without an answer' => [$answer(502), true],
        'a gateway that got tired' => [$answer(504), true],
        'Guzzle 8, not connected' => [fn () => wrapped(new ConnectException('No', $request)), false],
        'Guzzle 8, no answer' => [fn () => wrapped(new NetworkException('No', $request)), true],
        'Guzzle 7, not connected' => [fn () => wrapped(guzzle7(NO_REQUEST)), false],
        'Guzzle 7, no answer' => [fn () => wrapped(guzzle7(REQUEST_LEFT)), true],
        'Guzzle 7, no figures' => [fn () => wrapped(guzzle7([])), true],
        'Symfony, not connected' => [fn () => symfonyApi(NO_REQUEST), false],
        'Symfony, no answer' => [fn () => symfonyApi(REQUEST_LEFT), true],
        'Symfony, refused' => [fn () => symfonyApi(['http_code' => 422] + REQUEST_LEFT), false],
        'Symfony, an answer that nobody understands' => [fn () => symfonyApi(['http_code' => 200] + REQUEST_LEFT), true],
        'no details' => [fn () => new TransportException('It failed'), true],
        'something that is not a mail server' => [fn () => new RuntimeException('A listener failed'), true],
    ];
});

it('reads the conversation with an SMTP server', function (string $conversation, string $transport, bool $mayHaveArrived) {
    $error = new TransportException('It failed');
    $error->appendDebug($conversation);

    expect(MailOutcome::mayHaveArrived($error, $transport))->toBe($mayHaveArrived);
})->with([
    'not connected' => ['', 'smtp://smtp.example.com:587', false],
    'stopped before the email' => [TIME." > DATA\n", 'smtps://smtp.example.com', false],
    'no reply after the email' => [TIME." > DATA\n".TIME." < 354 Go\n".TIME." > .\n", 'smtp://smtp.example.com', true],
    'refused after the email' => [TIME." > .\n".TIME." < 554 No\n", 'smtp://smtp.example.com', false],
    'sendmail' => ['', 'smtp://sendmail', false],
    'two servers, both down' => ["Transport \"smtp://a\": \nTransport \"smtp://b\": \n", 'failover(smtp://a smtp://b)', false],
    'two servers, one without a reply' => ['Transport "smtp://a": '.TIME." > EHLO\n".TIME." > .\n\nTransport \"smtp://b\": \n", 'failover(smtp://a smtp://b)', true],
    'a server and an API' => ["Transport \"smtp://a\": \nTransport \"ses\": \n", 'failover(smtp://a ses)', true],
]);

it('knows that nothing was sent when there were no credentials to sign it with', function () {
    class_exists('Aws\Exception\CredentialsException') || class_alias(CredentialsStandIn::class, 'Aws\Exception\CredentialsException');
    $class = 'Aws\Exception\CredentialsException';

    expect(MailOutcome::mayHaveArrived(new $class('No credentials'), 'ses'))->toBeFalse();
});

class CredentialsStandIn extends RuntimeException {}
