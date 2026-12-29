<?php

use CraftCms\Cms\Database\Table;
use CraftCms\Cms\Plugin\Plugins;
use CraftCms\Cms\ProjectConfig\ProjectConfig;
use CraftCms\Cms\Support\Facades\Elements;
use CraftCms\Cms\Support\Url;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use MauricioDulce\PeakForms\Elements\Submission as SubmissionElement;
use MauricioDulce\PeakForms\Exceptions\SubmissionsRemain;
use MauricioDulce\PeakForms\Forms;
use MauricioDulce\PeakForms\Models\AccessLogEntry;
use MauricioDulce\PeakForms\Models\Delivery;
use MauricioDulce\PeakForms\Models\Form;
use MauricioDulce\PeakForms\Models\Notification;
use MauricioDulce\PeakForms\Models\Submission;

it('creates its tables', function () {
    expect(Schema::hasTable(Form::TABLE))->toBeTrue()
        ->and(Schema::hasTable(Submission::TABLE))->toBeTrue();
});

it('refuses to be uninstalled while there are submissions, also in the trash', function () {
    submit(saveForm());
    submit(saveForm());
    Elements::deleteElement(SubmissionElement::find()->one());
    $uninstall = fn () => app(Plugins::class)->uninstallPlugin('craftcms-peak-forms');

    expect($uninstall)->toThrow(SubmissionsRemain::class, 'Peak Forms still has 2 submissions. Export what you need, delete them permanently and try again.')
        ->and(Submission::query()->count())->toBe(2)
        ->and(app(Forms::class)->all())->toHaveCount(1);

    $this->actingAs(admin())->postJson(Url::cpUrl('settings/plugins/craftcms-peak-forms/uninstall'))
        ->assertStatus(409)
        ->assertJsonPath('message', 'Peak Forms still has 2 submissions. Export what you need, delete them permanently and try again.');
});

it('finds its submissions again after a forced uninstall', function () {
    submit(saveForm());
    app(Plugins::class)->uninstallPlugin('craftcms-peak-forms', force: true);
    expect(Submission::query()->count())->toBe(1);

    app(Plugins::class)->installPlugin('craftcms-peak-forms');

    expect(SubmissionElement::find()->one()->getModel()->answers[NAME_UID])->toBe('Zzyzx Placeholder');
});

it('brings a phase 1 database up to date without touching its data', function () {
    $submission = submit(saveForm());
    Schema::drop(AccessLogEntry::TABLE);
    Schema::table(Form::TABLE, fn (Blueprint $table) => $table->dropColumn('settings'));

    $migration = require dirname(__DIR__, 2).'/database/migrations/2026_12_29_000000_add_form_settings_and_access_log.php';
    $migration->up();
    $migration->up();

    $form = app(Forms::class)->find(FORM_UID)->definition();
    expect($form->button)->toBe('Send')
        ->and($form->turnstile)->toBeFalse()
        ->and(AccessLogEntry::query()->count())->toBe(0)
        ->and($submission->fresh()->answers[NAME_UID])->toBe('Zzyzx Placeholder');
});

it('adds the notifications to an existing site without touching its data', function () {
    $submission = submit(saveForm());
    $migration = require dirname(__DIR__, 2).'/database/migrations/2026_12_30_000000_create_notifications.php';
    $migration->down();

    $migration->up();
    $notification = notifyOf(app(Forms::class)->find(FORM_UID));
    $migration->up();

    expect($notification->fresh()->recipients)->toBe(['admin@example.com'])
        ->and($submission->fresh()->answers[NAME_UID])->toBe('Zzyzx Placeholder');
});

it('gives the uncertain emails of an existing site their own status and keeps the rest', function () {
    $notification = notifyOf(saveForm());
    $rows = [
        ['failed', 'It may have arrived, so it is not sent again. Connection timed out', 'unknown'],
        ['failed', 'The job stopped halfway. The email may have arrived, so it is not sent again.', 'unknown'],
        ['failed', 'Connection refused', 'failed'],
        ['failed', null, 'failed'],
        ['waiting', 'Connection refused', 'waiting'],
        ['sent', null, 'sent'],
    ];
    foreach ($rows as [$status, $error]) {
        Delivery::start($notification, 'Contact', 7)->update(['status' => $status, 'error' => $error, 'attempts' => 2]);
    }
    $before = DB::table(Delivery::TABLE)->orderBy('id')->get()->map(fn (object $row): array => [...(array) $row, 'status' => null]);

    $migration = require dirname(__DIR__, 2).'/database/migrations/2026_12_31_000000_mark_uncertain_deliveries.php';
    $migration->up();
    $migration->up();

    $after = DB::table(Delivery::TABLE)->orderBy('id')->get();
    expect($after->pluck('status')->all())->toBe(array_column($rows, 2))
        ->and($after->map(fn (object $row): array => [...(array) $row, 'status' => null])->all())->toBe($before->all());
});

it('leaves nothing behind when it is uninstalled', function () {
    notifyOf($form = saveForm());
    submit($form);
    Submission::query()->first()->delete();

    app(Plugins::class)->uninstallPlugin('craftcms-peak-forms');

    expect(Schema::hasTable(Form::TABLE))->toBeFalse()
        ->and(Schema::hasTable(Submission::TABLE))->toBeFalse()
        ->and(Schema::hasTable(AccessLogEntry::TABLE))->toBeFalse()
        ->and(Schema::hasTable(Notification::TABLE))->toBeFalse()
        ->and(Schema::hasTable(Delivery::TABLE))->toBeFalse()
        ->and(DB::table(Table::ELEMENTS)->where('type', SubmissionElement::class)->count())->toBe(0)
        ->and(app(ProjectConfig::class)->get(Forms::CONFIG_PATH))->toBeNull()
        ->and(app(ProjectConfig::class)->get('plugins.craftcms-peak-forms'))->toBeNull();
});
