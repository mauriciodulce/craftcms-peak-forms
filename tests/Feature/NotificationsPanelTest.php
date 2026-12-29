<?php

use CraftCms\Cms\ProjectConfig\ProjectConfig;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use MauricioDulce\PeakForms\Enums\DeliveryStatus;
use MauricioDulce\PeakForms\Forms;
use MauricioDulce\PeakForms\Models\Delivery;
use MauricioDulce\PeakForms\Models\Notification;

beforeEach(fn () => $this->form = saveForm());

it('lets a person with the permission manage notifications without `allowAdminChanges`', function () {
    signInWith(MANAGER);
    lockAdminChanges();
    $this->get(route('craftcms-peak-forms.notifications.index'))->assertOk()->assertSee('No notifications yet.')->assertSee('No emails yet.');
    $this->get(route('craftcms-peak-forms.notifications.create', FORM_UID))->assertOk()->assertSee('New submission: Contact');

    $this->post(notificationUrl('save'), notificationPayload())->assertSessionHasNoErrors()->assertRedirect();

    $notification = Notification::query()->sole();
    expect($notification->only(['formUid', 'name', 'enabled', 'recipients', 'subject', 'replyTo', 'replyToAddress', 'text']))->toBe([
        'formUid' => FORM_UID,
        'name' => 'Front desk',
        'enabled' => true,
        'recipients' => ['admin@example.com', 'desk@example.com'],
        'subject' => 'New submission: Contact',
        'replyTo' => Notification::NOBODY,
        'replyToAddress' => null,
        'text' => "Call them.\nToday.",
    ]);

    $this->post(notificationUrl('save'), notificationPayload(['id' => $notification->id, 'formUid' => 'other', 'enabled' => '', 'replyTo' => Notification::FIXED_ADDRESS, 'replyToAddress' => 'office@example.com']))->assertSessionHasNoErrors()->assertRedirect();
    expect($notification->refresh())->formUid->toBe(FORM_UID)->enabled->toBeFalse()->replyToAddress->toBe('office@example.com');

    $this->get(route('craftcms-peak-forms.notifications.edit', $notification->id))->assertOk()
        ->assertSee('desk@example.com')->assertSee('Send test');
    $this->delete(route('craftcms-peak-forms.notifications.destroy', $notification->id))->assertRedirect();
    expect(Notification::query()->count())->toBe(0);
});

it('refuses everybody else', function (?array $permissions) {
    $notification = notifyOf($this->form);
    $permissions === null ?: signInWith($permissions);
    $status = $permissions === null ? 401 : 403;

    $this->getJson(route('craftcms-peak-forms.notifications.index'))->assertStatus($status)->assertDontSee('admin@example.com');
    $this->getJson(route('craftcms-peak-forms.notifications.edit', $notification->id))->assertStatus($status);
    $this->deleteJson(route('craftcms-peak-forms.notifications.destroy', $notification->id))->assertStatus($status);
    $this->postJson(notificationUrl('save'), notificationPayload(['id' => $notification->id, 'name' => 'Mine']))->assertStatus($status);
    $this->postJson(notificationUrl('test'), ['id' => $notification->id])->assertStatus($status);

    expect($notification->fresh()->name)->toBe('Front desk')->and(Delivery::query()->count())->toBe(0);
})->with([
    'a guest' => [null],
    'without the permission' => [['accessPlugin-craftcms-peak-forms', ALL_FORMS, 'elements:peak-form-submission:view']],
    'without the plugin' => [[Notification::PERMISSION]],
]);

it('refuses what is not valid and what could add a header', function (array $changes, string $field) {
    $this->actingAs(admin());

    $this->postJson(notificationUrl('save'), notificationPayload($changes))->assertUnprocessable()->assertJsonValidationErrors($field);

    expect(Notification::query()->count())->toBe(0);
})->with([
    'no recipients' => [['recipients' => " \n, "], 'recipients'],
    'a recipient with a header' => [['recipients' => "admin@example.com\nBcc: evil@example.com"], 'recipients'],
    'a recipient with a name' => [['recipients' => 'Admin <admin@example.com>'], 'recipients'],
    'recipients as a list' => [['recipients' => ['admin@example.com']], 'recipients'],
    'too many' => [['recipients' => implode("\n", array_map(fn (int $number): string => "a{$number}@example.com", range(1, 51)))], 'recipients'],
    'a subject with a header' => [['subject' => "Hello\r\nBcc: evil@example.com"], 'subject'],
    'no subject' => [['subject' => ''], 'subject'],
    'a field that is not an email' => [['replyTo' => NAME_UID], 'replyTo'],
    'no fixed address' => [['replyTo' => Notification::FIXED_ADDRESS], 'replyToAddress'],
    'a fixed address with a header' => [['replyToAddress' => "a@example.com\r\nBcc: evil@example.com"], 'replyToAddress'],
]);

