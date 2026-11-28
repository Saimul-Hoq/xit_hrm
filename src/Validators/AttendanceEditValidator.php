<?php

declare(strict_types=1);

namespace App\Validators;

/**
 * Admin attendance form (edit and create). FORMAT only: times as HH:MM, break rows complete.
 * The real rules (future, overlaps, inside the day, joining date, duplicates) need the clock and
 * the database, so AttendanceService checks them.
 *
 *   validate()            edit:   joined_at, left_at, break_start[], break_end[]
 *   validateForCreate()   create: the same + date
 *
 * Break rows: both fields empty = no break (skipped). The lists are parallel: row n of
 * break_start[] belongs to row n of break_end[].
 */
final class AttendanceEditValidator extends Validator
{
    /** 24-hour "HH:MM", what <input type="time"> sends. */
    public const TIME_PATTERN = '/^(?:[01]\d|2[0-3]):[0-5]\d$/';

    public const MAX_BREAKS = 20;

    private bool $withDate = false;

    /**
     * @param array<string, string|list<string>> $input
     * @return array{date: string, joinedAt: string, leftAt: string|null, breaks: list<array{start: string, end: string|null}>}
     */
    public function validateForCreate(array $input): array
    {
        $this->withDate = true;

        try {
            return $this->validate($input);
        } finally {
            $this->withDate = false;
        }
    }

    /**
     * @param array<string, string|list<string>> $input
     * @return array<string, mixed>
     */
    protected function rules(array $input): array
    {
        $clean = [];

        if ($this->withDate) {
            $date = $this->text($input, 'date');

            $this->required('date', $date, 'Date');
            $this->date('date', $date, 'Date');

            $clean['date'] = $date;
        }

        $joined = $this->time($input, 'joined_at');
        $left   = $this->time($input, 'left_at');

        if ($this->required('joined_at', $joined, 'Start time')) {
            $this->timeFormat('joined_at', $joined, 'Start time');
        }

        $this->timeFormat('left_at', $left, 'End time'); // optional: '' passes

        $starts = $this->list($input, 'break_start');
        $ends   = $this->list($input, 'break_end');
        $breaks = [];

        for ($i = 0, $rows = max(count($starts), count($ends)); $i < $rows; $i++) {
            $start = $this->normalizeTime($starts[$i] ?? '');
            $end   = $this->normalizeTime($ends[$i] ?? '');
            $row   = $i + 1;

            if ($start === '' && $end === '') {
                continue; // empty row: no break
            }

            if ($start === '') {
                $this->addError('breaks', "Break row {$row}: enter a start time (or clear the row).");
                continue;
            }

            if (preg_match(self::TIME_PATTERN, $start) !== 1 || ($end !== '' && preg_match(self::TIME_PATTERN, $end) !== 1)) {
                $this->addError('breaks', "Break row {$row}: use the format HH:MM.");
                continue;
            }

            $breaks[] = ['start' => $start, 'end' => $end === '' ? null : $end];
        }

        if (count($breaks) > self::MAX_BREAKS) {
            $this->addError('breaks', 'At most ' . self::MAX_BREAKS . ' breaks per day.');
        }

        return $clean + [
            'joinedAt' => $joined,
            'leftAt'   => $left === '' ? null : $left,
            'breaks'   => $breaks,
        ];
    }

    // ------------------------------------------------------------------ helpers

    /**
     * @param array<string, string|list<string>> $input
     */
    private function time(array $input, string $field): string
    {
        return $this->normalizeTime($this->text($input, $field));
    }

    /** Some browsers send "09:00:00" when seconds are shown: keep HH:MM. */
    private function normalizeTime(string $value): string
    {
        $value = trim($value);

        return preg_match('/^\d{2}:\d{2}:\d{2}$/', $value) === 1 ? substr($value, 0, 5) : $value;
    }

    private function timeFormat(string $field, string $value, string $label): void
    {
        if ($this->hasError($field) || $value === '') {
            return;
        }

        if (preg_match(self::TIME_PATTERN, $value) !== 1) {
            $this->addError($field, "{$label} must be a time like 09:30.");
        }
    }

    /**
     * A list field (break_start[]) as strings; anything else → [].
     *
     * @param array<string, string|list<string>> $input
     * @return list<string>
     */
    private function list(array $input, string $field): array
    {
        $value = $input[$field] ?? [];

        return is_array($value) ? array_values(array_filter($value, 'is_string')) : [];
    }
}