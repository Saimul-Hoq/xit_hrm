<?php

declare(strict_types=1);

namespace App\Entities;

use App\Core\Clock;
use DateTimeImmutable;

/**
 * One row of `attendance_records`: one employee, one day.
 *
 *   joinedAt  "Start Work"   (always set: the row is created by Start Work or by the admin)
 *   leftAt    "End Work"     (null while the day is still running; End Work is final)
 *
 * No totals are stored here: WorkTimeCalculator derives them from these moments + the breaks.
 */
final class AttendanceRecord
{
    private function __construct(
        private readonly int $id,
        private readonly int $employeeId,
        private readonly DateTimeImmutable $attendanceDate,
        private readonly DateTimeImmutable $joinedAt,
        private readonly ?DateTimeImmutable $leftAt,
        private readonly DateTimeImmutable $createdAt,
        private readonly DateTimeImmutable $updatedAt,
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromArray(array $row, Clock $clock): self
    {
        return new self(
            id:             (int) $row['id'],
            employeeId:     (int) $row['employee_id'],
            attendanceDate: $clock->fromDbDate((string) $row['attendance_date']),
            joinedAt:       $clock->fromDbDateTime((string) $row['joined_at']),
            leftAt:         $row['left_at'] === null ? null : $clock->fromDbDateTime((string) $row['left_at']),
            createdAt:      $clock->fromDbDateTime((string) $row['created_at']),
            updatedAt:      $clock->fromDbDateTime((string) $row['updated_at']),
        );
    }

    /** End Work has been pressed (or set by the admin). */
    public function isFinished(): bool
    {
        return $this->leftAt !== null;
    }

    public function getId(): int
    {
        return $this->id;
    }

    /** Internal employees.id (NOT the "XIT-001" code). */
    public function getEmployeeId(): int
    {
        return $this->employeeId;
    }

    public function getAttendanceDate(): DateTimeImmutable
    {
        return $this->attendanceDate;
    }

    public function getJoinedAt(): DateTimeImmutable
    {
        return $this->joinedAt;
    }

    public function getLeftAt(): ?DateTimeImmutable
    {
        return $this->leftAt;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }
}