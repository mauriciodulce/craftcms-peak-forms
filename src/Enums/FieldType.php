<?php

namespace MauricioDulce\PeakForms\Enums;

enum FieldType: string
{
    case Text = 'text';
    case Email = 'email';
    case Tel = 'tel';
    case Textarea = 'textarea';
    case Date = 'date';
    case Select = 'select';
    case Radio = 'radio';
    case Checkboxes = 'checkboxes';
    case Checkbox = 'checkbox';

    public function label(): string
    {
        return match ($this) {
            self::Text => 'Text',
            self::Email => 'Email',
            self::Tel => 'Phone',
            self::Textarea => 'Long text',
            self::Date => 'Date',
            self::Select => 'Dropdown',
            self::Radio => 'Radio buttons',
            self::Checkboxes => 'Checkboxes',
            self::Checkbox => 'Single checkbox',
        };
    }

    public function hasOptions(): bool
    {
        return in_array($this, [self::Select, self::Radio, self::Checkboxes], true);
    }

    /** Whether a browser can fill the field in for the visitor. */
    public function autofills(): bool
    {
        return in_array($this, [self::Text, self::Email, self::Tel, self::Textarea, self::Date], true);
    }

    public function autofill(): ?Autofill
    {
        return match ($this) {
            self::Email => Autofill::Email,
            self::Tel => Autofill::Tel,
            default => null,
        };
    }

    /** @return list<array{value: string, label: string, hasOptions: bool, autofills: bool, autofill: string|null}> */
    public static function options(): array
    {
        return array_map(fn (self $type): array => [
            'value' => $type->value,
            'label' => $type->label(),
            'hasOptions' => $type->hasOptions(),
            'autofills' => $type->autofills(),
            'autofill' => $type->autofill()?->label(),
        ], self::cases());
    }
}
