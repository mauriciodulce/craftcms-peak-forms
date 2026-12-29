<?php

namespace MauricioDulce\PeakForms\Models;

use CraftCms\Cms\Shared\BaseModel;
use Illuminate\Support\Carbon;
use MauricioDulce\PeakForms\Enums\AccessAction;

/**
 * @property int $id
 * @property AccessAction $action
 * @property int $submissionId
 * @property string $formUid
 * @property string $formName
 * @property int|null $userId
 * @property string|null $userName
 * @property Carbon $dateCreated
 */
class AccessLogEntry extends BaseModel
{
    public const string TABLE = 'peakforms_accesslog';

    public const null UPDATED_AT = null;

    protected $table = self::TABLE;

    protected function casts(): array
    {
        return ['action' => AccessAction::class];
    }
}
