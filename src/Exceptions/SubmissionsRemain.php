<?php

namespace MauricioDulce\PeakForms\Exceptions;

use CraftCms\Cms\Shared\Exceptions\OperationAbortedException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/** The control panel only shows the message of HTTP exceptions, and `craft:up` only that of aborted operations. */
class SubmissionsRemain extends OperationAbortedException implements HttpExceptionInterface
{
    public function __construct(int $count)
    {
        parent::__construct("Peak Forms still has {$count} ".($count === 1 ? 'submission' : 'submissions')
            .'. Export what you need, delete them permanently and try again.');
    }

    public function getStatusCode(): int
    {
        return 409;
    }

    /** @return array<string, string> */
    public function getHeaders(): array
    {
        return [];
    }
}
