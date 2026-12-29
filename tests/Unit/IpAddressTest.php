<?php

use MauricioDulce\PeakForms\Enums\IpMode;
use MauricioDulce\PeakForms\Settings;
use MauricioDulce\PeakForms\Support\IpAddress;

it('keeps the full address', function (string $ip) {
    expect(IpAddress::prepare($ip, IpMode::Full))->toBe($ip);
})->with(['203.0.113.87', '2001:db8:abcd:12:34:56:78:9a']);

it('anonymizes an address', function (string $ip, string $expected) {
    expect(IpAddress::prepare($ip, IpMode::Anonymized))->toBe($expected);
})->with([
    'IPv4 without its last octet' => ['203.0.113.87', '203.0.113.0'],
    'IPv6 with its first 48 bits' => ['2001:db8:abcd:12:34:56:78:9a', '2001:db8:abcd::'],
    'IPv4 written as IPv6' => ['::ffff:203.0.113.87', '::ffff:203.0.113.0'],
]);

it('stores nothing without a valid address', function (?string $ip, IpMode $mode) {
    expect(IpAddress::prepare($ip, $mode))->toBeNull();
})->with([null, '', 'not-an-ip'])->with(IpMode::cases());

it('falls back to the most private mode', function () {
    $settings = new Settings;
    expect($settings->ipMode())->toBe(IpMode::Full);

    $settings->ipMode = 'typo';
    expect($settings->ipMode())->toBe(IpMode::Anonymized);
});
