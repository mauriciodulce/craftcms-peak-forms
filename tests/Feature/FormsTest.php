<?php

use CraftCms\Cms\ProjectConfig\ProjectConfig;
use MauricioDulce\PeakForms\Forms;
use MauricioDulce\PeakForms\Models\Form;

it('saves a form in the project config and in its table', function () {
    $form = saveForm();

    expect(app(ProjectConfig::class)->get(Forms::CONFIG_PATH.'.'.FORM_UID)['handle'])->toBe('contact')
        ->and($form->name)->toBe('Contact')
        ->and($form->layout)->toBe([[NAME_UID], [EMAIL_UID]]);
});

it('updates the same row when a form changes', function () {
    $id = saveForm()->id;

    expect(saveForm(['name' => 'Contact us', 'handle' => 'contactUs'])->id)->toBe($id)
        ->and(Form::query()->count())->toBe(1);
});

it('deletes a form', function () {
    app(Forms::class)->delete(saveForm());

    expect(app(Forms::class)->find(FORM_UID))->toBeNull()
        ->and(app(ProjectConfig::class)->get(Forms::CONFIG_PATH.'.'.FORM_UID))->toBeNull();
});

it('rebuilds the project config from the table', function () {
    saveForm();
    $projectConfig = app(ProjectConfig::class);
    $projectConfig->muteEvents = true;
    $projectConfig->remove(Forms::CONFIG_PATH);
    $projectConfig->muteEvents = false;

    $projectConfig->rebuild();

    expect($projectConfig->get(Forms::CONFIG_PATH.'.'.FORM_UID)['name'])->toBe('Contact');
});
