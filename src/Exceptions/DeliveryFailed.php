<?php

namespace MauricioDulce\PeakForms\Exceptions;

use Illuminate\Contracts\Debug\ShouldntReport;
use RuntimeException;

/** Its message is clean and it carries no other exception, because the queue keeps both. */
class DeliveryFailed extends RuntimeException implements ShouldntReport
{
    public function __construct(string $message, public readonly bool $mayHaveArrived = false)
    {
        parent::__construct($message);
    }
}
