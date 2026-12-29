<?php

namespace MauricioDulce\PeakForms\Http;

use MauricioDulce\PeakForms\Data\FormField;
use MauricioDulce\PeakForms\Enums\FieldType;
use MauricioDulce\PeakForms\FormAccess;
use MauricioDulce\PeakForms\Forms;
use MauricioDulce\PeakForms\Models\Notification;

final class ReplyToOptions
{
    /** @return list<array{value: string, label: string}> */
    public static function for(Notification $notification): array
    {
        $fields = app(Forms::class)->find($notification->formUid)?->definition()->orderedFields() ?? [];
        $canRead = FormAccess::canRead($notification->formUid);
        $fields = array_values(array_filter(
            $fields,
            fn (FormField $field): bool => $field->type === FieldType::Email && ($canRead || $field->uid === $notification->replyTo),
        ));
        $options = [
            ['value' => Notification::NOBODY, 'label' => 'The usual address of this site'],
            ['value' => Notification::FIXED_ADDRESS, 'label' => 'A fixed address'],
            ...array_map(
                fn (FormField $field): array => ['value' => $field->uid, 'label' => "The visitor: the answer of “{$field->label}”"],
                $fields,
            ),
        ];

        return in_array($notification->replyTo, array_column($options, 'value'), true)
            ? $options
            : [...$options, ['value' => $notification->replyTo, 'label' => 'The visitor: a field that does not exist now']];
    }
}
