<?php

namespace MauricioDulce\PeakForms\Elements\Actions;

use CraftCms\Cms\Element\Actions\Restore;
use CraftCms\Cms\Element\Queries\Contracts\ElementQueryInterface;
use CraftCms\Cms\Support\Facades\Elements;
use Illuminate\Support\Facades\Gate;
use MauricioDulce\PeakForms\Elements\Submission;

/** Craft's own action asks for the permission to save, which nobody has. */
class RestoreSubmissions extends Restore
{
    public function getTriggerHtml(): ?string
    {
        return null;
    }

    public function performAction(ElementQueryInterface $query): bool
    {
        $restored = 0;

        foreach ($query->all() as $element) {
            if ($element instanceof Submission && Gate::check('delete', $element) && Elements::restoreElement($element)) {
                $restored++;
            }
        }

        $this->setMessage((string) ($restored > 0 ? $this->successMessage : $this->failMessage));

        return $restored > 0;
    }
}
