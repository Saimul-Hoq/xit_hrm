<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Clock;
use App\Core\Database;
use App\Entities\AttendanceRecord;

/**
 * All SQL for `attendance_records`. Prepared statements only.
 * Times are passed in as "Y-m-d H:i:s" strings from Clock (never SQL NOW()).
 */
final class AttendanceRepository
{
    private const COLUMNS = 'id, employee_id, attendance_date, joined_at, left_at, created_at, updated_at';

    public function __construct(
        private readonly Database $database,
        private readonly Clock $clock,
    ) {
    }

    /**
     * $forUpdate = true locks the row until the surrounding transaction ends (admin edits).
     */
    public function findById(int $id, bool $forUpdate = false): ?AttendanceRecord
    {
        $row = $this->database->fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM attendance_records WHERE id = ?' . ($forUpdate ? ' FOR UPDATE' : ''),
            [$id]
        );

        return $row === null ? null : AttendanceRecord::fromArray($row, $this->clock);
    }

    /**
     * The record of one employee on one day (at most one: UNIQUE(employee_id, attendance_date)).
     *
     * @param int    $employeeId Internal employees.id
     * @param string $date       YYYY-MM-DD
     */
    public function findForEmployeeOnDate(int $employeeId, string $date): ?AttendanceRecord
    {
        $row = $this->database->fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM attendance_records WHERE employee_id = ? AND attendance_date = ?',
            [$employeeId, $date]
        );

        return $row === null ? null : AttendanceRecord::fromArray($row, $this->clock);
    }

    /**
     * Every record of one date, keyed by internal employee id (admin daily list).
     *
     * @param string $date YYYY-MM-DD
     * @return array<int, AttendanceRecord>
     */
    public function findForDate(string $date): array
    {
        $rows = $this->database->fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM attendance_records WHERE attendance_date = ?',
            [$date]
        );

        $byEmployee = [];

        foreach ($rows as $row) {
            $record = AttendanceRecord::fromArray($row, $this->clock);
            $byEmployee[$record->getEmployeeId()] = $record;
        }

        return $byEmployee;
    }

    /**
     * How many attendance days one employee has (for the history pagination).
     */
    public function countForEmployee(int $employeeId): int
    {
        $row = $this->database->fetchOne(
            'SELECT COUNT(*) AS total FROM attendance_records WHERE employee_id = ?',
            [$employeeId]
        );

        return (int) ($row['total'] ?? 0);
    }

    /**
     * One page of an employee's history, newest day first.
     *
     * @return list<AttendanceRecord>
     */
    public function findForEmployeePage(int $employeeId, int $limit, int $offset): array
    {
        $rows = $this->database->fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM attendance_records
              WHERE employee_id = ?
              ORDER BY attendance_date DESC, id DESC
              LIMIT ? OFFSET ?',
            [$employeeId, $limit, $offset]
        );

        return array_map(fn (array $row): AttendanceRecord => AttendanceRecord::fromArray($row, $this->clock), $rows);
    }

    /**
     * The employee's most recent day that was started but not ended (any date: a day may run past
     * midnight, and nothing is closed automatically).
     *
     * $forUpdate = true adds a row lock (SELECT … FOR UPDATE). Inside Database::transaction() it makes
     * a second simultaneous request for the same employee WAIT until the first one has committed.
     */
    public function findLatestUnfinished(int $employeeId, bool $forUpdate = false): ?AttendanceRecord
    {
        $row = $this->database->fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM attendance_records
              WHERE employee_id = ? AND left_at IS NULL
              ORDER BY attendance_date DESC, id DESC
              LIMIT 1' . ($forUpdate ? ' FOR UPDATE' : ''),
            [$employeeId]
        );

        return $row === null ? null : AttendanceRecord::fromArray($row, $this->clock);
    }

    /**
     * "Start Work" (leftAt null), or an admin-created day (leftAt set or null).
     * A second record for the same employee and day fails with a duplicate-key DatabaseException
     * (the UNIQUE constraint); the caller turns that into a friendly message. Returns the new id.
     *
     * @param string      $date     YYYY-MM-DD
     * @param string      $joinedAt Y-m-d H:i:s
     * @param string|null $leftAt   Y-m-d H:i:s
     */
    public function insert(int $employeeId, string $date, string $joinedAt, ?string $leftAt = null): int
    {
        $now = $this->clock->nowForDb();

        $this->database->execute(
            'INSERT INTO attendance_records (employee_id, attendance_date, joined_at, left_at, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?)',
            [$employeeId, $date, $joinedAt, $leftAt, $now, $now]
        );

        return $this->database->lastInsertId();
    }

    /**
     * Admin correction: sets both times (left null = the day is running again).
     *
     * @param string      $joinedAt Y-m-d H:i:s
     * @param string|null $leftAt   Y-m-d H:i:s
     */
    public function updateTimes(int $id, string $joinedAt, ?string $leftAt): int
    {
        return $this->database->execute(
            'UPDATE attendance_records SET joined_at = ?, left_at = ?, updated_at = ? WHERE id = ?',
            [$joinedAt, $leftAt, $this->clock->nowForDb(), $id]
        );
    }

    /**
     * "End Work". Only succeeds once (left_at IS NULL): returns 1 when finished now, 0 if it already was.
     *
     * @param string $leftAt Y-m-d H:i:s
     */
    public function finish(int $id, string $leftAt): int
    {
        return $this->database->execute(
            'UPDATE attendance_records SET left_at = ?, updated_at = ? WHERE id = ? AND left_at IS NULL',
            [$leftAt, $this->clock->nowForDb(), $id]
        );
    }
}