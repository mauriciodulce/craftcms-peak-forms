<?php

namespace MauricioDulce\PeakForms\Data;

use CraftCms\Cms\Validation\Rules\HandleRule;

final class FormConfigValidator
{
    public const int MAX_FIELDS_PER_ROW = 4;

    /**
     * @param  array<array-key, mixed>  $config
     * @return list<FormError>
     */
    public static function errors(array $config): array
    {
        $fields = $config['fields'] ?? [];
        $layout = $config['layout'] ?? [];
        $fieldList = is_array($fields) ? $fields : [];
        $rows = is_array($layout) ? $layout : [];

        return [
            ...self::formErrors($config),
            ...(is_array($fields) ? FieldConfigValidator::errors($fields, $rows) : [new FormError('“fields” must be a list of fields.')]),
            ...(is_array($layout) ? self::layoutErrors($layout, $fieldList) : [new FormError('“layout” must be a list of rows.')]),
        ];
    }

    public static function isName(mixed $name): bool
    {
        return is_string($name) && filled($name) && mb_strlen($name) <= 255;
    }

    public static function isHandle(mixed $handle): bool
    {
        return is_string($handle) && strlen($handle) <= 255 && preg_match('/^'.HandleRule::$handlePattern.'$/D', $handle) === 1;
    }

    /**
     * @param  array<array-key, mixed>  $config
     * @return list<FormError>
     */
    private static function formErrors(array $config): array
    {
        $errors = [];

        if (! self::isName($config['name'] ?? null)) {
            $errors[] = new FormError('The form needs a name of up to 255 characters.', 'name');
        }

        if (! self::isHandle($config['handle'] ?? null)) {
            $errors[] = new FormError('The form needs a handle that starts with a letter and has only letters, numbers and underscores.', 'handle');
        }

        foreach (['button' => 'button text', 'successMessage' => 'success message'] as $key => $label) {
            if (! is_string($config[$key] ?? '')) {
                $errors[] = new FormError("The {$label} (“{$key}”) must be text.", $key);
            }
        }

        if (! is_bool($config['turnstile'] ?? false)) {
            $errors[] = new FormError('“turnstile” must be true or false.', 'turnstile');
        }

        return $errors;
    }

    /**
     * @param  array<array-key, mixed>  $layout
     * @param  array<array-key, mixed>  $fields
     * @return list<FormError>
     */
    private static function layoutErrors(array $layout, array $fields): array
    {
        $errors = [];
        $placed = [];

        foreach (array_values($layout) as $index => $row) {
            $number = $index + 1;

            if (! is_array($row) || $row === [] || array_filter($row, is_string(...)) !== $row) {
                $errors[] = new FormError("Row {$number} must be a list of field UIDs.");

                continue;
            }

            if (count($row) > self::MAX_FIELDS_PER_ROW) {
                $errors[] = new FormError("Row {$number} has ".count($row).' fields; the maximum is '.self::MAX_FIELDS_PER_ROW.'.');
            }

            foreach ($row as $uid) {
                if (! array_key_exists($uid, $fields)) {
                    $errors[] = new FormError("Row {$number} names a field that does not exist: {$uid}.");
                } elseif (isset($placed[$uid])) {
                    $errors[] = new FormError(FieldConfigValidator::subject($uid, $fields, $layout)." is repeated in row {$number}.");
                }

                $placed[$uid] = true;
            }
        }

        foreach (array_keys(array_diff_key($fields, $placed)) as $uid) {
            $errors[] = new FormError(FieldConfigValidator::subject($uid, $fields, $layout).' is not in any row.');
        }

        return $errors;
    }
}
