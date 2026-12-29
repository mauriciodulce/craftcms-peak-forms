<?php

namespace MauricioDulce\PeakForms\Data;

use CraftCms\Cms\Support\Str;
use MauricioDulce\PeakForms\Exceptions\InvalidForm;

final readonly class FormDefinition
{
    public const array DEFAULTS = [
        'button' => 'Send',
        'successMessage' => 'Thank you. We have received your message.',
        'turnstile' => false,
    ];

    /**
     * @param  array<string, FormField>  $fields
     * @param  list<list<string>>  $layout
     */
    private function __construct(
        public string $uid,
        public string $name,
        public string $handle,
        public array $fields,
        public array $layout,
        public string $button,
        public string $successMessage,
        public bool $turnstile,
    ) {}

    /** @param array<array-key, mixed> $config */
    public static function fromConfig(string $uid, array $config): self
    {
        $handle = is_string($config['handle'] ?? null) && $config['handle'] !== '' ? $config['handle'] : $uid;
        $errors = FormConfigValidator::errors($config);

        if (! Str::isUuid($uid)) {
            array_unshift($errors, new FormError("Its key is “{$uid}” and must be a UUID. Name the file {$handle}--".Str::uuid().'.yaml.'));
        }

        if ($errors !== []) {
            throw new InvalidForm($handle, $errors);
        }

        $fields = [];

        foreach ($config['fields'] ?? [] as $fieldUid => $field) {
            $fields[$fieldUid] = FormField::fromConfig($fieldUid, $field);
        }

        return new self(
            uid: $uid,
            name: $config['name'],
            handle: $config['handle'],
            fields: $fields,
            layout: array_map(array_values(...), array_values($config['layout'] ?? [])),
            button: filled($config['button'] ?? null) ? $config['button'] : self::DEFAULTS['button'],
            successMessage: filled($config['successMessage'] ?? null) ? $config['successMessage'] : self::DEFAULTS['successMessage'],
            turnstile: $config['turnstile'] ?? self::DEFAULTS['turnstile'],
        );
    }

    /** @return array{name: string, handle: string, fields: array<string, array<string, mixed>>, layout: list<list<string>>, button: string, successMessage: string, turnstile: bool} */
    public function toConfig(): array
    {
        return [
            'name' => $this->name,
            'handle' => $this->handle,
            'fields' => array_map(fn (FormField $field): array => $field->toConfig(), $this->fields),
            'layout' => $this->layout,
            'button' => $this->button,
            'successMessage' => $this->successMessage,
            'turnstile' => $this->turnstile,
        ];
    }

    /** @return list<FormField> */
    public function orderedFields(): array
    {
        return array_merge(...$this->rows());
    }

    /** @return list<list<FormField>> */
    public function rows(): array
    {
        return array_map(fn (array $row): array => array_map(fn (string $uid): FormField => $this->fields[$uid], $row), $this->layout);
    }
}
