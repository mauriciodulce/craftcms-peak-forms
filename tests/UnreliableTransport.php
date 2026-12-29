<?php

namespace MauricioDulce\PeakForms\Tests;

use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Throwable;

/** Fails as many times as there are errors, then takes the email. */
class UnreliableTransport extends AbstractTransport
{
    /** @var list<SentMessage> */
    public array $taken = [];

    /** @param list<Throwable> $errors */
    public function __construct(public array $errors, private readonly string $name)
    {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        throw_if($this->errors !== [], array_shift($this->errors) ?? '');
        $this->taken[] = $message;
    }

    public function __toString(): string
    {
        return $this->name;
    }
}
