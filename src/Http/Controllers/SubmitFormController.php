<?php

namespace MauricioDulce\PeakForms\Http\Controllers;

use MauricioDulce\PeakForms\Http\FormReply;
use MauricioDulce\PeakForms\Http\Requests\SubmitFormRequest;
use MauricioDulce\PeakForms\RecordSubmission;
use Symfony\Component\HttpFoundation\Response;

class SubmitFormController
{
    public function __invoke(SubmitFormRequest $request, RecordSubmission $record): Response
    {
        $record($request->form(), $request->answers(), $request->ip());

        return FormReply::sent($request, $request->form());
    }
}
