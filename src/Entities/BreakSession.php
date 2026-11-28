<?php

declare(strict_types=1);

namespace App\Entities;

use App\Core\Clock;
use DateTimeImmutable;

/**
 * One row of `break_sessions`: one break inside one attendance day.
 * A day may have many breaks; at most one is open (endedAt null) at a time.
 *
 * The table has no created_at/updated_at: started_at and ended_at ARE the break's timestamps.
 */
final class BreakSession
{
    private function __construct(
        private readonly int $id,
        private readonly int $attendanceId,
        private readonly DateTimeImmutable $startedAt,
        private readonly ?DateTimeImmutable $endedAt,
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromArray(array $row, Clock $clock): self
    {
        return new self(
            id:           (int) $row['id'],
            attendanceId: (int) $row['attendance_id'],
            startedAt:    $clock->fromDbDateTime((string) $row['started_at']),
            endedAt:      $row['ended_at'] === null ? null : $clock->fromDbDateTime((string) $row['ended_at']),
        );
    }

    /** "Resume" has not been pressed yet. */
    public function isOpen(): bool
    {
        return $this->endedAt === null;
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getAttendanceId(): int
    {
        return $this->attendanceId;
    }

    public function getStartedAt(): DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function getEndedAt(): ?DateTimeImmutable
    {
        return $this->endedAt;
    }
}