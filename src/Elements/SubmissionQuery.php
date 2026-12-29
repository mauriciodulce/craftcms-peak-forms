<?php

namespace MauricioDulce\PeakForms\Elements;

use CraftCms\Cms\Element\Eloquent\EloquentElementQuery;
use MauricioDulce\PeakForms\Models\Submission as SubmissionModel;

/** @extends EloquentElementQuery<Submission> */
class SubmissionQuery extends EloquentElementQuery
{
    public ?string $formUid = null;

    /**
     * @param  class-string<Submission>  $elementType
     * @param  array<string, mixed>  $config
     */
    public function __construct(string $elementType, array $config = [], bool $modelScopes = true)
    {
        parent::__construct($elementType, $config, $modelScopes);

        $this->beforeQuery(function (self $query): void {
            if ($query->formUid !== null) {
                $query->query->where(SubmissionModel::TABLE.'.formUid', $query->formUid);
            }
        });
    }

    public function formUid(?string $formUid): static
    {
        $this->formUid = $formUid;

        return $this;
    }
}
