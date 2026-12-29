<?php

namespace MauricioDulce\PeakForms\Models;

use CraftCms\Cms\Element\Eloquent\ModelLinks;
use CraftCms\Cms\Shared\BaseModel;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use MauricioDulce\PeakForms\AccessLog;
use MauricioDulce\PeakForms\Enums\AccessAction;
use MauricioDulce\PeakForms\FormAccess;

/**
 * @property int $id
 * @property string $formUid
 * @property string $formName
 * @property list<array{uid: string, handle: string, label: string, type: string}> $snapshot
 * @property array<string, scalar|list<string>|null> $answers
 * @property string|null $ip
 * @property Carbon $dateCreated
 * @property Carbon $dateUpdated
 */
class Submission extends BaseModel
{
    public const string TABLE = 'peakforms_submissions';

    public const string UNREADABLE = 'Could not be decrypted';

    protected $table = self::TABLE;

    /** Craft keeps hidden attributes out of its search index, activity log, sandboxed templates and GraphQL. */
    protected $hidden = ['answers', 'ip', 'snapshot'];

    protected static function booted(): void
    {
        static::addGlobalScope('access', function (Builder $query): void {
            $limit = FormAccess::limit();
            $query->when($limit !== null, fn (Builder $query) => $query->whereIn(self::TABLE.'.formUid', $limit));
        });

        // Only the garbage collection gets here first. When a person deletes, the element has already logged it.
        static::deleted(function (self $submission): void {
            $id = app(ModelLinks::class)->elementId($submission);

            if ($id !== null) {
                $log = app(AccessLog::class);
                $log->withoutUser(fn () => $log->recordOnce(AccessAction::Purged, $id, $submission));
            }
        });
    }

    protected function casts(): array
    {
        return [
            'snapshot' => 'array',
            'answers' => 'encrypted:array',
            'ip' => 'encrypted',
        ];
    }

    /** @return list<array{uid: string, label: string, value: string}> */
    public function labelledAnswers(): array
    {
        $answers = $this->readable('answers');

        return array_map(fn (array $field): array => [
            'uid' => $field['uid'],
            'label' => $field['label'],
            'value' => is_array($answers) ? self::text($answers[$field['uid']] ?? null) : self::UNREADABLE,
        ], $this->snapshot);
    }

    public function answer(string $fieldUid): mixed
    {
        $answers = $this->readable('answers');

        return is_array($answers) ? $answers[$fieldUid] ?? null : null;
    }

    public function ipText(): string
    {
        return self::text($this->readable('ip'));
    }

    /** A value written with another `APP_KEY` must not stop the others from being read. */
    private function readable(string $attribute): mixed
    {
        try {
            return $this->getAttribute($attribute);
        } catch (DecryptException) {
            return self::UNREADABLE;
        }
    }

    private static function text(mixed $value): string
    {
        return match (true) {
            is_array($value) => implode(', ', $value),
            is_bool($value) => $value ? 'Yes' : 'No',
            default => (string) $value,
        };
    }
}
