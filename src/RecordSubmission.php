<?php

namespace MauricioDulce\PeakForms;

use Illuminate\Support\Facades\DB;
use MauricioDulce\PeakForms\Data\FormField;
use MauricioDulce\PeakForms\Models\Form;
use MauricioDulce\PeakForms\Models\Submission;
use MauricioDulce\PeakForms\Support\IpAddress;

class RecordSubmission
{
    public function __construct(private readonly Notifications $notifications) {}

    /** @param array<string, scalar|list<string>|null> $answers Keyed by field handle. */
    public function __invoke(Form $form, #[\SensitiveParameter] array $answers, #[\SensitiveParameter] ?string $ip = null): Submission
    {
        $fields = $form->definition()->orderedFields();
        $settings = Plugin::getInstance()->getSettings();

        // The row and its Craft element are two writes.
        $submission = DB::transaction(fn (): Submission => Submission::query()->create([
            'formUid' => $form->uid,
            'formName' => $form->name,
            'snapshot' => array_map(fn (FormField $field): array => [
                'uid' => $field->uid,
                'handle' => $field->handle,
                'label' => $field->label,
                'type' => $field->type->value,
            ], $fields),
            'answers' => array_combine(
                array_column($fields, 'uid'),
                array_map(fn (FormField $field) => $answers[$field->handle] ?? null, $fields),
            ),
            'ip' => IpAddress::prepare($ip, $settings->ipMode()),
        ]));

        // It is saved. Nothing about the emails may tell the visitor otherwise.
        rescue(fn () => $this->notifications->queue($submission));

        return $submission;
    }
}
