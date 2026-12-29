<?php

use Illuminate\Testing\TestResponse;
use MauricioDulce\PeakForms\Elements\Submission as SubmissionElement;
use MauricioDulce\PeakForms\FormAccess;
use MauricioDulce\PeakForms\Forms;
use MauricioDulce\PeakForms\Models\Form;
use MauricioDulce\PeakForms\Models\Notification;

const OTHER_FORM = '44444444-4444-4444-8444-444444444444';

/** @param array<string, mixed> $changes */
function saveChanges(?Notification $notification, array $changes): TestResponse
{
    $current = $notification === null ? [] : [
        'id' => $notification->id,
        'enabled' => $notification->enabled ? '1' : '',
        'recipients' => implode("\n", $notification->recipients),
        'replyTo' => $notification->replyTo,
    ];

    return test()->postJson(notificationUrl('save'), notificationPayload([...$current, ...$changes]));
}

/** What a person with only the permission to manage notifications could still add. */
dataset('people without access', [
    'nothing else' => [fn () => []],
    'the submissions of no form' => [fn () => [SubmissionElement::permission('view')]],
    'the submissions of another form' => [fn () => [SubmissionElement::permission('view'), FormAccess::permission(OTHER_FORM)]],
    'the form, but no submissions' => [fn () => [ALL_FORMS]],
]);

beforeEach(function () {
    $this->form = saveForm();
    saveForm(['handle' => 'other'], OTHER_FORM);
});

it('lets only those who can see the submissions of a form choose its visitors’ address', function (Closure $extra) {
    signInWith([...MANAGER, ...$extra()]);

    $this->get(route('craftcms-peak-forms.notifications.create', FORM_UID))->assertOk()
        ->assertDontSee('the answer of')
        ->assertSee('you have to be able to see the submissions of this form');
    saveChanges(null, ['replyTo' => EMAIL_UID])->assertUnprocessable()
        ->assertJsonValidationErrors(['replyTo' => 'Only somebody who can see the submissions of this form can choose an answer of the visitor.']);
    $plain = notifyOf($this->form);
    saveChanges($plain, ['replyTo' => EMAIL_UID])->assertUnprocessable()->assertJsonValidationErrors('replyTo');

    expect(Notification::query()->pluck('replyTo')->all())->toBe([Notification::NOBODY]);
})->with('people without access');

it('lets those who can see the submissions choose it and change the recipients', function () {
    signInWith([...MANAGER, SubmissionElement::permission('view'), FormAccess::permission(FORM_UID)]);
    $this->get(route('craftcms-peak-forms.notifications.create', FORM_UID))->assertOk()->assertSee('the answer of');

    saveChanges(null, ['replyTo' => EMAIL_UID])->assertOk();
    saveChanges(Notification::query()->sole(), ['recipients' => 'new@example.com'])->assertOk();

    expect(Notification::query()->sole())->replyTo->toBe(EMAIL_UID)->recipients->toBe(['new@example.com']);
});

it('does not let anybody else send that address somewhere else', function (Closure $extra) {
    $notification = notifyOf($this->form, ['replyTo' => EMAIL_UID, 'recipients' => ['admin@example.com', 'desk@example.com']]);
    signInWith([...MANAGER, ...$extra()]);
    $why = 'Each email has the address of the visitor, and you cannot see the submissions of this form.';

    $this->get(route('craftcms-peak-forms.notifications.edit', $notification->id))->assertOk()->assertSee($why);
    foreach (['me@example.com', "admin@example.com\ndesk@example.com\nme@example.com", 'admin@example.com'] as $recipients) {
        saveChanges($notification, ['recipients' => $recipients])->assertUnprocessable()->assertJsonValidationErrors(['recipients' => $why]);
    }
    saveChanges($notification, ['recipients' => 'me@example.com', 'formUid' => OTHER_FORM])->assertUnprocessable();
    saveChanges($notification, ['recipients' => 'me@example.com', 'replyTo' => strtoupper(EMAIL_UID)])->assertUnprocessable();

    expect($notification->fresh())->recipients->toBe(['admin@example.com', 'desk@example.com'])->formUid->toBe(FORM_UID)->replyTo->toBe(EMAIL_UID);
})->with('people without access');

it('lets them change the rest, and take the address out before they change the recipients', function () {
    $notification = notifyOf($this->form, ['replyTo' => EMAIL_UID]);
    signInWith(MANAGER);

    saveChanges($notification, ['name' => 'Reception', 'recipients' => ' admin@example.com ', 'formUid' => OTHER_FORM])->assertOk();
    expect($notification->refresh())->name->toBe('Reception')->formUid->toBe(FORM_UID)->replyTo->toBe(EMAIL_UID);

    saveChanges($notification, ['recipients' => 'me@example.com', 'replyTo' => Notification::NOBODY])->assertOk();
    expect($notification->refresh())->recipients->toBe(['me@example.com'])->replyTo->toBe(Notification::NOBODY);

    saveChanges($notification, ['replyTo' => EMAIL_UID])->assertUnprocessable();
});

it('does not let them turn it on again', function () {
    $notification = notifyOf($this->form, ['replyTo' => EMAIL_UID, 'enabled' => false]);
    signInWith(MANAGER);

    saveChanges($notification, ['enabled' => '1'])->assertUnprocessable()->assertJsonValidationErrors('enabled');

    expect($notification->fresh()->enabled)->toBeFalse();
});

it('also protects it while the field or the form is missing, because they can come back', function (Closure $remove) {
    $notification = notifyOf($this->form, ['replyTo' => EMAIL_UID]);
    $remove($this->form);
    signInWith([...MANAGER, SubmissionElement::permission('view'), FormAccess::permission(OTHER_FORM)]);

    saveChanges($notification, ['recipients' => 'me@example.com'])->assertUnprocessable()->assertJsonValidationErrors('recipients');

    expect($notification->fresh()->recipients)->toBe(['admin@example.com']);
})->with([
    'field' => [fn () => saveForm(['fields' => array_slice(formConfig()['fields'], 0, 1), 'layout' => [[NAME_UID]]])],
    'form' => [fn (Form $form) => app(Forms::class)->delete($form)],
]);
