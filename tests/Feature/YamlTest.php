<?php

use CraftCms\Cms\ProjectConfig\ProjectConfig;
use CraftCms\Cms\Support\Facades\Path;
use Illuminate\Support\Facades\File;
use MauricioDulce\PeakForms\Data\FormDefinition;
use MauricioDulce\PeakForms\Exceptions\InvalidForm;
use MauricioDulce\PeakForms\Forms;
use Symfony\Component\Yaml\Yaml;

afterEach(fn () => File::deleteDirectory(Path::config('project')));

function formFile(): string
{
    return Path::config('project/peakForms/contact--'.FORM_UID.'.yaml');
}

/** @param array<string, mixed> $changes */
function editFormFile(array $changes): void
{
    File::put(formFile(), Yaml::dump([...Yaml::parseFile(formFile()), ...$changes], 10));
    app(ProjectConfig::class)->applyExternalChanges();
}

/** @return array{array<string, array<string, mixed>>, list<string>} */
function fiveFields(): array
{
    $fields = [];

    foreach (range(1, 5) as $number) {
        $fields[sprintf('00000000-0000-4000-8000-%012d', $number)] = ['type' => 'text', 'handle' => "field{$number}", 'name' => "Field {$number}"];
    }

    return [$fields, array_keys($fields)];
}

beforeEach(function () {
    [$fields, $uids] = fiveFields();
    saveForm(['fields' => $fields, 'layout' => array_map(fn (string $uid) => [$uid], $uids)]);
    app(ProjectConfig::class)->saveModifiedConfigData();
    app(ProjectConfig::class)->writeYamlFiles(force: true);
});

it('writes one readable file per form', function () {
    expect(File::get(formFile()))
        ->toContain("handle: contact\n")
        ->toContain("layout:\n  -\n    - 00000000-0000-4000-8000-000000000001 # Field 1\n");
});

it('applies a layout edited by hand', function () {
    $uids = fiveFields()[1];
    $id = app(Forms::class)->find(FORM_UID)->id;

    editFormFile(['layout' => [[$uids[4], $uids[0], $uids[1]], [$uids[2], $uids[3]]]]);

    $form = app(Forms::class)->find(FORM_UID);
    expect($form->layout)->toBe([[$uids[4], $uids[0], $uids[1]], [$uids[2], $uids[3]]])
        ->and($form->id)->toBe($id);
});

it('applies the texts, options and Turnstile edited by hand', function () {
    $fields = fiveFields()[0];
    $uid = array_key_first($fields);
    $fields[$uid] = [...$fields[$uid], 'type' => 'select', 'options' => ['Morning', 2], 'instructions' => 'Pick one'];

    editFormFile(['fields' => $fields, 'button' => 'Send message', 'successMessage' => 'We will call you.', 'turnstile' => true]);

    $form = app(Forms::class)->find(FORM_UID)->definition();
    expect($form->button)->toBe('Send message')
        ->and($form->successMessage)->toBe('We will call you.')
        ->and($form->turnstile)->toBeTrue()
        ->and($form->fields[$uid]->options)->toBe(['Morning', '2'])
        ->and($form->fields[$uid]->instructions)->toBe('Pick one');
});

it('still applies a file from the first version, without texts or Turnstile', function () {
    $config = Yaml::parseFile(formFile());
    File::put(formFile(), Yaml::dump([...array_diff_key($config, FormDefinition::DEFAULTS), 'name' => 'Old'], 10));
    app(ProjectConfig::class)->applyExternalChanges();

    $form = app(Forms::class)->find(FORM_UID)->definition();
    expect($form->name)->toBe('Old')
        ->and($form->button)->toBe('Send')
        ->and($form->turnstile)->toBeFalse();
});

it('refuses wrong values and names the field', function (array $changes, string $message) {
    [$fields] = fiveFields();
    $uid = array_key_first($fields);

    expect(fn () => editFormFile(array_key_exists('type', $changes)
        ? ['fields' => [...$fields, $uid => [...$fields[$uid], ...$changes]]]
        : $changes))->toThrow(InvalidForm::class, $message);
})->with([
    'no options' => [['type' => 'radio'], 'Field 1'],
    'unknown autocomplete' => [['type' => 'text', 'autocomplete' => 'nonsense'], 'Field 1'],
    'Turnstile as text' => [['turnstile' => 'maybe'], 'urnstile'],
    'button as a list' => [['button' => ['a']], 'utton'],
]);

it('refuses a broken layout and keeps the saved form', function (Closure $layout, string $message) {
    $uids = fiveFields()[1];
    $before = app(Forms::class)->find(FORM_UID)->layout;

    expect(fn () => editFormFile(['layout' => $layout($uids)]))->toThrow(InvalidForm::class, $message)
        ->and(app(Forms::class)->find(FORM_UID)->layout)->toBe($before);
})->with([
    'unknown field' => [fn (array $uids) => [[...array_slice($uids, 0, 3), 'nope'], [$uids[3], $uids[4]]], 'Row 1 names a field that does not exist: nope.'],
    'repeated field' => [fn (array $uids) => [array_slice($uids, 0, 3), [$uids[3], $uids[4], $uids[0]]], 'is repeated in row 2.'],
    'five in a row' => [fn (array $uids) => [$uids], 'Row 1 has 5 fields; the maximum is 4.'],
]);

it('refuses a file whose key is not a UUID', function () {
    File::copy(formFile(), Path::config('project/peakForms/newsletter.yaml'));

    expect(fn () => app(ProjectConfig::class)->applyExternalChanges())
        ->toThrow(InvalidForm::class, 'The form “contact” is not valid. Its key is “newsletter” and must be a UUID. Name the file contact--')
        ->and(app(Forms::class)->all())->toHaveCount(1);
});

it('refuses two forms with the same handle', function () {
    $copy = '44444444-4444-4444-8444-444444444444';
    File::put(Path::config("project/peakForms/contact--{$copy}.yaml"), str_replace('name: Contact', 'name: Copy', File::get(formFile())));

    expect(fn () => app(ProjectConfig::class)->applyExternalChanges())
        ->toThrow(InvalidForm::class, 'The handle “contact” is also used by the form “')
        ->and(app(Forms::class)->all())->toHaveCount(1);
});

it('lets two forms swap their handles in one deploy', function () {
    $other = '44444444-4444-4444-8444-444444444444';
    saveForm(['name' => 'Other', 'handle' => 'other'], $other);
    app(ProjectConfig::class)->saveModifiedConfigData();
    app(ProjectConfig::class)->writeYamlFiles(force: true);

    foreach ([formFile() => 'other', Path::config("project/peakForms/other--{$other}.yaml") => 'contact'] as $file => $handle) {
        File::put($file, preg_replace('/^handle: .+$/m', "handle: {$handle}", File::get($file)));
    }
    app(ProjectConfig::class)->applyExternalChanges();

    expect(app(Forms::class)->find(FORM_UID)->handle)->toBe('other')
        ->and(app(Forms::class)->find($other)->handle)->toBe('contact');
});

it('deletes the form when its file is gone', function () {
    File::delete(formFile());
    app(ProjectConfig::class)->applyExternalChanges();

    expect(app(Forms::class)->find(FORM_UID))->toBeNull();
});
