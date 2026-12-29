<?php

use MauricioDulce\PeakForms\Data\FormDefinition;
use MauricioDulce\PeakForms\Data\FormField;
use MauricioDulce\PeakForms\Exceptions\InvalidForm;

it('reads a config and writes it back unchanged', function () {
    expect(FormDefinition::fromConfig(FORM_UID, formConfig())->toConfig())->toBe(formConfig());
});

it('orders the fields by the layout', function () {
    $form = FormDefinition::fromConfig(FORM_UID, [...formConfig(), 'layout' => [[EMAIL_UID, NAME_UID]]]);

    expect(array_map(fn (FormField $field) => $field->handle, $form->orderedFields()))->toBe(['email', 'fullName']);
});

it('accepts a form without fields', function () {
    expect(FormDefinition::fromConfig(FORM_UID, ['name' => 'Empty', 'handle' => 'empty'])->orderedFields())->toBe([]);
});

it('explains what is wrong with a config', function (array $changes, string $message) {
    expect(fn () => FormDefinition::fromConfig(FORM_UID, array_replace(formConfig(), $changes)))
        ->toThrow(InvalidForm::class, $message);
})->with([
    'unknown field' => [
        ['layout' => [[NAME_UID], [EMAIL_UID, '99999999-9999-4999-8999-999999999999']]],
        'The form “contact” is not valid. Row 2 names a field that does not exist: 99999999-9999-4999-8999-999999999999.',
    ],
    'repeated field' => [
        ['layout' => [[NAME_UID, EMAIL_UID], [NAME_UID]]],
        'The field “Full name” ('.NAME_UID.') is repeated in row 2.',
    ],
    'field without a row' => [['layout' => [[NAME_UID]]], 'The field “Email” ('.EMAIL_UID.') is not in any row.'],
    'layout without rows' => [['layout' => [NAME_UID, EMAIL_UID]], 'Row 1 must be a list of field UIDs.'],
    'missing name' => [['name' => ' '], 'The form needs a name'],
    'bad handle' => [['handle' => '1 contact'], 'The form needs a handle'],
    'bad type' => [
        ['fields' => [NAME_UID => ['type' => 'color', 'handle' => 'a', 'name' => 'A']], 'layout' => [[NAME_UID]]],
        'needs one of these types: text, email, tel,',
    ],
    'bad required' => [
        ['fields' => [NAME_UID => ['type' => 'text', 'handle' => 'a', 'name' => 'A', 'required' => 'yes']], 'layout' => [[NAME_UID]]],
        'needs “required” to be true or false.',
    ],
    'bad key' => [
        ['fields' => ['name' => ['type' => 'text', 'handle' => 'a', 'name' => 'A']], 'layout' => [['name']]],
        'needs a UUID as its key.',
    ],
    'repeated handle' => [
        ['fields' => [
            NAME_UID => ['type' => 'text', 'handle' => 'email', 'name' => 'A'],
            EMAIL_UID => ['type' => 'email', 'handle' => 'Email', 'name' => 'B'],
        ]],
        'The handle “Email” is used by more than one field.',
    ],
]);

it('allows four fields in a row and refuses five', function () {
    $fields = [];

    foreach (range(1, 5) as $number) {
        $fields[sprintf('00000000-0000-4000-8000-%012d', $number)] = ['type' => 'text', 'handle' => "field{$number}", 'name' => "Field {$number}"];
    }

    $uids = array_keys($fields);
    $config = [...formConfig(), 'fields' => $fields, 'layout' => [array_slice($uids, 0, 4), [$uids[4]]]];

    expect(FormDefinition::fromConfig(FORM_UID, $config)->layout)->toHaveCount(2);

    expect(fn () => FormDefinition::fromConfig(FORM_UID, [...$config, 'layout' => [$uids]]))
        ->toThrow(InvalidForm::class, 'Row 1 has 5 fields; the maximum is 4.');
});
