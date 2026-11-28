<?php

declare(strict_types=1);

namespace App\Filters;

use DateTimeImmutable;

/**
 * The admin daily attendance list's filters, parsed from the URL: ?date=2026-11-28&q=rahim
 * An invalid or FUTURE date falls back to today (attendance cannot exist in the future).
 */
final class AttendanceFilter
{
    public const SEARCH_MAX_LENGTH = 100;

    private function __construct(
        private readonly string $date,
        private readonly string $search,
    ) {
    }

    /**
     * @param array<string, string|null> $query Keys: date, q
     * @param string                     $today YYYY-MM-DD (from Clock)
     */
    public static function fromQuery(array $query, string $today): self
    {
        $date   = (string) ($query['date'] ?? '');
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        $valid  = $parsed !== false && $parsed->format('Y-m-d') === $date && $date <= $today;

        return new self(
            date:   $valid ? $date : $today,
            search: mb_substr(trim((string) ($query['q'] ?? '')), 0, self::SEARCH_MAX_LENGTH),
        );
    }

    /** YYYY-MM-DD, never in the future. */
    public function date(): string
    {
        return $this->date;
    }

    public function search(): string
    {
        return $this->search;
    }

    /**
     * Current filters as URL parameters (empty search left out).
     *
     * @return array<string, string>
     */
    public function toQuery(): array
    {
        return $this->search === '' ? ['date' => $this->date] : ['date' => $this->date, 'q' => $this->search];
    }
}