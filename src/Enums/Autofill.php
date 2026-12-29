<?php

namespace MauricioDulce\PeakForms\Enums;

/** What a field asks about the visitor, as an HTML `autocomplete` value. */
enum Autofill: string
{
    case Off = 'off';
    case Name = 'name';
    case GivenName = 'given-name';
    case FamilyName = 'family-name';
    case Email = 'email';
    case Tel = 'tel';
    case Birthday = 'bday';
    case StreetAddress = 'street-address';
    case City = 'address-level2';
    case State = 'address-level1';
    case PostalCode = 'postal-code';
    case Organization = 'organization';

    public function label(): string
    {
        return match ($this) {
            self::Off => 'Never fill it in',
            self::Name => 'Full name',
            self::GivenName => 'First name',
            self::FamilyName => 'Last name',
            self::Email => 'Email',
            self::Tel => 'Phone',
            self::Birthday => 'Date of birth',
            self::StreetAddress => 'Street address',
            self::City => 'City',
            self::State => 'State',
            self::PostalCode => 'ZIP code',
            self::Organization => 'Organization',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $autofill): array => ['value' => $autofill->value, 'label' => $autofill->label()], self::cases());
    }
}
