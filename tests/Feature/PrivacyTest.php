<?php

use CraftCms\Cms\Support\Facades\Elements;
use MauricioDulce\PeakForms\Elements\Submission as SubmissionElement;
use MauricioDulce\PeakForms\Models\Submission;

it('does not print a hidden value through a reference tag', function (string $attribute) {
    submit(saveForm());
    $id = SubmissionElement::find()->one()->id;
    $tag = '{'.SubmissionElement::class.":{$id}:{$attribute}}";

    expect(Elements::parseRefs("Before {$tag} after"))->not->toContain('203.0.113')->not->toContain('Zzyzx');
})->with(['ip', 'answers', 'snapshot']);

it('still shows the name of the form in a reference tag', function () {
    submit(saveForm());
    $id = SubmissionElement::find()->one()->id;

    expect(Elements::parseRefs('{'.SubmissionElement::class.":{$id}:formName}"))->toBe('Contact');
});

it('exports the submissions it can read when another one cannot be decrypted', function () {
    loseKeyOf(submit($form = saveForm()));
    submit($form, ['fullName' => 'Readable Person']);

    expect(collect(csvRows())->skip(1)->map(fn (array $row): array => array_slice($row, 3))->all())
        ->toContain(['Could not be decrypted', 'Could not be decrypted'], ['Readable Person', 'zzyzx@example.com']);
});

it('opens a submission that cannot be decrypted and says so', function () {
    loseKeyOf(submit(saveForm()));

    $this->actingAs(admin())->get(SubmissionElement::find()->one()->getCpEditUrl())
        ->assertOk()
        ->assertSee(Submission::UNREADABLE);
});
