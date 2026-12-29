<?php

use CraftCms\Cms\Queue\Enums\JobStatus;
use CraftCms\Cms\Queue\JobProgress;
use CraftCms\Cms\Support\Url;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use MauricioDulce\PeakForms\Enums\DeliveryStatus;
use MauricioDulce\PeakForms\FormAccess;
use MauricioDulce\PeakForms\Jobs\SendNotification;
use MauricioDulce\PeakForms\Models\AccessLogEntry;
use MauricioDulce\PeakForms\Models\Delivery;
use MauricioDulce\PeakForms\Models\Submission;
use Symfony\Component\Mailer\Exception\TransportException;

const REFUSAL = "Expected 250 but got \"550\", with message \"550 5.1.1 <admin@example.com>: no mailbox\r\nadmin here\", username \"site-login\"";

beforeEach(function () {
    config(['queue.default' => 'database', 'app.debug' => true]);
    $this->form = saveForm();
    notifyOf($this->form);
});

it('tries again later and sends the email once', function () {
    $server = mailServer([new TransportException(REFUSAL), new TransportException('Connection refused')]);
    submit($this->form);

    work();
    expect(Delivery::query()->sole())
        ->status->toBe(DeliveryStatus::Waiting)
        ->attempts->toBe(1)
        ->error->toBe('Expected 250 but got "550", with message "550 5.1.1 <[address]>: no mailbox [address] here", username "[hidden]"')
        ->and(DB::table('jobs')->sole()->available_at)->toEqualWithDelta(now()->addMinute()->timestamp, 3);

    foreach ([61, 301, 1801] as $seconds) {
        $this->travel($seconds)->seconds();
        work();
    }

    expect($server->taken)->toHaveCount(1)
        ->and(DB::table('jobs')->count())->toBe(0)
        ->and(Delivery::query()->sole())
        ->status->toBe(DeliveryStatus::Sent)
        ->attempts->toBe(3)
        ->error->toBeNull();
});

it('lets the control panel see the next try, for sites without a worker', function () {
    mailServer([new TransportException('Connection refused')]);
    submit($this->form);
    work();
    expect(app(JobProgress::class)->hasPendingJobs())->toBeFalse();

    $this->travel(61)->seconds();

    expect(app(JobProgress::class)->hasPendingJobs())->toBeTrue();
});

it('gives up after five tries, keeps the submission and lets a person retry', function () {
    Exceptions::fake();
    $server = mailServer(array_fill(0, 5, new TransportException(REFUSAL)));
    submit($this->form);

    foreach ([0, 61, 301, 1801, 7201] as $seconds) {
        $this->travel($seconds)->seconds();
        work();
    }

    $failed = DB::table('failed_jobs')->sole();
    expect(Submission::query()->count())->toBe(1)
        ->and(DB::table('jobs')->count())->toBe(0)
        ->and(Delivery::query()->sole())->status->toBe(DeliveryStatus::Failed)->attempts->toBe(5)
        ->and(app(JobProgress::class)->jobsQuery()->where('uid', $failed->uuid)->value('status'))->toBe(JobStatus::Failed)
        ->and(json_encode($failed).DB::table('jobs')->get())->toContainNone('admin@', 'admin here', 'site-login', 'Zzyzx', 'zzyzx@');
    Exceptions::assertNothingReported();

    $this->artisan('queue:retry', ['id' => [$failed->uuid]]);
    work();

    expect($server->taken)->toHaveCount(1)->and(Delivery::query()->sole()->status)->toBe(DeliveryStatus::Sent);
});

it('sends one email when two workers get the same job', function () {
    $server = mailServer();
    submit($this->form);
    $id = Delivery::query()->sole()->id;
    dispatch(new SendNotification($id));
    work();

    expect($server->taken)->toHaveCount(1)->and(DB::table('failed_jobs')->count())->toBe(0);
});

it('keeps ids and nothing else in the queue', function () {
    submit($this->form);
    $payload = json_decode(DB::table('jobs')->sole()->payload, true);

    expect(json_encode($payload))->toContainNone('Zzyzx', 'zzyzx@', 'admin@', '203.0.113.87', 'Contact')
        ->and($payload['data']['command'])->toContain('"deliveryId";i:'.Delivery::query()->sole()->id);
});

it('works in the request of a person who may not see that form, and does not name them', function () {
    $server = mailServer();
    // First, because the job takes the edition with it, and in the free one everybody sees everything.
    $person = signInWith(['accessPlugin-craftcms-peak-forms', 'elements:peak-form-submission:view']);
    submit($this->form);
    $user = $limit = null;
    Event::listen(JobProcessing::class, function () use (&$user, &$limit): void {
        $user = auth()->id();
        $limit = FormAccess::limit();
    });

    $this->postJson(Url::cpUrl('actions/queue/run'))->assertOk();

    expect($user)->toBe($person->id)
        ->and($limit)->toBe([])
        ->and($server->taken)->toHaveCount(1)
        ->and(AccessLogEntry::query()->count())->toBe(0)
        ->and(json_encode(Delivery::query()->sole()->getAttributes()))->toContainNone($person->username, $person->email);
});

it('takes the address of the link from the settings and not from the request', function () {
    config(['app.url' => 'https://clinic.example.com']);
    $server = mailServer();
    submit($this->form);

    $this->postJson('https://evil.example.org/actions/queue/run')->assertOk();

    expect($server->taken[0]->toString())->toContain('https://clinic.example.com/admin/craftcms-peak-forms')->toContainNone('evil.example.org');
});
