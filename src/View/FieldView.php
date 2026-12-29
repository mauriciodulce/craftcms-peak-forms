<?php

namespace MauricioDulce\PeakForms\View;

use Illuminate\View\ComponentAttributeBag;
use MauricioDulce\PeakForms\Data\FormField;
use MauricioDulce\PeakForms\Enums\FieldType;

final readonly class FieldView
{
    public string $handle;

    public string $label;

    public bool $required;

    public ?string $instructions;

    /** @param string|bool|list<string>|null $value */
    public function __construct(
        private FormField $field,
        public string $id,
        public string|bool|array|null $value = null,
        public ?string $error = null,
    ) {
        $this->handle = $field->handle;
        $this->label = $field->label;
        $this->required = $field->required;
        $this->instructions = $field->instructions;
    }

    public function view(): string
    {
        return "craftcms-peak-forms::form.fields.{$this->field->type->value}";
    }

    public function instructionsId(): string
    {
        return "{$this->id}-instructions";
    }

    public function errorId(): string
    {
        return "{$this->id}-error";
    }

    /** For a field with a single control. */
    public function attributes(): ComponentAttributeBag
    {
        return self::bag([
            'id' => $this->id,
            'autocomplete' => $this->field->autocomplete(),
            ...$this->state(),
            ...$this->description(),
        ]);
    }

    /** For the element around the options: `role="group"` cannot be required or invalid, so its options are. */
    public function groupAttributes(): ComponentAttributeBag
    {
        $radios = $this->field->type === FieldType::Radio;

        return self::bag([
            'role' => $radios ? 'radiogroup' : 'group',
            'aria-required' => $radios && $this->required ? 'true' : null,
            'aria-invalid' => $radios && $this->error !== null ? 'true' : null,
            'data-peak-invalid' => $radios,
            ...$this->description(),
        ]);
    }

    /** @return list<object{id: string, value: string, attributes: ComponentAttributeBag}> */
    public function options(): array
    {
        $radios = $this->field->type === FieldType::Radio;

        return array_map(fn (string $option, int $index): object => (object) [
            // The error summary links to the first option.
            'id' => $id = $index === 0 ? $this->id : "{$this->id}-".($index + 1),
            'value' => $option,
            'attributes' => self::bag([
                'id' => $id,
                'name' => $this->name(),
                'checked' => in_array($option, (array) $this->value, true),
                'required' => $radios && $this->required,
                'aria-invalid' => ! $radios && $this->error !== null ? 'true' : null,
                'data-peak-invalid' => ! $radios,
            ]),
        ], $this->field->options, array_keys($this->field->options));
    }

    /** @return array<string, string|bool|null> */
    private function state(): array
    {
        return [
            'name' => $this->name(),
            'required' => $this->required,
            'aria-invalid' => $this->error !== null ? 'true' : null,
            'data-peak-invalid' => true,
        ];
    }

    /** @return array<string, string|bool|null> */
    private function description(): array
    {
        return [
            'aria-describedby' => implode(' ', array_filter([
                $this->instructions !== null ? $this->instructionsId() : null,
                $this->error !== null ? $this->errorId() : null,
            ])) ?: null,
            'data-peak-described' => true,
        ];
    }

    private function name(): string
    {
        return "answers[{$this->handle}]".($this->field->type === FieldType::Checkboxes ? '[]' : '');
    }

    /** @param array<string, string|bool|null> $attributes */
    private static function bag(array $attributes): ComponentAttributeBag
    {
        // The bag prints its values as they are.
        return new ComponentAttributeBag(array_map(fn (string|bool|null $value) => is_string($value) ? e($value) : $value, $attributes));
    }
}
