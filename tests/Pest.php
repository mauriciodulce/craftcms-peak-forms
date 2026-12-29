<?php

use CraftCms\Cms\Config\GeneralConfig;
use CraftCms\Cms\Database\Factories\UserFactory;
use CraftCms\Cms\Edition;
use CraftCms\Cms\ProjectConfig\ProjectConfig;
use CraftCms\Cms\Support\Url;
use CraftCms\Cms\User\Models\User;
use CraftCms\Cms\User\UserPermissions;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use MauricioDulce\PeakForms\Data\FormDefinition;
use MauricioDulce\PeakForms\Elements\Submission as SubmissionElement;
use MauricioDulce\PeakForms\Exporters\SubmissionCsv;
use MauricioDulce\PeakForms\Forms;
use MauricioDulce\PeakForms\Models\Form;
use MauricioDulce\PeakForms\Models\Notification;
use MauricioDulce\PeakForms\Models\Submission;
use MauricioDulce\PeakForms\RecordSubmission;
use MauricioDulce\PeakForms\Tests\TestCase;
use MauricioDulce\PeakForms\Tests\UnreliableTransport;

pest()->extend(TestCase::class)->in('Feature');

// `not->toContain('a', 'b')` passes as soon as one of them is missing.
expect()->extend('toContainNone', function (string ...$needles) {
    foreach ($needles as $needle) {
        expect($this->value)->not->toContain($needle);
    }

    return $this;
});

const FORM_UID = '11111111-1111-4111-8111-111111111111';
const NAME_UID = '22222222-2222-4222-8222-222222222222';
const ALL_FORMS = 'elements:peak-form-submission:form:all';
const EMAIL_UID = '33333333-3333-4333-8333-333333333333';
const MANAGER = ['accessPlugin-craftcms-peak-forms', Notification::PERMISSION];

/** @return array<string, mixed> */
function formConfig(): array
{
    return [
        'name' => 'Contact',
        'handle' => 'contact',
        'fields' => [
            NAME_UID => ['type' => 'text', 'handle' => 'fullName', 'name' => 'Full name', 'required' => true],
            EMAIL_UID => ['type' => 'email', 'handle' => 'email', 'name' => 'Email', 'required' => false],
        ],
        'layout' => [[NAME_UID], [EMAIL_UID]],
        'button' => 'Send',
        'successMessage' => 'Thank you. We have received your message.',
        'turnstile' => false,
    ];
}

/** @param array<string, mixed> $config */
function saveForm(array $config = [], string $uid = FORM_UID): Form
{
    app(Forms::class)->save(FormDefinition::fromConfig($uid, [...formConfig(), ...$config]));

    return app(Forms::class)->find($uid);
}

function admin(): User
{
    return User::query()->where('admin', true)->firstOrFail();
}

/** @param array<string, scalar|null> $answers */
function submit(Form $form, array $answers = [], ?string $ip = '203.0.113.87'): Submission
{
    return app(RecordSubmission::class)($form, ['fullName' => 'Zzyzx Placeholder', 'email' => 'zzyzx@example.com', ...$answers], $ip);
}

/** @param array<string, mixed> $attributes */
function notifyOf(Form $form, array $attributes = []): Notification
{
    return Notification::query()->create([
        'formUid' => $form->uid,
        'name' => 'Front desk',
        'recipients' => ['admin@example.com'],
        'subject' => 'New submission: Contact',
        ...$attributes,
    ])->refresh();
}

function notificationUrl(string $action): string
{
    return Url::cpUrl("actions/craftcms-peak-forms/notifications/{$action}");
}

/** @param array<string, mixed> $changes */
function notificationPayload(array $changes = []): array
{
    return [
        'formUid' => FORM_UID,
        'name' => 'Front desk',
        'enabled' => '1',
        'recipients' => "admin@example.com\r\n desk@example.com \r\nADMIN@example.com\r\n",
        'subject' => 'New submission: Contact',
        'replyTo' => Notification::NOBODY,
        'replyToAddress' => '',
        'text' => "Call them.\nToday.",
        ...$changes,
    ];
}

