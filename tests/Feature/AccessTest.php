<?php

use CraftCms\Cms\Element\Exporters\Expanded;
use CraftCms\Cms\Element\Exporters\Raw;
use CraftCms\Cms\Support\Facades\Elements;
use CraftCms\Cms\Support\Url;
use MauricioDulce\PeakForms\Elements\Actions\RestoreSubmissions;
use MauricioDulce\PeakForms\Elements\Submission as SubmissionElement;
use MauricioDulce\PeakForms\Exporters\SubmissionCsv;
use MauricioDulce\PeakForms\Forms;
use MauricioDulce\PeakForms\RecordSubmission;

it('keeps guests out', function (string $method, Closure $url) {
    $response = $this->json($method, $url(), formPayload());

    expect($response->status())->toBeIn([401, 403, 404]);
    expect(app(Forms::class)->all())->toBeEmpty();
})->with([
    'list' => ['GET', fn () => route('craftcms-peak-forms.index')],
    'save in the control panel' => ['POST', fn () => saveUrl()],
    'save on the site' => ['POST', fn () => url('actions/craftcms-peak-forms/forms/save')],
    'submissions' => ['GET', fn () => Url::cpUrl(SubmissionElement::cpIndexUri())],
]);

it('asks for the plugin permission to see the forms and never lets a non-admin change them', function () {
    signInWith([]);
    $this->get(route('craftcms-peak-forms.index'))->assertForbidden();

    signInWith(['accessPlugin-craftcms-peak-forms']);
    $this->get(route('craftcms-peak-forms.index'))->assertOk();
    $this->post(saveUrl(), formPayload())->assertForbidden();
});

it('has separate permissions to view, export and delete submissions', function () {
    app(RecordSubmission::class)(saveForm(), ['fullName' => 'Zzyzx Placeholder']);
    $element = SubmissionElement::find()->one();
    $view = SubmissionElement::permission('view');

    signInWith([]);
    $this->get(Url::cpUrl(SubmissionElement::cpIndexUri()))->assertForbidden();

    $viewer = signInWith([$view, ALL_FORMS]);
    $this->get(Url::cpUrl(SubmissionElement::cpIndexUri()))->assertOk();
    expect($element->canView($viewer->asElement()))->toBeTrue()
        ->and($element->canDelete($viewer->asElement()))->toBeFalse()
        ->and($element->canSave($viewer->asElement()))->toBeFalse();
    export(SubmissionCsv::class)->assertStatus(400);

    signInWith([$view, ALL_FORMS, SubmissionElement::permission('export')]);
    $csv = export(SubmissionCsv::class)->assertOk();
    expect($csv->getContent())->toContain('Zzyzx Placeholder');

    $deleter = signInWith([$view, ALL_FORMS, SubmissionElement::permission('delete')]);
    expect($element->canDelete($deleter->asElement()))->toBeTrue();
});

it('does not offer the exporters of Craft', function (string $exporter) {
    app(RecordSubmission::class)(saveForm(), ['fullName' => 'Zzyzx Placeholder']);

    $this->actingAs(admin());
    export($exporter)->assertStatus(400);
})->with([Raw::class, Expanded::class]);

it('restores a deleted submission from the panel with the delete permission', function () {
    app(RecordSubmission::class)(saveForm(), ['fullName' => 'Zzyzx Placeholder']);
    $element = SubmissionElement::find()->one();
    Elements::deleteElement($element);
    $restore = fn () => $this->postJson(Url::cpUrl('actions/element-indexes/perform-action'), [
        'elementType' => SubmissionElement::class,
        'context' => 'index',
        'source' => '*',
        'criteria' => ['trashed' => true],
        'elementAction' => RestoreSubmissions::class,
        'elementIds' => [$element->id],
    ]);

    signInWith([SubmissionElement::permission('view'), ALL_FORMS]);
    $restore();
    expect(SubmissionElement::find()->count())->toBe(0);

    signInWith([SubmissionElement::permission('view'), ALL_FORMS, SubmissionElement::permission('delete')]);
    $restore()->assertOk();
    expect(SubmissionElement::find()->count())->toBe(1);
});

it('never lets anyone edit a submission', function () {
    app(RecordSubmission::class)(saveForm(), ['fullName' => 'Zzyzx Placeholder']);
    $element = SubmissionElement::find()->one();

    $this->actingAs(admin())
        ->postJson(Url::cpUrl('actions/elements/save'), ['elementType' => SubmissionElement::class, 'elementId' => $element->id, 'formName' => 'Changed'])
        ->assertForbidden();

    expect(SubmissionElement::find()->one()->formName)->toBe('Contact');
});

it('limits a person to the forms they were given', function () {
    $other = '44444444-4444-4444-8444-444444444444';
    submit(saveForm());
    submit(saveForm(['name' => 'Careers', 'handle' => 'careers'], $other), ['fullName' => 'Qwopzx Hidden']);
    $element = fn (string $uid) => SubmissionElement::find()->formUid($uid)->one();
    [$contact, $careers] = [$element(FORM_UID), $element($other)];

    $user = signInWith([
        SubmissionElement::permission('view'),
        SubmissionElement::permission('export'),
        SubmissionElement::permission('delete'),
        SubmissionElement::permission('form:'.FORM_UID),
    ]);

    expect($contact->canView($user->asElement()))->toBeTrue()
        ->and($careers->canView($user->asElement()))->toBeFalse()
        ->and($careers->canDelete($user->asElement()))->toBeFalse();

    $this->get($contact->getCpEditUrl())->assertOk()->assertSee('Zzyzx Placeholder');
    $this->get($careers->getCpEditUrl())->assertStatus(400)->assertDontSee('Qwopzx');

    expect(export(SubmissionCsv::class)->assertOk()->getContent())->toContain('Zzyzx')->not->toContain('Qwopzx')
        ->and(export(SubmissionCsv::class, ['criteria' => ['formUid' => $other]])->getContent())->not->toContain('Qwopzx')
        ->and(array_column(SubmissionElement::sources('index'), 'key'))->toBe(['*', 'form:'.FORM_UID]);

    signInWith([SubmissionElement::permission('view')]);
    $this->get($contact->getCpEditUrl())->assertStatus(400)->assertDontSee('Zzyzx');
});

it('leaves the submissions of a deleted form to those who see every form', function () {
    submit($form = saveForm());
    app(Forms::class)->delete($form);
    $element = SubmissionElement::find()->one();

    $limited = signInWith([SubmissionElement::permission('view'), SubmissionElement::permission('form:'.FORM_UID)]);
    expect($element->canView($limited->asElement()))->toBeFalse();

    $everything = signInWith([SubmissionElement::permission('view'), ALL_FORMS]);
    expect($element->canView($everything->asElement()))->toBeTrue();
});
