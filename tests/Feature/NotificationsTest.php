<?php

use CraftCms\Cms\ProjectConfig\ProjectConfig;
use CraftCms\Cms\Support\Facades\Elements;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use MauricioDulce\PeakForms\Elements\Submission as SubmissionElement;
use MauricioDulce\PeakForms\Enums\DeliveryStatus;
use MauricioDulce\PeakForms\Forms;
use MauricioDulce\PeakForms\Models\Delivery;
use MauricioDulce\PeakForms\Models\Notification;
use MauricioDulce\PeakForms\Models\Submission;
use MauricioDulce\PeakForms\Notifications;

beforeEach(function () {
    config(['queue.default' => 'database', 'app.url' => 'https://clinic.example.com']);
    $this->form = saveForm();
});

it('sends the form, the date and the link, and no answer', function () {
    notifyOf($this->form, ['recipients' => ['admin@example.com', 'desk@example.com'], 'text' => "Call <them> today.\nThank you."]);
    submit($this->form);
    expect(sentEmails())->toBe([]);

    work();

    $id = SubmissionElement::find()->one()->id;
    [$email] = sentEmails();
    $link = "https://clinic.example.com/admin/craftcms-peak-forms/submissions/{$id}";
    expect($email)->toContain(
        'To: admin@example.com, desk@example.com',
        'Subject: New submission: Contact',
        'Auto-Submitted: auto-generated',
        'Content-Type: text/plain',
        'Content-Type: text/html',
        '<html lang="en">',
        "Call <them> today.\r\nThank you.",
        "Call &lt;them&gt; today.<br />\r\nThank you.</p>",
        "Form: Contact\r\nDate: ".now()->format('F j, Y'),
        "<a href=\"{$link}\">Read submission #{$id} in the control panel</a>",
        "control panel:\r\n{$link}\r\n",
    )->toContainNone('Zzyzx', 'zzyzx@example.com', '203.0.113.87', 'Reply-To');

    expect(Delivery::query()->sole())
        ->status->toBe(DeliveryStatus::Sent)
        ->submissionId->toBe($id)
        ->dateSent->not->toBeNull()
        ->messageId->not->toBeEmpty()
        ->error->toBeNull();
});

it('sends each notification that is on, and none when there are none', function (array $states, int $sent) {
    foreach ($states as $index => $enabled) {
        notifyOf($this->form, ['name' => "Number {$index}", 'enabled' => $enabled]);
    }
    notifyOf(saveForm(['handle' => 'other'], '44444444-4444-4444-8444-444444444444'));

    submit($this->form);
    work();

    expect(sentEmails())->toHaveCount($sent)->and(Delivery::query()->count())->toBe($sent);
})->with(['none' => [[], 0], 'off' => [[false], 0], 'two' => [[true, true], 2], 'one of two' => [[false, true], 1]]);

it('puts the address of the visitor in the email only when it is asked to', function (string $replyTo, string $answer, ?string $expected) {
    notifyOf($this->form, ['replyTo' => $replyTo, 'replyToAddress' => 'office@example.com']);
    submit($this->form, ['email' => $answer]);
    work();

    $header = $expected === null ? null : "Reply-To: {$expected}\r\n";
    [$email] = sentEmails();
    $header === null ? expect($email)->toContainNone('Reply-To', 'zzyzx') : expect($email)->toContain($header);
})->with([
    'nobody' => [Notification::NOBODY, 'zzyzx@example.com', null],
    'a fixed address' => [Notification::FIXED_ADDRESS, 'zzyzx@example.com', 'office@example.com'],
    'the visitor' => [EMAIL_UID, 'zzyzx@example.com', 'zzyzx@example.com'],
    'an answer with another header' => [EMAIL_UID, "zzyzx@example.com\r\nBcc: evil@example.com", null],
    'an answer with two addresses' => [EMAIL_UID, 'zzyzx@example.com, evil@example.com', null],
    'no answer' => [EMAIL_UID, '', null],
    'another field' => [NAME_UID, 'zzyzx@example.com', null],
]);

it('replaces the usual address for replies of the site', function () {
    app(ProjectConfig::class)->set('email', ['fromEmail' => 'site@example.com', 'replyToEmail' => 'usual@example.com']);
    notifyOf($this->form, ['replyTo' => Notification::FIXED_ADDRESS, 'replyToAddress' => 'office@example.com']);
    submit($this->form);
    work();

    expect(sentEmails()[0])->toContain('<site@example.com>', "Reply-To: office@example.com\r\n")->toContainNone('usual@example.com');
});

it('keeps a subject saved in some other way from adding headers', function () {
    notifyOf($this->form, ['subject' => "Hello\r\nBcc: evil@example.com"]);
    submit($this->form);
    work();

    expect(sentEmails()[0])->toContain('Subject: Hello Bcc: evil@example.com')->not->toMatch('/^Bcc:/m');
});

it('does not send what is not needed any more', function (Closure $change) {
    $notification = notifyOf($this->form);
    submit($this->form);
    $change($notification);
    work();

    expect(sentEmails())->toBe([])
        ->and(Delivery::query()->sole()->status)->toBe(DeliveryStatus::Skipped)
        ->and(DB::table('failed_jobs')->count())->toBe(0);
})->with([
    'turned off' => [fn (Notification $notification) => $notification->update(['enabled' => false])],
    'notification deleted' => [fn (Notification $notification) => $notification->delete()],
    'submission in the trash' => [fn () => Elements::deleteElement(SubmissionElement::find()->one())],
]);

it('keeps the notifications of a form that goes away and comes back', function () {
    $notification = notifyOf($this->form);
    app(Forms::class)->delete($this->form);
    expect($notification->fresh())->not->toBeNull();

    submit(saveForm());
    work();

    expect(sentEmails())->toHaveCount(1);
});

it('keeps the submission when the emails cannot be prepared', function () {
    $this->mock(Notifications::class)->shouldReceive('queue')->once()->andThrow(new RuntimeException('No such table'));

    $this->postJson('/peak-forms/'.FORM_UID, ['answers' => ['fullName' => 'Zzyzx Placeholder']])->assertCreated();

    expect(Submission::query()->count())->toBe(1);
});

it('keeps the submission and says so in the log when there is no queue to use', function () {
    notifyOf($this->form);
    Bus::partialMock()->shouldReceive('dispatch')->andThrow(new RuntimeException('The queue is down'));

    $this->postJson('/peak-forms/'.FORM_UID, ['answers' => ['fullName' => 'Zzyzx Placeholder']])->assertCreated();

    expect(Submission::query()->count())->toBe(1)
        ->and(Delivery::query()->sole())
        ->status->toBe(DeliveryStatus::Failed)
        ->error->toBe('It could not be added to the queue.');
});

it('sends after the answer to the visitor when there is no queue', function () {
    config(['queue.default' => 'sync', 'mail.default' => 'down', 'mail.mailers.down' => ['transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 9]]);
    notifyOf($this->form);
    $seen = null;
    Mail::extend('smtp', function () use (&$seen) {
        $seen = Submission::query()->count();
        throw new RuntimeException('down');
    });

    $this->postJson('/peak-forms/'.FORM_UID, ['answers' => ['fullName' => 'Zzyzx Placeholder']])->assertCreated();

    expect($seen)->toBe(1)->and(Delivery::query()->sole())
        ->status->toBe(DeliveryStatus::Failed)
        ->error->toBe('down');
});
