<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Clock;
use App\Core\Database;
use App\Entities\BreakSession;

/**
 * All SQL for `break_sessions`. Prepared statements only.
 * Breaks are always listed in time order. Times come from Clock (never SQL NOW()).
 *
 * The table has only: id, attendance_id, started_at, ended_at.
 */
final class BreakRepository
{
    private const COLUMNS = 'id, attendance_id, started_at, ended_at';

    public function __construct(
        private readonly Database $database,
        private readonly Clock $clock,
    ) {
    }

    /**
     * Every break of one attendance day, earliest first.
     *
     * @return list<BreakSession>
     */
    public function findForAttendance(int $attendanceId): array
    {
        $rows = $this->database->fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM break_sessions WHERE attendance_id = ? ORDER BY started_at, id',
            [$attendanceId]
        );

        return array_map(fn (array $row): BreakSession => BreakSession::fromArray($row, $this->clock), $rows);
    }

    /**
     * The breaks of MANY attendance days in ONE query, grouped by attendance id.
     * Every requested id is a key in the result, with [] when it has no breaks.
     *
     * @param list<int> $attendanceIds
     * @return array<int, list<BreakSession>>
     */
    public function findForAttendances(array $attendanceIds): array
    {
        if ($attendanceIds === []) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($attendanceIds), '?'));

        $rows = $this->database->fetchAll(
            'SELECT ' . self::COLUMNS . " FROM break_sessions
              WHERE attendance_id IN ({$placeholders})
              ORDER BY attendance_id, started_at, id",
            $attendanceIds
        );

        $byAttendance = array_fill_keys($attendanceIds, []);

        foreach ($rows as $row) {
            $break = BreakSession::fromArray($row, $this->clock);
            $byAttendance[$break->getAttendanceId()][] = $break;
        }

        return $byAttendance;
    }

    /**
     * The running break of that day, if any ("On break" state).
     */
    public function findOpen(int $attendanceId): ?BreakSession
    {
        $row = $this->database->fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM break_sessions
              WHERE attendance_id = ? AND ended_at IS NULL
              ORDER BY started_at DESC, id DESC
              LIMIT 1',
            [$attendanceId]
        );

        return $row === null ? null : BreakSession::fromArray($row, $this->clock);
    }

    /**
     * "Break". Returns the new id.
     *
     * @param string $startedAt Y-m-d H:i:s
     */
    public function start(int $attendanceId, string $startedAt): int
    {
        $this->database->execute(
            'INSERT INTO break_sessions (attendance_id, started_at, ended_at) VALUES (?, ?, NULL)',
            [$attendanceId, $startedAt]
        );

        return $this->database->lastInsertId();
    }

    /**
     * "Resume". Only succeeds once (ended_at IS NULL): returns 1 when ended now, 0 if it already was.
     *
     * @param string $endedAt Y-m-d H:i:s
     */
    public function end(int $id, string $endedAt): int
    {
        return $this->database->execute(
            'UPDATE break_sessions SET ended_at = ? WHERE id = ? AND ended_at IS NULL',
            [$endedAt, $id]
        );
    }

    /**
     * Admin correction: the day gets EXACTLY these breaks. Several writes: call it inside
     * Database::transaction() (together with the record update).
     *
     * @param list<array{start: string, end: string|null}> $breaks Y-m-d H:i:s strings
     */
    public function replaceForAttendance(int $attendanceId, array $breaks): void
    {
        $this->database->execute('DELETE FROM break_sessions WHERE attendance_id = ?', [$attendanceId]);

        foreach ($breaks as $break) {
            $this->database->execute(
                'INSERT INTO break_sessions (attendance_id, started_at, ended_at) VALUES (?, ?, ?)',
                [$attendanceId, $break['start'], $break['end']]
            );
        }
    }
}