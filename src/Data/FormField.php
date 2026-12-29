<?php

namespace MauricioDulce\PeakForms\Data;

use MauricioDulce\PeakForms\Enums\Autofill;
use MauricioDulce\PeakForms\Enums\FieldType;

final readonly class FormField
{
    /** @param list<string> $options */
    public function __construct(
        public string $uid,
        public FieldType $type,
        public string $handle,
        public string $label,
        public bool $required = false,
        public ?string $instructions = null,
        public array $options = [],
        public ?Autofill $autofill = null,
    ) {}

    /** @param array{type: string, handle: string, name: string, required?: bool, instructions?: string|null, options?: array<array-key, scalar>, autocomplete?: string|null} $config */
    public static function fromConfig(string $uid, array $config): self
    {
        $type = FieldType::from($config['type']);

        return new self(
            uid: $uid,
            type: $type,
            handle: $config['handle'],
            label: $config['name'],
            required: $config['required'] ?? false,
            instructions: filled($config['instructions'] ?? null) ? $config['instructions'] : null,
            options: $type->hasOptions() ? array_map(strval(...), array_values($config['options'] ?? [])) : [],
            autofill: $type->autofills() && filled($config['autocomplete'] ?? null) ? Autofill::from($config['autocomplete']) : null,
        );
    }

    /** @return array<string, mixed> */
    public function toConfig(): array
    {
        return [
            'type' => $this->type->value,
            'handle' => $this->handle,
            // Craft prints the `name` of a UID beside it in the YAML, which makes the layout readable.
            'name' => $this->label,
            'required' => $this->required,
            ...array_filter([
                'instructions' => $this->instructions,
                'options' => $this->options,
                'autocomplete' => $this->autofill?->value,
            ]),
        ];
    }

    public function autocomplete(): ?string
    {
        return ($this->autofill ?? $this->type->autofill())?->value;
    }
}
