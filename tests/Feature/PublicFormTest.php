<?php

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use MauricioDulce\PeakForms\Http\Requests\SubmitFormRequest;
use MauricioDulce\PeakForms\Models\Submission;
use MauricioDulce\PeakForms\Plugin;
use MauricioDulce\PeakForms\Support\SubmissionLimit;

const ANSWERS = ['fullName' => 'Zzyzx Placeholder', 'email' => 'zzyzx@example.com'];

function send(array $answers = ANSWERS, array $extra = [], array $headers = []): TestResponse
{
    return test()->postJson('/peak-forms/'.FORM_UID, ['answers' => $answers, ...$extra], $headers);
}

function useTurnstile(bool $passes = true): void
{
    config(['craftcms-peak-forms' => []]);
    $settings = Plugin::getInstance()->getSettings();
    $settings->turnstileSiteKey = '1x00000000000000000000AA';
    $settings->turnstileSecretKey = '1x0000000000000000000000000000000AA';
    Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => $passes, 'error-codes' => $passes ? [] : ['invalid-input-response']])]);
}

it('stores a submission sent by a script', function () {
    saveForm();

    send()->assertCreated()->assertHeader('Cache-Control', 'no-store, private')->assertDontSee('Zzyzx');

    expect(Submission::query()->sole()->labelledAnswers())->toMatchArray([
        ['uid' => NAME_UID, 'label' => 'Full name', 'value' => 'Zzyzx Placeholder'],
        ['uid' => EMAIL_UID, 'label' => 'Email', 'value' => 'zzyzx@example.com'],
    ])->and(Submission::query()->sole()->ip)->toBe('127.0.0.1');
});

it('stores every type of answer', function () {
    saveForm(everyType());

    send([
        'textField' => 'A', 'emailField' => '', 'telField' => '+1 (504) 555-0100 ext. 2', 'textareaField' => "One\nTwo", 'dateField' => '1990-02-28',
        'selectField' => 'Evening, late', 'radioField' => 'Morning', 'checkboxesField' => ['Morning', 'Evening, late'], 'checkboxField' => '1',
    ])->assertCreated();

    expect(array_values(Submission::query()->sole()->answers))->toBe([
        'A', null, '+1 (504) 555-0100 ext. 2', "One\nTwo", '1990-02-28', 'Evening, late', 'Morning', ['Morning', 'Evening, late'], true,
    ]);
});

it('explains each wrong answer in the order of the form', function () {
    saveForm(everyType());

    $response = send([
        'emailField' => 'nobody', 'telField' => '555', 'textareaField' => str_repeat('a', 5001), 'dateField' => '2026-02-30',
        'selectField' => 'Midnight', 'radioField' => ['Morning'], 'checkboxesField' => ['Morning', 'Midnight'],
    ])->assertUnprocessable();

    expect($response->json('message'))->toBe('Please correct the 9 answers below.')
        ->and($response->json('errors'))->toBe([
            'textField' => 'My text is required.',
            'emailField' => 'Enter an email address like name@example.com.',
            'telField' => 'Enter a phone number with at least 7 digits.',
            'textareaField' => 'My textarea must have 5000 characters or fewer.',
            'dateField' => 'Enter a valid date.',
            'selectField' => 'Choose one of the options.',
            'radioField' => 'Check this answer and try again.',
            'checkboxesField' => 'Choose one of the options.',
            'checkboxField' => 'Check “My checkbox” to continue.',
        ])
        ->and(Submission::query()->count())->toBe(0);
});

it('refuses a huge list of options without spending time on it', function (array $list) {
    saveForm(everyType());
    $start = hrtime(true);

    send(['checkboxesField' => $list])->assertUnprocessable()->assertJsonPath('errors.checkboxesField', 'Check this answer and try again.');

    expect((hrtime(true) - $start) / 1e9)->toBeLessThan(1.0);
})->with([
    'one option many times' => fn () => array_fill(0, 20_000, 'Morning'),
    'lists inside the list' => fn () => array_fill(0, 20_000, ['Morning']),
]);

it('explains a wrong list of options', function (array $list, string $message) {
    saveForm(everyType());

    send(['checkboxesField' => $list])->assertJsonPath('errors.checkboxesField', $message);
})->with([
    'unknown' => [['Morning', 'Midnight'], 'Choose one of the options.'],
    'repeated' => [['Morning', 'Morning'], 'Choose each option only once.'],
    'not text' => [[['Morning']], 'Check this answer and try again.'],
]);

it('refuses text that is not UTF-8 instead of failing', function () {
    saveForm();

    $this->post('/peak-forms/'.FORM_UID, ['answers' => ['fullName' => "abc\xFF"]])
        ->assertUnprocessable()
        ->assertSee('Check this answer and try again.');
});

