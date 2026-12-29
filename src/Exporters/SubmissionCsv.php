<?php

namespace MauricioDulce\PeakForms\Exporters;

use CraftCms\Cms\Element\Exporters\ElementExporter;
use CraftCms\Cms\Element\Queries\Contracts\ElementQueryInterface;
use Illuminate\Support\Collection;
use MauricioDulce\PeakForms\AccessLog;
use MauricioDulce\PeakForms\Elements\Submission as SubmissionElement;
use MauricioDulce\PeakForms\Enums\AccessAction;
use MauricioDulce\PeakForms\Models\Submission;
use RuntimeException;

class SubmissionCsv extends ElementExporter
{
    public static function displayName(): string
    {
        return 'CSV (one column per question)';
    }

    /** Craft's own writer saves a temporary file and turns the answer “0” into an empty cell. */
    public static function isFormattable(): bool
    {
        return false;
    }

    public function getFilename(): string
    {
        return 'submissions-'.now()->format('Y-m-d').'.csv';
    }

    public function export(ElementQueryInterface $query): string
    {
        $submissions = collect($query->all())
            ->whereInstanceOf(SubmissionElement::class)
            ->mapWithKeys(fn (SubmissionElement $element): array => [(int) $element->id => $element->getModel()]);
        app(AccessLog::class)->record(AccessAction::Exported, $submissions);
        $questions = $this->questions($submissions);
        $rows = [['ID', 'Form', 'Date sent', ...array_values($questions)]];

        foreach ($submissions as $id => $submission) {
            $answers = array_column($submission->labelledAnswers(), 'value', 'uid');

            $rows[] = [
                $id,
                $submission->formName,
                $submission->dateCreated->toIso8601String(),
                ...array_map(fn (string $uid) => $answers[$uid] ?? '', array_keys($questions)),
            ];
        }

        return $this->toCsv($rows);
    }

    /**
     * The newest label of each question, by field UID.
     *
     * @param  Collection<int, Submission>  $submissions
     * @return array<string, string>
     */
    private function questions(Collection $submissions): array
    {
        $questions = [];

        foreach ($submissions->sortBy('id') as $submission) {
            foreach ($submission->snapshot as $field) {
                $questions[$field['uid']] = $field['label'];
            }
        }

        return $questions;
    }

    /** @param list<list<int|string>> $rows */
    private function toCsv(array $rows): string
    {
        // Not `php://temp`, which spills to disk.
        $stream = fopen('php://memory', 'w+b') ?: throw new RuntimeException('The export could not be written.');

        foreach ($rows as $row) {
            fputcsv($stream, array_map($this->cell(...), $row), escape: '');
        }

        rewind($stream);

        return (string) stream_get_contents($stream);
    }

    /** Keeps spreadsheets from running an answer as a formula, also in those that split cells by semicolons. */
    private function cell(int|string $value): string
    {
        return (string) preg_replace('/(^|[;\t\r\n])(?=[=+\-@])/', "$1\t", (string) $value);
    }
}