function work(): void
{
    Artisan::call('queue:work', ['--stop-when-empty' => true, '--sleep' => 0]);
}

/** @param list<Throwable> $errors */
function mailServer(array $errors = [], string $name = 'smtp://unreliable'): UnreliableTransport
{
    $server = new UnreliableTransport($errors, $name);
    Mail::extend('unreliable', fn () => $server);
    config(['mail.default' => 'unreliable', 'mail.mailers.unreliable' => ['transport' => 'unreliable', 'username' => 'site-login']]);

    return $server;
}

/** @return list<string> Every email as it left, with its headers and both versions. */
function sentEmails(): array
{
    return Mail::mailer()->getSymfonyTransport()->messages()
        ->map(fn ($sent): string => quoted_printable_decode($sent->getMessage()->toString()))->values()->all();
}

function csv(): string
{
    return new SubmissionCsv()->export(SubmissionElement::find());
}

/** @return list<list<string>> */
function csvRows(): array
{
    return array_map(fn (string $line): array => str_getcsv($line, escape: ''), explode("\n", trim(csv())));
}

/** Leaves the submission as it would be after losing the `APP_KEY` it was written with. */
function loseKeyOf(Submission $submission): void
{
    $other = new Encrypter(random_bytes(32), 'AES-256-CBC');
    DB::table(Submission::TABLE)->where('id', $submission->id)->update([
        'answers' => $other->encryptString('{}'),
        'ip' => $other->encryptString('203.0.113.87'),
    ]);
}

/** @return array<string, mixed> */
function formPayload(): array
{
    $config = formConfig();

    return [
        'name' => $config['name'],
        'handle' => $config['handle'],
        'form' => json_encode(['fields' => $config['fields'], 'layout' => $config['layout']]),
    ];
}

function saveUrl(): string
{
    return Url::cpUrl('actions/craftcms-peak-forms/forms/save');
}

function lockAdminChanges(): void
{
    app(GeneralConfig::class)->allowAdminChanges = false;
    app(ProjectConfig::class)->readOnly = true;
}

/** @param list<string> $permissions */
function signInWith(array $permissions): User
{
    Edition::set(Edition::Pro);
    $user = UserFactory::new()->create(['admin' => false]);
    app(UserPermissions::class)->saveUserPermissions($user->id, ['accessCp', ...$permissions]);

    // Craft signs out a session that changes user.
    test()->flushSession()->actingAs($user);

    return $user;
}

/** @param array<string, mixed> $parameters */
function export(string $type, array $parameters = []): TestResponse
{
    return test()->postJson(Url::cpUrl('actions/element-indexes/export'), [
        'elementType' => SubmissionElement::class,
        'context' => 'index',
        'source' => '*',
        'type' => $type,
        ...$parameters,
    ]);
}

/** One field of each type, some of them required. */
function everyType(): array
{
    $options = ['options' => ['Morning', 'Afternoon', 'Evening, late']];
    $types = [
        'text' => ['required' => true, 'instructions' => 'As in your documents', 'autocomplete' => 'name'],
        'email' => [],
        'tel' => ['required' => true],
        'textarea' => [],
        'date' => ['autocomplete' => 'bday'],
        'select' => $options,
        'radio' => [...$options, 'required' => true],
        'checkboxes' => [...$options, 'required' => true],
        'checkbox' => ['required' => true],
    ];
    $fields = [];

    foreach (array_keys($types) as $index => $type) {
        $fields[sprintf('00000000-0000-4000-8000-%012d', $index)] = [
            'type' => $type, 'handle' => "{$type}Field", 'name' => "My {$type}", ...$types[$type],
        ];
    }

    return ['fields' => $fields, 'layout' => array_map(fn (string $uid): array => [$uid], array_keys($fields))];
}

/** @param array<string, mixed> $attributes */
function html(array $attributes): string
{
    return Blade::render('<x-craftcms-peak-forms::form :$form :$answers :$fieldErrors :$message :$id class="mt-8" />', [
        'form' => null, 'answers' => null, 'fieldErrors' => [], 'message' => null, 'id' => null, ...$attributes,
    ]);
}
