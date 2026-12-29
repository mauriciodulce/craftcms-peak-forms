<?php

namespace MauricioDulce\PeakForms\Elements;

use CraftCms\Cms\FieldLayout\FieldLayoutElementContext;
use CraftCms\Cms\FieldLayout\LayoutElements\BaseUiElement;
use CraftCms\Cms\Ui\Contracts\Node;
use CraftCms\Cms\Ui\Nodes\TemplateContent;
use Illuminate\Support\Facades\Gate;
use MauricioDulce\PeakForms\AccessLog;
use MauricioDulce\PeakForms\Enums\AccessAction;

class SubmissionAnswers extends BaseUiElement
{
    protected function selectorLabel(): string
    {
        return 'Answers';
    }

    public function uiNode(FieldLayoutElementContext $context): ?Node
    {
        if (! $context->element instanceof Submission || $this->uid === null) {
            return null;
        }

        app(AccessLog::class)->recordOnce(AccessAction::Viewed, (int) $context->element->id, $context->element->getModel());

        $html = view('craftcms-peak-forms::cp.submission', [
            'submission' => $context->element->getModel(),
            'logUrl' => Gate::check(Submission::permission('log'))
                ? route('craftcms-peak-forms.log', ['submission' => $context->element->id])
                : null,
        ])->render();

        return TemplateContent::make($this->uid, $html)->trusted();
    }
}
