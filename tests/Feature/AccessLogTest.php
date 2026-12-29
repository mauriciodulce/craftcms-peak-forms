<?php

use CraftCms\Cms\Database\Table;
use CraftCms\Cms\GarbageCollection\Events\RunningGarbageCollection;
use CraftCms\Cms\GarbageCollection\GarbageCollection;
use CraftCms\Cms\Plugin\Plugins;
use CraftCms\Cms\Support\Facades\Elements;
use Illuminate\Support\Facades\DB;
use MauricioDulce\PeakForms\AccessLog;
use MauricioDulce\PeakForms\Elements\Submission as SubmissionElement;
use MauricioDulce\PeakForms\Enums\AccessAction;
use MauricioDulce\PeakForms\Exporters\SubmissionCsv;
use MauricioDulce\PeakForms\Models\AccessLogEntry;
use MauricioDulce\PeakForms\Models\Submission;
use MauricioDulce\PeakForms\Plugin;
use MauricioDulce\PeakForms\PurgeExpiredSubmissions;

/** @return list<array{string, int, string|null}> */
function logged(): array
{
    return AccessLogEntry::query()->orderBy('id')->get()
        ->map(fn (AccessLogEntry $entry): array => [$entry->action->value, $entry->submissionId, $entry->userName])
        ->all();
}

function setRetention(int $days): void
{
    app(Plugins::class)->savePluginSettings(Plugin::getInstance(), ['retentionDays' => $days]);
}

function sentDaysAgo(Submission $submission, int $days, int $hours = 0): Submission
{
    DB::table(Submission::TABLE)->where('id', $submission->id)->update(['dateCreated' => now('UTC')->subDays($days)->subHours($hours)]);

    return $submission;
}

it('logs who opens, exports, deletes and restores a submission', function () {
    submit(saveForm());
    $element = SubmissionElement::find()->one();
    $this->actingAs(admin());

    $this->get(SubmissionElement::find()->one()->getCpEditUrl())->assertOk();
    export(SubmissionCsv::class)->assertOk();
    Elements::deleteElement($element);
    Elements::restoreElement(SubmissionElement::find()->trashed()->one());
    Elements::deleteElement(SubmissionElement::find()->one(), hardDelete: true);

    $name = admin()->asElement()->username;
    expect(logged())->toBe(array_map(
        fn (string $action): array => [$action, $element->id, $name],
        ['viewed', 'exported', 'deleted', 'restored', 'purged'],
    ));
});

it('shows when it happened, whatever the time zone of the site', function () {
    submit(saveForm());
    $element = SubmissionElement::find()->one();
    $zone = date_default_timezone_get();
    date_default_timezone_set('America/New_York');

    app(AccessLog::class)->record(AccessAction::Viewed, [$element->id => $element->getModel()]);
    $stored = DB::table(AccessLogEntry::TABLE)->value('dateCreated');
    $read = AccessLogEntry::query()->sole()->dateCreated;
    date_default_timezone_set($zone);

    expect($stored)->toStartWith(now('UTC')->format('Y-m-d H'))
        ->and(abs($read->diffInMinutes(now())))->toBeLessThan(1);
});

it('logs what the garbage collection takes out of the trash', function () {
    submit(saveForm());
    $element = SubmissionElement::find()->one();
    Elements::deleteElement($element);
    DB::table(Table::ELEMENTS)->where('id', $element->id)->update(['dateDeleted' => now()->subDays(60)]);

    app(GarbageCollection::class)->run(force: true);

    expect(logged())->toBe([['deleted', $element->id, null], ['purged', $element->id, null]])
        ->and(Submission::query()->count())->toBe(0);
});

it('does not blame the person whose browser runs the garbage collection', function (Closure $expire) {
    $submission = submit(saveForm());
    $id = SubmissionElement::find()->one()->id;
    $expire($submission);
    AccessLogEntry::query()->delete();

    $this->actingAs(admin());
    app(GarbageCollection::class)->run(force: true);

    expect(logged())->toBe([['purged', $id, null]]);
})->with([
    'trash' => [function () {
        $element = SubmissionElement::find()->one();
        Elements::deleteElement($element);
        DB::table(Table::ELEMENTS)->where('id', $element->id)->update(['dateDeleted' => now()->subDays(60)]);
    }],
    'retention' => [function (Submission $submission) {
        setRetention(30);
        sentDaysAgo($submission, 31);
    }],
]);

it('never writes the content in the log', function () {
    submit(saveForm());
    $this->actingAs(admin())->get(SubmissionElement::find()->one()->getCpEditUrl())->assertOk();

    expect(json_encode(DB::table(AccessLogEntry::TABLE)->get()))->toContain('Contact')->not->toContain('Zzyzx')->not->toContain('203.0.113');
});

it('does not log the list as if each submission had been opened', function () {
    submit(saveForm());
    $this->actingAs(admin())->get(route('craftcms-peak-forms.log'))->assertOk();
    SubmissionElement::find()->all();

    expect(logged())->toBe([]);
});

it('shows the log only to those with its permission', function () {
    submit(saveForm());
    $this->actingAs(admin())->get(SubmissionElement::find()->one()->getCpEditUrl())->assertOk();

    signInWith([SubmissionElement::permission('view'), ALL_FORMS]);
    $this->get(route('craftcms-peak-forms.log'))->assertForbidden();

    signInWith([SubmissionElement::permission('view'), ALL_FORMS, SubmissionElement::permission('log')]);
    $this->get(route('craftcms-peak-forms.log'))->assertOk()->assertSee('Viewed')->assertSee('Contact');
});

it('keeps everything until someone sets a retention period', function () {
    sentDaysAgo(submit(saveForm()), 4000);
    app(GarbageCollection::class)->run(force: true);

    expect(Submission::query()->count())->toBe(1);
});

it('deletes what is older than the retention period for good, trash included', function () {
    $form = saveForm();
    sentDaysAgo(submit($form), 31);
    sentDaysAgo(submit($form), 40);
    $recent = sentDaysAgo(submit($form), 29);
    Elements::deleteElement(SubmissionElement::find()->orderBy('id')->one());
    setRetention(30);

    app(GarbageCollection::class)->run(force: true);

    expect(Submission::query()->pluck('id')->all())->toBe([$recent->id])
        ->and(SubmissionElement::find()->status(null)->trashed(null)->count())->toBe(1)
        ->and(array_column(logged(), 0))->toBe(['deleted', 'purged', 'purged'])
        ->and(AccessLogEntry::query()->where('action', 'purged')->pluck('userId')->filter()->all())->toBe([]);
});

it('counts the retention period in the same way in every time zone', function (string $zone) {
    $form = saveForm();
    sentDaysAgo(submit($form), 30, hours: 1);
    $recent = sentDaysAgo(submit($form), 29, hours: 23);
    setRetention(30);
    $before = date_default_timezone_get();
    date_default_timezone_set($zone);

    app(PurgeExpiredSubmissions::class)->handle(new RunningGarbageCollection(app(GarbageCollection::class)));
    date_default_timezone_set($before);

    expect(Submission::query()->pluck('id')->all())->toBe([$recent->id]);
})->with(['America/New_York', 'Asia/Tokyo']);
