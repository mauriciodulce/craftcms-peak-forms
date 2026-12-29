<?php

use CraftCms\Cms\Database\Table;
use CraftCms\Cms\Plugin\Plugins;
use CraftCms\Cms\Support\Facades\Elements;
use Illuminate\Support\Facades\DB;
use MauricioDulce\PeakForms\Elements\Submission as SubmissionElement;
use MauricioDulce\PeakForms\Forms;
use MauricioDulce\PeakForms\Models\Submission;
use MauricioDulce\PeakForms\Plugin;

/** Every row of every table. */
function everythingStored(): string
{
    return collect(DB::getSchemaBuilder()->getTables(schema: 'public'))
        ->map(fn (array $table) => DB::table($table['name'])->get()->toJson())
        ->implode("\n");
}

it('encrypts the answers and the address', function () {
    submit(saveForm());
    $row = DB::table(Submission::TABLE)->first();

    expect($row->answers)->not->toContain('Zzyzx')
        ->and($row->ip)->not->toContain('203.0.113')
        ->and(Submission::query()->first()->answers)->toBe([NAME_UID => 'Zzyzx Placeholder', EMAIL_UID => 'zzyzx@example.com'])
        ->and(Submission::query()->first()->ip)->toBe('203.0.113.87');
});

it('leaves no readable copy in any table', function () {
    submit(saveForm());
    $stored = everythingStored();

    expect(DB::table(Table::SEARCHINDEX)->count())->toBeGreaterThan(0)
        ->and(DB::table(Table::ACTIVITYEVENTS)->count())->toBeGreaterThan(0)
        ->and($stored)->toContain('Contact')
        ->and(stripos($stored, 'zzyzx'))->toBeFalse()
        ->and($stored)->not->toContain('203.0.113');
});

it('keeps answers out of the serialized element', function () {
    submit(saveForm());
    $element = SubmissionElement::find()->one();

    expect(json_encode($element->toArray()))->not->toContain('Zzyzx')->not->toContain('203.0.113')
        ->and($element->propertyAllowedInSandbox('answers'))->toBeFalse()
        ->and($element->propertyAllowedInSandbox('ip'))->toBeFalse();
});

it('anonymizes the address when the setting says so', function () {
    app(Plugins::class)->savePluginSettings(Plugin::getInstance(), ['ipMode' => 'anonymized']);

    expect(submit(saveForm())->fresh()->ip)->toBe('203.0.113.0');
});

it('ignores answers to fields the form does not have', function () {
    expect(submit(saveForm(), ['other' => 'x'])->answers)->toHaveKeys([NAME_UID, EMAIL_UID])->toHaveCount(2);
});

it('keeps old submissions intact when the form changes or goes away', function () {
    $form = saveForm();
    $submission = submit($form);
    $before = $submission->fresh()->labelledAnswers();

    saveForm([
        'fields' => [NAME_UID => ['type' => 'text', 'handle' => 'patient', 'name' => 'Your name']],
        'layout' => [[NAME_UID]],
    ]);
    expect($submission->fresh()->labelledAnswers())->toBe($before);

    app(Forms::class)->delete(app(Forms::class)->find(FORM_UID));
    expect($submission->fresh()->labelledAnswers())->toBe($before)
        ->and(SubmissionElement::find()->count())->toBe(1);
});

it('filters submissions by form', function () {
    submit(saveForm());
    submit(saveForm(['name' => 'Other', 'handle' => 'other'], '44444444-4444-4444-8444-444444444444'));

    expect(SubmissionElement::find()->formUid(FORM_UID)->count())->toBe(1)
        ->and(SubmissionElement::find()->formUid(FORM_UID)->one()->formName)->toBe('Contact')
        ->and(SubmissionElement::find()->count())->toBe(2);
});

it('exports one column per question', function () {
    submit(saveForm(), ['fullName' => '=SUM(1)', 'email' => '0']);
    submit(saveForm(['fields' => [NAME_UID => ['type' => 'text', 'handle' => 'fullName', 'name' => 'Your name']], 'layout' => [[NAME_UID]]]));

    $rows = csvRows();

    expect($rows[0])->toBe(['ID', 'Form', 'Date sent', 'Your name', 'Email'])
        ->and(collect($rows)->skip(1)->map(fn (array $row) => array_slice($row, 3))->all())
        ->toContain(["\t=SUM(1)", '0'], ['Zzyzx Placeholder', ''])
        ->and(collect($rows)->skip(1)->pluck(0)->map(fn (string $id): int => (int) $id)->sort()->values()->all())
        ->toBe(SubmissionElement::find()->pluck('id')->sort()->values()->all());
});

it('keeps spreadsheets from reading an answer as a formula', function (string $answer, string $cell) {
    submit(saveForm(), ['fullName' => $answer]);

    expect(str_getcsv(explode("\n", csv(), 2)[1], escape: '')[3])->toBe($cell);
})->with([
    'at the start' => ['=1+1', "\t=1+1"],
    'after a semicolon' => ['x;=1+1', "x;\t=1+1"],
    'after a tab' => ["x\t@SUM(1)", "x\t\t@SUM(1)"],
    'after a line break' => ["x\n-1", "x\n\t-1"],
    'inside a word' => ['anne-marie+1=2', 'anne-marie+1=2'],
]);

it('deletes the row with its element', function () {
    submit(saveForm());
    Elements::deleteElement(SubmissionElement::find()->one(), hardDelete: true);

    expect(Submission::query()->count())->toBe(0);
});
