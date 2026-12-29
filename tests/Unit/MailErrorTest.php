<?php

use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use MauricioDulce\PeakForms\Support\MailError;

beforeEach(fn () => Container::getInstance()->instance('config', new Repository([
    'mail' => ['mailers' => ['smtp' => ['host' => 'smtp.example.com', 'username' => 'site-login', 'password' => 'p4ss w0rd'], 'ses' => ['transport' => 'ses']]],
    'services' => ['postmark' => ['token' => 'pm-token-1']],
])));

afterEach(fn () => Container::setInstance(null));

it('leaves out addresses and credentials', function (string $message, string $expected) {
    expect(MailError::clean(new RuntimeException($message), ['front.desk@example.com']))->toBe($expected);
})->with([
    ['Could not reach "smtp.example.com:587": Connection refused', 'Could not reach "smtp.example.com:587": Connection refused'],
    ['<front.desk@example.com>, <o\'neil+x@example.com>: no', '<[address]>, <o\'[address]>: no'],
    ['No such user front.desk', 'No such user [address]'],
    ['mailto front%40example.com', 'mailto [address]'],
    ['Login site-login / p4ss w0rd refused', 'Login [hidden] / [hidden] refused'],
    ['Token pm-token-1 is not valid', 'Token [hidden] is not valid'],
    ['smtp://other:s3cret@mail.example.com failed', 'smtp://mail.example.com failed'],
    ['Bad key="abc123", username "other"', 'Bad key="[hidden]", username "[hidden]"'],
    ['Bearer AbCdEf0123456789AbCdEf0123456789 refused', 'Bearer [hidden] refused'],
    ['stream_socket_enable_crypto(): SSL failed', 'stream_socket_enable_crypto(): SSL failed'],
    ["Two\r\n lines \0 and \xFF", 'Two lines and ?'],
    ['', 'RuntimeException'],
]);

it('keeps a long error short', function () {
    expect(MailError::clean(new RuntimeException(str_repeat('no ', 1000))))->toHaveLength(503);
});
