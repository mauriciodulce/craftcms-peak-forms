<?php

use CraftCms\Cms\Database\Factories\EntryFactory;
use CraftCms\Cms\Database\Factories\EntryTypeFactory;
use CraftCms\Cms\Database\Factories\FieldFactory;
use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Field\FieldTypes;
use CraftCms\Cms\Support\Facades\Elements;
use CraftCms\Cms\Support\Facades\EntryTypes;
use CraftCms\Cms\Support\Facades\Fields;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use MauricioDulce\PeakForms\Fields\Form as FormField;
use MauricioDulce\PeakForms\Forms;

beforeEach(fn () => Factory::guessFactoryNamesUsing(
    fn (string $model): string => 'CraftCms\\Cms\\Database\\Factories\\'.class_basename($model).'Factory',
));

afterEach(fn () => Factory::flushState());

function entryWithForm(?string $value): Entry
{
    $field = FieldFactory::new()->create(['name' => 'Form', 'handle' => 'contactForm', 'type' => FormField::class]);
    $type = EntryTypeFactory::new()->withField($field)->create();
    $model = EntryFactory::new()->forEntryType($type)->create();
    Fields::refreshFields();
    EntryTypes::refreshEntryTypes();

    $entry = Entry::find()->id($model->id)->one();
    $entry->setFieldValue('contactForm', $value);
    expect(Elements::saveElement($entry))->toBeTrue();

    return Entry::find()->id($model->id)->one();
}

it('offers the field to any entry type', function () {
    expect(app(FieldTypes::class)->types()->all())->toContain(FormField::class);
});

it('keeps the chosen form in an entry and prints it', function () {
    $form = saveForm();
    $entry = entryWithForm(FORM_UID);

    expect($entry->contactForm->is($form))->toBeTrue()
        ->and((string) DB::table('elements_sites')->where('elementId', $entry->id)->value('content'))->toContain(FORM_UID)->not->toContain('fullName')
        ->and(Blade::render('<x-craftcms-peak-forms::form :form="$entry->contactForm" />', ['entry' => $entry]))->toContain('/peak-forms/'.FORM_UID);
});

it('prints nothing when the entry has no form', function () {
    $entry = entryWithForm(null);

    expect($entry->contactForm)->toBeNull()
        ->and(trim(Blade::render('<x-craftcms-peak-forms::form :form="$entry->contactForm" />', ['entry' => $entry])))->toBe('');
});

it('keeps the choice of an entry that is saved while its form is missing', function () {
    $form = saveForm();
    $id = entryWithForm(FORM_UID)->id;
    app(Forms::class)->delete($form);

    $entry = Entry::find()->id($id)->one();
    expect($entry->contactForm->exists)->toBeFalse()
        ->and(trim(Blade::render('<x-craftcms-peak-forms::form :form="$entry->contactForm" />', ['entry' => $entry])))->toBe('');
    $this->actingAs(admin())->get($entry->getCpEditUrl())->assertOk()->assertSee('A form that does not exist now');
    expect(Elements::saveElement($entry, saveContent: true))->toBeTrue();

    saveForm();
    expect(Entry::find()->id($id)->one()->contactForm->uid)->toBe(FORM_UID)
        ->and(Entry::find()->id($id)->one()->contactForm->exists)->toBeTrue();
});

it('only gives the name of the form to the search index', function () {
    $entry = entryWithForm(saveForm()->uid);
    $field = Fields::getFieldByHandle('contactForm');

    expect($field->getSearchKeywords($entry->contactForm, $entry))->toBe('Contact')
        ->and($field->getInputSchema()['enum'])->toBe([FORM_UID, null]);
});

it('lets the author choose among the forms by name', function () {
    saveForm();
    $entry = entryWithForm(null);

    $this->actingAs(admin())->get($entry->getCpEditUrl())->assertOk()->assertSee('No form')->assertSee(FORM_UID);
});
