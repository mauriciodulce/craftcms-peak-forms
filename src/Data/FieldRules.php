<?php

namespace MauricioDulce\PeakForms\Data;

use Closure;
use Illuminate\Validation\Rule;
use MauricioDulce\PeakForms\Enums\FieldType;

final class FieldRules
{
    /** @return array<string, list<mixed>> Keyed by input name. */
    public static function for(FormField $field): array
    {
        $key = "answers.{$field->handle}";
        $text = ['bail', $field->required ? 'required' : 'nullable', 'string', self::utf8(...)];

        return match ($field->type) {
            FieldType::Text => [$key => [...$text, 'max:255']],
            FieldType::Email => [$key => [...$text, 'max:254', 'email:filter_unicode']],
            FieldType::Tel => [$key => [...$text, 'max:40', 'regex:/^\D*(\d\D*){7,}$/']],
            FieldType::Textarea => [$key => [...$text, 'max:5000']],
            FieldType::Date => [$key => [...$text, 'date_format:Y-m-d']],
            FieldType::Select, FieldType::Radio => [$key => [...$text, Rule::in($field->options)]],
            FieldType::Checkboxes => [$key => ['bail', $field->required ? 'required' : 'nullable', 'array', self::choices($field->options)]],
            FieldType::Checkbox => [$key => $field->required ? ['accepted'] : ['nullable', 'boolean']],
        };
    }

    private static function utf8(string $attribute, #[\SensitiveParameter] string $value, Closure $fail): void
    {
        if (! mb_check_encoding($value, 'UTF-8')) {
            $fail(__('Check this answer and try again.'));
        }
    }

    /**
     * One rule for the whole list: with a wildcard, a list of thousands takes many seconds.
     *
     * @param  list<string>  $options
     */
    private static function choices(array $options): Closure
    {
        return function (string $attribute, #[\SensitiveParameter] array $value, Closure $fail) use ($options): void {
            $message = match (true) {
                count($value) > count($options), ! array_all($value, fn (mixed $option): bool => is_string($option)) => __('Check this answer and try again.'),
                array_diff($value, $options) !== [] => __('Choose one of the options.'),
                count(array_unique($value)) < count($value) => __('Choose each option only once.'),
                default => null,
            };

            if ($message !== null) {
                $fail($message);
            }
        };
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'required' => __(':attribute is required.'),
            'accepted' => __('Check “:attribute” to continue.'),
            'email' => __('Enter an email address like name@example.com.'),
            'regex' => __('Enter a phone number with at least 7 digits.'),
            'date_format' => __('Enter a valid date.'),
            'max' => __(':attribute must have :max characters or fewer.'),
            'in' => __('Choose one of the options.'),
            'string' => __('Check this answer and try again.'),
            'array' => __('Check this answer and try again.'),
            'boolean' => __('Check this answer and try again.'),
        ];
    }

    /**
     * What the visitor sent, in the shape the field stores.
     *
     * @return string|bool|list<string>|null
     */
    public static function answer(FormField $field, #[\SensitiveParameter] mixed $value): string|bool|array|null
    {
        return match ($field->type) {
            FieldType::Checkbox => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            FieldType::Checkboxes => array_values(array_filter(is_array($value) ? $value : [], is_string(...))) ?: null,
            default => is_string($value) && trim($value) !== '' ? $value : null,
        };
    }
}
