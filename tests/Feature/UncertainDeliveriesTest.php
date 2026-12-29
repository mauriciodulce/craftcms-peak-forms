<?php

use GuzzleHttp\Client;
use GuzzleHttp\Exception\NetworkException;
use GuzzleHttp\Psr7\Request;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Queue\Events\JobQueueing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;
use MauricioDulce\PeakForms\Enums\DeliveryStatus;
use MauricioDulce\PeakForms\Models\Delivery;
use MauricioDulce\PeakForms\Models\Notification;
use MauricioDulce\PeakForms\Notifications;
use Symfony\Component\Mailer\Exception\TransportException;

/** The mail server got the whole email and then went quiet. */
function noReply(): TransportException
{
    $error = new TransportException('Connection timed out');
    $error->appendDebug("[2026-12-28T10:00:00.000000Z] > DATA\n[2026-12-28T10:00:00.000000Z] < 354 Go\n[2026-12-28T10:00:01.000000Z] > .\n");

    return $error;
}

/** Laravel hides what happened to a request to SES behind an exception like this one. */
function apiError(Throwable $reason): TransportException
{
    return new TransportException('Request to AWS SES API failed.', 0, $reason);
}

function lostAnswer(): TransportException
{
    return apiError(new NetworkException('Empty reply from server', new Request('POST', 'https://email.example.com')));
}

function nobodyThere(): TransportException
{
    try {
        new Client()->post('http://127.0.0.1:9');
    } catch (Throwable $error) {
        return apiError($error);
    }

    throw new LogicException('Something listens there.');
}

function workerDied(): void
{
    DB::table('jobs')->update(['attempts' => 1, 'reserved_at' => now()->subDay()->timestamp]);
}

beforeEach(function () {
    config(['queue.default' => 'database']);
    $this->form = saveForm();
    notifyOf($this->form);
});

it('does not send again what may have arrived, not even with “Retry all”', function (Closure $error, string $server) {
    $server = mailServer([$error()], $server);
    submit($this->form);
    work();

    $status = Delivery::query()->sole()->status;
    $this->artisan('queue:retry', ['id' => ['all']]);
    $this->travel(1)->days();
    work();

    expect($server->taken)->toBe([])
        ->and($status)->toBe(DeliveryStatus::Unknown)
        ->and(DB::table('jobs')->count())->toBe(0)
        ->and(Delivery::query()->sole())
        ->status->toBe(DeliveryStatus::Unknown)
        ->attempts->toBe(1)
        ->error->toStartWith('It may have arrived, so it is not sent again.');
})->with([
    'SMTP without a reply' => [noReply(...), 'smtp://unreliable'],
    'an API without a reply' => [lostAnswer(...), 'ses'],
    'an API that says nothing more' => [fn () => new TransportException('It failed'), 'some-api://'],
]);

it('tries again with an API when nobody was there', function () {
    $server = mailServer([nobodyThere(), nobodyThere()], 'ses');
    submit($this->form);

    foreach ([0, 61, 301] as $seconds) {
        $this->travel($seconds)->seconds();
        work();
    }

    expect($server->taken)->toHaveCount(1)->and(Delivery::query()->sole()->status)->toBe(DeliveryStatus::Sent);
});

it('does not send again when something fails after the server took the email', function () {
    $server = mailServer();
    Event::listen(MessageSent::class, fn () => throw new RuntimeException('A listener failed'));
    submit($this->form);
    work();
    $this->travel(61)->seconds();
    work();

    expect($server->taken)->toHaveCount(1)
        ->and(DB::table('jobs')->count())->toBe(0)
        ->and(Delivery::query()->sole()->status)->toBe(DeliveryStatus::Unknown);
});

it('tries again when the email could not even be written', function () {
    $server = mailServer();
    $broken = true;
    View::composer('craftcms-peak-forms::mail.submission', function () use (&$broken): void {
        throw_if($broken, RuntimeException::class, 'A broken view');
    });
    submit($this->form);
    work();
    expect(Delivery::query()->sole()->status)->toBe(DeliveryStatus::Waiting);

    $broken = false;
    $this->travel(61)->seconds();
    work();

    expect($server->taken)->toHaveCount(1);
});

it('does not send again after a worker that died halfway', function () {
    $server = mailServer();
    submit($this->form);
    Delivery::query()->sole()->claim();
    workerDied();
    work();
    $this->artisan('queue:retry', ['id' => ['all']]);
    work();

    expect($server->taken)->toBe([])->and(Delivery::query()->sole())
        ->status->toBe(DeliveryStatus::Unknown)
        ->error->toContain('stopped halfway');
});

it('says that an email was not sent when its worker died before starting, and a person can retry it', function () {
    $server = mailServer();
    submit($this->form);
    workerDied();
    work();

    expect($server->taken)->toBe([])->and(Delivery::query()->sole())
        ->status->toBe(DeliveryStatus::Failed)
        ->error->toBe('The job stopped before it could send the email, so it was not sent.');

    $this->artisan('queue:retry', ['id' => ['all']]);
    work();

    expect($server->taken)->toHaveCount(1)->and(Delivery::query()->sole()->status)->toBe(DeliveryStatus::Sent);
});

it('says that an email was not sent when the next try could not be queued, and why it failed', function () {
    mailServer([new TransportException('Connection refused')]);
    submit($this->form);
    Event::listen(JobQueueing::class, fn () => throw new RuntimeException('The queue is down'));
    work();

    expect(Delivery::query()->sole())
        ->status->toBe(DeliveryStatus::Failed)
        ->error->toBe('The job stopped before it could send the email, so it was not sent. Connection refused');
});

it('tells the person who sends a test that it may have arrived', function () {
    mailServer([noReply()]);
    $delivery = app(Notifications::class)->test(Notification::query()->sole(), 'Contact');

    expect($delivery->status)->toBe(DeliveryStatus::Unknown);
});
