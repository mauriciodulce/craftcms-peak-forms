<?php

namespace MauricioDulce\PeakForms\Data;

final readonly class FormError
{
    public function __construct(
        public string $message,
        public string $attribute = 'form',
        public ?string $field = null,
    ) {}

    /** The editor never shows a UID, so its messages leave them out. */
    public function forEditor(): string
    {
        return (string) preg_replace('/ \([0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}\)/i', '', $this->message);
    }

    public function key(): string
    {
        return $this->field === null ? $this->attribute : "fields.{$this->field}.{$this->attribute}";
    }
}
