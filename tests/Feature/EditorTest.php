<?php

use CraftCms\Cms\ProjectConfig\ProjectConfig;
use Illuminate\Support\Facades\File;
use MauricioDulce\PeakForms\Enums\FieldType;
use MauricioDulce\PeakForms\Forms;
use MauricioDulce\PeakForms\Plugin;

/** The HTML of the screen, which Craft sends as JSON. */
function editorHtml(?string $uid = null): string
{
    $page = test()->get($uid ? route('craftcms-peak-forms.edit', $uid) : route('craftcms-peak-forms.create'))->assertOk();

    return json_decode('"'.str($page->getContent())->match('/"content":"((?:[^"\\\\]|\\\\.)*)"/').'"');
}

it('lets an admin create, edit and delete a form', function () {
    $this->actingAs(admin());

    $this->post(saveUrl(), formPayload())->assertSessionHasNoErrors()->assertRedirect();
    $form = app(Forms::class)->all()->sole();
    expect($form->layout)->toBe([[NAME_UID], [EMAIL_UID]]);

    $this->post(saveUrl(), [...formPayload(), 'uid' => $form->uid, 'name' => 'Renamed'])->assertRedirect();
    expect(app(Forms::class)->all()->sole()->name)->toBe('Renamed');

    $this->get(route('craftcms-peak-forms.index'))->assertOk()->assertSee('Renamed');
    $this->get(route('craftcms-peak-forms.edit', $form->uid))->assertOk()->assertSee('peak-form-editor', false);
    $this->get(route('craftcms-peak-forms.create'))->assertOk();

    $this->deleteJson(route('craftcms-peak-forms.destroy', $form->uid))->assertOk();
    expect(app(Forms::class)->all())->toBeEmpty();
});

it('ties the errors of the name and the handle to their inputs', function () {
    $this->actingAs(admin());
    saveForm();

    $this->from(route('craftcms-peak-forms.create'))->post(saveUrl(), [...formPayload(), 'name' => ''])
        ->assertSessionHasErrors(['name' => 'The form needs a name of up to 255 characters.']);
    $this->post(saveUrl(), [...formPayload(), 'handle' => '1 contact'])
        ->assertSessionHasErrors(['handle' => 'The form needs a handle that starts with a letter and has only letters, numbers and underscores.']);
    $this->post(saveUrl(), formPayload())
        ->assertSessionHasErrors(['handle' => 'The handle “contact” is also used by the form “Contact”.']);

    expect(editorHtml())
        ->toMatch('/id="handle-field"[^>]*has-errors.*The handle “contact” is also used.*<\/craft-field>/s')
        ->toMatch('/<div id="peak-form-errors"[^>]*tabindex="-1".*<a href="#handle">/s')
        ->and(app(Forms::class)->all())->toHaveCount(1);
});

it('names a rejected field by its place and hands the error to the editor', function () {
    $this->actingAs(admin());
    $form = json_decode(formPayload()['form'], true);
    $form['fields'][EMAIL_UID]['name'] = '';

    $this->post(saveUrl(), [...formPayload(), 'form' => json_encode($form)])
        ->assertSessionHasErrors(['fields.'.EMAIL_UID.'.name' => 'The field in row 2, position 1 needs a label of up to 255 characters.']);

    $html = editorHtml();
    preg_match('/data-errors="([^"]*)"/', $html, $matches);

    expect(json_decode(html_entity_decode($matches[1]), true))
        ->toBe([EMAIL_UID => ['name' => 'The field in row 2, position 1 needs a label of up to 255 characters.']])
        ->and($html)->toContain('data-peak-field="'.EMAIL_UID.'" data-peak-attribute="name"')
        ->toContain('data-saved="[]"');
});

it('saves every setting of a form and its fields', function () {
    $this->actingAs(admin());
    $form = json_decode(formPayload()['form'], true);
    $form['fields'][NAME_UID] = [...$form['fields'][NAME_UID], 'instructions' => 'As on your card.', 'autocomplete' => 'name'];
    $form['fields'][EMAIL_UID] = ['type' => 'select', 'handle' => 'clinic', 'name' => 'Clinic', 'required' => false, 'options' => ['North', 'South']];

    $this->post(saveUrl(), [
        ...formPayload(),
        'form' => json_encode($form),
        'button' => 'Request',
        'successMessage' => 'We will call you.',
        'turnstile' => '1',
    ])->assertSessionHasNoErrors();

    $saved = app(Forms::class)->all()->sole()->definition();
    expect($saved->button)->toBe('Request')
        ->and($saved->successMessage)->toBe('We will call you.')
        ->and($saved->turnstile)->toBeTrue()
        ->and($saved->fields[NAME_UID]->instructions)->toBe('As on your card.')
        ->and($saved->fields[NAME_UID]->autocomplete())->toBe('name')
        ->and($saved->fields[EMAIL_UID]->type)->toBe(FieldType::Select)
        ->and($saved->fields[EMAIL_UID]->options)->toBe(['North', 'South']);

    expect(app(ProjectConfig::class)->get(Forms::CONFIG_PATH.'.'.$saved->uid)['button'])->toBe('Request');
});

it('loads the editor from the content of the screen, so it is there after going back', function () {
    $this->actingAs(admin());

    expect(editorHtml())->toContain('<script type="module" src="'.Plugin::getInstance()->asset('js/peak-form-editor.js').'"></script>');
});

it('gives its public files an address that changes with them', function () {
    $address = Plugin::getInstance()->asset('js/peak-form-editor.js');
    $path = public_path(parse_url($address, PHP_URL_PATH));

    expect($address)->toMatch('#/[0-9a-f]{8}/js/peak-form-editor\.js$#')
        ->and(File::exists($path))->toBeTrue()
        ->and(File::exists(dirname($path, 2).'/css/peak-form-editor.css'))->toBeTrue();
});

it('is read-only when admin changes are not allowed', function () {
    $this->actingAs(admin());
    $form = saveForm();
    lockAdminChanges();

    $this->get(route('craftcms-peak-forms.index'))->assertOk()->assertSee('Contact')->assertDontSee('New form');
    $this->get(route('craftcms-peak-forms.edit', $form->uid))->assertOk()->assertSee('readonly\u003E\n    \u003Cinput type=\"hidden\" name=\"form\"', false);

    $this->get(route('craftcms-peak-forms.create'))->assertForbidden();
    $this->post(saveUrl(), [...formPayload(), 'uid' => $form->uid])->assertForbidden();
    $this->delete(route('craftcms-peak-forms.destroy', $form->uid))->assertForbidden();
});

it('tells the editor what each type fills in by itself', function () {
    expect(array_column(FieldType::options(), 'autofill', 'value'))->toMatchArray(['text' => null, 'email' => 'Email', 'tel' => 'Phone']);
});
