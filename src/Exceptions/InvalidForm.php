<?php

namespace MauricioDulce\PeakForms\Exceptions;

use CraftCms\Cms\Shared\Exceptions\OperationAbortedException;
use MauricioDulce\PeakForms\Data\FormError;

/** `craft:up` prints an aborted operation as a plain message and exits with an error. */
class InvalidForm extends OperationAbortedException
{
    /** @param list<FormError> $errors */
    public function __construct(string $form, public readonly array $errors)
    {
        parent::__construct("The form “{$form}” is not valid. ".implode(' ', array_column($errors, 'message')));
    }

    /** @return array<string, list<string>> */
    public function messages(): array
    {
        $messages = [];

        foreach ($this->errors as $error) {
            $messages[$error->key()][] = $error->forEditor();
        }

        return $messages;
    }
}