it('counts a whole IPv6 network as one visitor', function (string $first, string $second, bool $same) {
    $key = fn (string $ip): string => SubmissionLimit::for(Request::create('/', server: ['REMOTE_ADDR' => $ip]))->key;

    expect($key($first) === $key($second))->toBe($same);
})->with([
    'same network' => ['2001:db8:1:1::1', '2001:db8:1:1:ffff::2', true],
    'another network' => ['2001:db8:1:1::1', '2001:db8:1:2::1', false],
    'IPv4 neighbours' => ['203.0.113.1', '203.0.113.2', false],
]);

it('checks one field without storing anything', function () {
    saveForm();
    $only = ['Precognition' => 'true', 'Precognition-Validate-Only' => 'answers.email'];

    send(['email' => 'nobody'], headers: $only)->assertUnprocessable()->assertJsonPath('errors', ['email' => 'Enter an email address like name@example.com.']);
    send(['email' => 'zzyzx@example.com'], headers: $only)->assertNoContent();

    expect(Submission::query()->count())->toBe(0);
});

it('answers with a page of its own to a browser without JavaScript', function () {
    saveForm();
    $url = '/peak-forms/'.FORM_UID;

    $this->post($url, ['answers' => ['fullName' => '<b>Zzyzx</b>', 'email' => 'nobody']])
        ->assertUnprocessable()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertSee('<title>Error: Contact</title>', false)
        ->assertSee('value="&lt;b&gt;Zzyzx&lt;/b&gt;"', false)
        ->assertSee('-email">Enter an email address like name@example.com.</a>', false)
        ->assertSessionMissing('_old_input')
        ->assertSessionMissing('errors');

    $this->post($url, ['answers' => ANSWERS])->assertCreated()->assertSee('Thank you. We have received your message.')->assertDontSee('Zzyzx');
    expect(Submission::query()->count())->toBe(1);
});

it('goes back to the page of the form, or to the start of the site', function (string $referer, string $expected) {
    saveForm();

    $this->post('/peak-forms/'.FORM_UID, [], ['referer' => $referer])->assertSee('<a href="'.$expected.'">Go back', false);
})->with([
    'its page' => fn () => [url('/contact'), url('/contact')],
    'second attempt' => fn () => [url('/peak-forms/'.FORM_UID), url('/')],
    'another site' => fn () => ['https://evil.example/', url('/')],
]);

it('refuses a submission with the honeypot filled in, and says so', function () {
    saveForm();

    send(extra: [SubmitFormRequest::HONEYPOT => 'spam'])->assertUnprocessable()->assertJsonPath('message', 'Your message was not sent. Please try again.');
    expect(Submission::query()->count())->toBe(0);
});

it('limits submissions and checks of a visitor apart, without keeping the address', function () {
    saveForm();
    $check = ['Precognition' => 'true', 'Precognition-Validate-Only' => 'answers.email'];

    foreach (range(1, 10) as $ignored) {
        send()->assertCreated();
    }

    send()->assertTooManyRequests()->assertJsonPath('message', 'Too many attempts. Wait a minute and try again.');
    send(headers: $check)->assertNoContent();
    $this->post('/peak-forms/'.FORM_UID, ['answers' => ANSWERS])->assertTooManyRequests()->assertSee('value="Zzyzx Placeholder"', false);

    expect(Submission::query()->count())->toBe(10);
});

it('does not find a form that is gone or has no fields', function () {
    send()->assertNotFound();
    saveForm(['fields' => [], 'layout' => []]);
    send()->assertNotFound();
});

it('asks Cloudflare only when the rest is right, without the address of the visitor', function () {
    saveForm(['turnstile' => true]);
    useTurnstile();
    $token = ['cf-turnstile-response' => 'XXXX.DUMMY.TOKEN.XXXX'];

    expect(html(['form' => 'contact']))->toContain('data-sitekey="1x00000000000000000000AA"')->not->toContain('1x0000000000000000000000000000000AA');

    send(['fullName' => ''], $token)->assertUnprocessable();
    Http::assertNothingSent();

    send(extra: $token)->assertCreated();
    Http::assertSentCount(1);
    Http::assertSent(fn ($request): bool => $request->data() === ['secret' => '1x0000000000000000000000000000000AA', 'response' => 'XXXX.DUMMY.TOKEN.XXXX']);
});

it('refuses a submission that Cloudflare did not approve', function (Closure $prepare, array $extra) {
    saveForm(['turnstile' => true]);
    useTurnstile(passes: false);
    $prepare();

    send(extra: $extra)->assertUnprocessable()->assertJsonPath('message', 'We could not check that you are not a robot. Please try again.');
    expect(Submission::query()->count())->toBe(0);
})->with([
    'refused token' => [fn () => null, ['cf-turnstile-response' => 'token']],
    'no token' => [fn () => null, []],
    'token as a list' => [fn () => null, ['cf-turnstile-response' => ['token']]],
    'no secret key' => [fn () => Plugin::getInstance()->getSettings()->turnstileSecretKey = '', ['cf-turnstile-response' => 'token']],
    'Cloudflare down' => [fn () => Http::swap(new Factory()->fake(fn () => throw new ConnectionException('down'))), ['cf-turnstile-response' => 'token']],
]);