it('answers 404 for a form that does not exist', function () {
    $this->actingAs(admin());

    $this->postJson(notificationUrl('save'), notificationPayload(['formUid' => EMAIL_UID]))->assertNotFound();
    $this->get(route('craftcms-peak-forms.notifications.create', EMAIL_UID))->assertNotFound();
});

it('writes the recipients only in its own table', function () {
    $log = storage_path('logs/peak-forms-notifications.log');
    config([
        'app.debug' => true,
        'logging.default' => 'traces',
        'logging.channels.traces' => ['driver' => 'single', 'path' => $log, 'level' => 'debug'],
    ]);
    $this->actingAs(admin());
    $secret = 'only-here@example.com';

    $this->post(notificationUrl('save'), notificationPayload(['recipients' => $secret]))->assertRedirect();
    $this->postJson(notificationUrl('test'), ['id' => Notification::query()->sole()->id])->assertOk();
    $this->get(route('craftcms-peak-forms.notifications.index'))->assertOk()->assertSee($secret);
    submit($this->form);
    work();

    $tables = collect(Schema::getTableListing(schemaQualified: false))->diff([Notification::TABLE])
        ->filter(fn (string $table): bool => str_contains(DB::table($table)->get()->toJson(), $secret));
    $written = File::exists($log) ? File::get($log) : '';
    File::delete($log);

    expect($tables->all())->toBe([])
        ->and($written)->toContain('Request received')->toContainNone($secret)
        ->and(json_encode(app(ProjectConfig::class)->get()))->toContainNone($secret, 'New submission: Contact');
});

it('lists the notifications and what happened with each email', function () {
    notifyOf($this->form);
    $orphan = notifyOf(saveForm(['handle' => 'old'], '44444444-4444-4444-8444-444444444444'), ['name' => 'Orphan', 'replyTo' => EMAIL_UID]);
    app(Forms::class)->delete(app(Forms::class)->find($orphan->formUid));
    Delivery::start($orphan, 'Contact', 7)->finish(DeliveryStatus::Failed, 'Connection refused');
    $this->actingAs(admin());

    $this->get(route('craftcms-peak-forms.notifications.index'))->assertOk()
        ->assertSee('Front desk')->assertSee('admin@example.com')
        ->assertSee('A form that does not exist now')
        ->assertSee('Contact #7')->assertSee('Not sent')->assertSee('Connection refused');
    $this->get(route('craftcms-peak-forms.notifications.edit', $orphan->id))->assertOk()->assertSee('a field that does not exist now');
});

it('sends a test that says so, also when the notification is off', function () {
    $notification = notifyOf($this->form, ['enabled' => false, 'replyTo' => EMAIL_UID, 'text' => 'Call them.']);
    $this->actingAs(admin());

    $this->postJson(notificationUrl('test'), ['id' => $notification->id])->assertOk()
        ->assertJsonPath('message', 'The mail server accepted the test. Check that it arrives.');

    expect(sentEmails()[0])->toContain('Subject: Test: New submission: Contact', 'This is a test', 'Form: Contact', 'Call them.')->toContainNone('Reply-To')
        ->and(Delivery::query()->sole())->status->toBe(DeliveryStatus::Sent)->submissionId->toBeNull();
});

it('says why a test did not go out, without the recipients, and does not try again', function () {
    $notification = notifyOf($this->form);
    config(['mail.default' => 'smtp', 'mail.mailers.smtp' => ['transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 9]]);
    $this->actingAs(admin());

    $response = $this->postJson(notificationUrl('test'), ['id' => $notification->id])->assertStatus(400);

    expect($response->json('message'))->toStartWith('The test was not sent. ')->toContain('refused')->toContainNone('admin@')
        ->and(Delivery::query()->sole()->status)->toBe(DeliveryStatus::Failed)
        ->and(DB::table('jobs')->count())->toBe(0);
});

it('limits the tests of each person', function () {
    $notification = notifyOf($this->form);
    $this->actingAs(admin());
    $test = fn () => $this->postJson(notificationUrl('test'), ['id' => $notification->id]);

    foreach (range(1, 5) as $_) {
        $test()->assertOk();
    }
    $test()->assertStatus(400)->assertJsonPath('message', 'Too many tests. Try again in 60 seconds.');
    expect(sentEmails())->toHaveCount(5);

    $this->travel(61)->seconds();
    $test()->assertOk();
});
