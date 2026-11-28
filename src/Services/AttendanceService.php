<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Database;
use App\Entities\AttendanceRecord;
use App\Entities\BreakSession;
use App\Entities\Employee;
use App\Exceptions\BusinessRuleException;
use App\Exceptions\DatabaseException;
use App\Repositories\AttendanceRepository;
use App\Repositories\BreakRepository;
use DateTimeImmutable;

/**
 * The employee's own attendance: the dashboard state and the four actions.
 *
 * States are DERIVED from the current record (never stored):
 *   not_started  no current record
 *   working      record not finished, no open break
 *   on_break     record not finished, one open break
 *   finished     record has left_at   (End Work is final)
 *
 * "Current record" = the latest UNFINISHED record (any date), otherwise today's record.
 * Break / Resume / End run in a transaction behind a row lock, so double clicks and
 * two tabs cannot create two open breaks or end a day twice.
 */
final class AttendanceService
{
    public const STATE_NOT_STARTED = 'not_started';
    public const STATE_WORKING     = 'working';
    public const STATE_ON_BREAK    = 'on_break';
    public const STATE_FINISHED    = 'finished';

    public function __construct(
        private readonly AttendanceRepository $records,
        private readonly BreakRepository $breaks,
        private readonly WorkTimeCalculator $calculator,
        private readonly Database $database,
        private readonly Clock $clock,
    ) {
    }

    /**
     * Everything the dashboard shows, calculated at ONE moment ($now).
     *
     * @return array{
     *     state: string,
     *     record: AttendanceRecord|null,
     *     breaks: list<BreakSession>,
     *     summary: array{workedSeconds: int, breakSeconds: int, workedMinutes: int, breakMinutes: int, expectedFinish: DateTimeImmutable, shiftMet: bool}|null,
     *     now: DateTimeImmutable
     * }
     */
    public function dashboard(Employee $employee): array
    {
        $now    = $this->clock->now();
        $record = $this->currentRecord($employee, $now);

        if ($record === null) {
            return ['state' => self::STATE_NOT_STARTED, 'record' => null, 'breaks' => [], 'summary' => null, 'now' => $now];
        }

        $breaks = $this->breaks->findForAttendance($record->getId());

        return [
            'state'   => $this->stateOf($record, $breaks),
            'record'  => $record,
            'breaks'  => $breaks,
            'summary' => $this->calculator->summarize($record, $breaks, $employee->getShiftDurationMinutes(), $now),
            'now'     => $now,
        ];
    }

    /**
     * @return DateTimeImmutable The moment work started (for the confirmation message)
     * @throws BusinessRuleException Already working, or already worked today
     */
    public function startWork(Employee $employee): DateTimeImmutable
    {
        $now   = $this->clock->now();
        $today = $now->format(Clock::DB_DATE);

        if ($this->records->findLatestUnfinished($employee->getId()) !== null) {
            throw new BusinessRuleException('You have already started work.');
        }

        if ($this->records->findForEmployeeOnDate($employee->getId(), $today) !== null) {
            throw new BusinessRuleException('You have already worked today. Attendance is recorded once per day.');
        }

        try {
            $this->records->insert($employee->getId(), $today, $now->format(Clock::DB_DATETIME));
        } catch (DatabaseException $exception) {
            // Two "Start work" clicks at the same moment: UNIQUE(employee_id, attendance_date) caught the second.
            if ($exception->isDuplicateKey()) {
                throw new BusinessRuleException('You have already started work today.');
            }

            throw $exception;
        }

        return $now;
    }

    /**
     * @throws BusinessRuleException Not working, or already on a break
     */
    public function startBreak(Employee $employee): DateTimeImmutable
    {
        return $this->database->transaction(function () use ($employee): DateTimeImmutable {
            $record = $this->lockedOpenRecord($employee);

            if ($this->breaks->findOpen($record->getId()) !== null) {
                throw new BusinessRuleException('You are already on a break.');
            }

            $now = $this->clock->now();
            $this->breaks->start($record->getId(), $now->format(Clock::DB_DATETIME));

            return $now;
        });
    }

    /**
     * @throws BusinessRuleException Not on a break
     */
    public function resumeWork(Employee $employee): DateTimeImmutable
    {
        return $this->database->transaction(function () use ($employee): DateTimeImmutable {
            $record = $this->lockedOpenRecord($employee);
            $open   = $this->breaks->findOpen($record->getId())
                ?? throw new BusinessRuleException('You are not on a break.');

            $now = $this->clock->now();

            if ($this->breaks->end($open->getId(), $now->format(Clock::DB_DATETIME)) === 0) {
                throw new BusinessRuleException('This break has already ended.');
            }

            return $now;
        });
    }

    /**
     * End Work is final.
     *
     * @throws BusinessRuleException Not working, still on a break, or already ended
     */
    public function endWork(Employee $employee): DateTimeImmutable
    {
        return $this->database->transaction(function () use ($employee): DateTimeImmutable {
            $record = $this->lockedOpenRecord($employee);

            if ($this->breaks->findOpen($record->getId()) !== null) {
                throw new BusinessRuleException('Resume work before ending the day.');
            }

            $now = $this->clock->now();

            if ($this->records->finish($record->getId(), $now->format(Clock::DB_DATETIME)) === 0) {
                throw new BusinessRuleException('Work has already been ended.');
            }

            return $now;
        });
    }

    // ------------------------------------------------------------------ helpers

    /** The latest unfinished record (any date), otherwise today's record, otherwise null. */
    private function currentRecord(Employee $employee, DateTimeImmutable $now): ?AttendanceRecord
    {
        return $this->records->findLatestUnfinished($employee->getId())
            ?? $this->records->findForEmployeeOnDate($employee->getId(), $now->format(Clock::DB_DATE));
    }

    /**
     * The running day, LOCKED until the surrounding transaction ends. Must be called inside
     * Database::transaction().
     */
    private function lockedOpenRecord(Employee $employee): AttendanceRecord
    {
        $record = $this->records->findLatestUnfinished($employee->getId(), forUpdate: true);

        if ($record !== null) {
            return $record;
        }

        $today = $this->records->findForEmployeeOnDate($employee->getId(), $this->clock->todayForDb());

        throw new BusinessRuleException(
            $today !== null ? 'You have already ended work today.' : 'You have not started work yet.'
        );
    }

    /**
     * @param list<BreakSession> $breaks
     */
    private function stateOf(AttendanceRecord $record, array $breaks): string
    {
        if ($record->isFinished()) {
            return self::STATE_FINISHED;
        }

        foreach ($breaks as $break) {
            if ($break->isOpen()) {
                return self::STATE_ON_BREAK;
            }
        }

        return self::STATE_WORKING;
    }
}