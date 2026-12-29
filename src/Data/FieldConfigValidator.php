<?php

namespace MauricioDulce\PeakForms\Data;

use CraftCms\Cms\Support\Str;
use MauricioDulce\PeakForms\Enums\Autofill;
use MauricioDulce\PeakForms\Enums\FieldType;

final class FieldConfigValidator
{
    /**
     * @param  array<array-key, mixed>  $fields
     * @param  array<array-key, mixed>  $layout
     * @return list<FormError>
     */
    public static function errors(array $fields, array $layout): array
    {
        $errors = [];
        $handles = [];

        foreach ($fields as $uid => $field) {
            $subject = self::subject($uid, $fields, $layout);

            if (! Str::isUuid((string) $uid)) {
                $errors[] = new FormError("{$subject} needs a UUID as its key.");
            }

            if (! is_array($field)) {
                $errors[] = new FormError("{$subject} has no settings.");

                continue;
            }

            foreach (self::fieldMessages($field) as $attribute => $message) {
                $errors[] = new FormError("{$subject} {$message}", $attribute, (string) $uid);
            }

            $handle = is_string($field['handle'] ?? null) ? strtolower($field['handle']) : '';

            if ($handle !== '' && isset($handles[$handle])) {
                $errors[] = new FormError("The handle “{$field['handle']}” is used by more than one field.", 'handle', (string) $uid);
            }

            $handles[$handle] = true;
        }

        return $errors;
    }

    /**
     * A field without a label is named by its place in the form.
     *
     * @param  array<array-key, mixed>  $fields
     * @param  array<array-key, mixed>  $layout
     */
    public static function subject(int|string $uid, array $fields, array $layout): string
    {
        $name = is_array($fields[$uid] ?? null) ? ($fields[$uid]['name'] ?? null) : null;

        if (is_string($name) && filled($name)) {
            return "The field “{$name}” ({$uid})";
        }

        foreach (array_values($layout) as $row => $uids) {
            $column = is_array($uids) ? array_search($uid, array_values($uids), true) : false;

            if ($column !== false) {
                return 'The field in row '.($row + 1).', position '.($column + 1)." ({$uid})";
            }
        }

        return "The field without a label ({$uid})";
    }

    /**
     * @param  array<array-key, mixed>  $field
     * @return array<string, string>
     */
    private static function fieldMessages(array $field): array
    {
        $type = is_string($field['type'] ?? null) ? FieldType::tryFrom($field['type']) : null;
        $autocomplete = $field['autocomplete'] ?? null;

        return array_filter([
            'type' => $type === null ? 'needs one of these types: '.implode(', ', array_column(FieldType::cases(), 'value')).'.' : null,
            'name' => FormConfigValidator::isName($field['name'] ?? null) ? null : 'needs a label of up to 255 characters.',
            'handle' => FormConfigValidator::isHandle($field['handle'] ?? null)
                ? null
                : 'needs a handle that starts with a letter and has only letters, numbers and underscores.',
            'required' => is_bool($field['required'] ?? false) ? null : 'needs “required” to be true or false.',
            'instructions' => is_string($field['instructions'] ?? '') ? null : 'needs its instructions to be text.',
            'options' => $type?->hasOptions() ? self::optionsMessage($field['options'] ?? null) : null,
            'autocomplete' => blank($autocomplete) || (is_string($autocomplete) && Autofill::tryFrom($autocomplete) !== null)
                ? null
                : 'needs one of these “autocomplete” values: '.implode(', ', array_column(Autofill::cases(), 'value')).'.',
        ]);
    }

    private static function optionsMessage(mixed $options): ?string
    {
        if (! is_array($options) || $options === []) {
            return 'needs at least one option.';
        }

        $texts = array_filter($options, fn (mixed $option): bool => (is_string($option) || is_int($option) || is_float($option))
            && filled($option) && mb_strlen((string) $option) <= 255);

        if (count($texts) !== count($options)) {
            return 'needs every option to be text of up to 255 characters.';
        }

        $repeated = array_diff_key($texts, array_unique(array_map(strval(...), $texts)));

        return $repeated === [] ? null : 'has the option “'.reset($repeated).'” more than once.';
    }
}
