<?php

namespace MauricioDulce\PeakForms\Models;

use CraftCms\Cms\Shared\BaseModel;
use Illuminate\Support\Carbon;
use MauricioDulce\PeakForms\Data\FormDefinition;

/**
 * @property int $id
 * @property string $uid
 * @property string $name
 * @property string $handle
 * @property array<string, array<string, mixed>> $fields
 * @property list<list<string>> $layout
 * @property array{button?: string, successMessage?: string, turnstile?: bool}|null $settings
 * @property Carbon $dateCreated
 * @property Carbon $dateUpdated
 */
class Form extends BaseModel
{
    public const string TABLE = 'peakforms_forms';

    protected $table = self::TABLE;

    protected function casts(): array
    {
        return [
            'fields' => 'array',
            'layout' => 'array',
            'settings' => 'array',
        ];
    }

    /** Stands for a form that an entry still uses and that may come back. */
    public static function missing(string $uid): self
    {
        return new self()->forceFill(['uid' => $uid]);
    }

    /** @return array<string, mixed> */
    public static function attributesFrom(FormDefinition $form): array
    {
        $config = $form->toConfig();
        $columns = array_flip(['name', 'handle', 'fields', 'layout']);

        return [...array_intersect_key($config, $columns), 'settings' => array_diff_key($config, $columns)];
    }

    public function definition(): FormDefinition
    {
        return FormDefinition::fromConfig($this->uid, [
            ...$this->only(['name', 'handle', 'fields', 'layout']),
            ...$this->settings ?? [],
        ]);
    }
}
