<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Database;
use App\Core\Paginator;
use App\Entities\AttendanceRecord;
use App\Entities\BreakSession;
use App\Entities\Employee;
use App\Exceptions\BusinessRuleException;
use App\Exceptions\DatabaseException;
use App\Exceptions\ValidationException;
use App\Filters\AttendanceFilter;
use App\Repositories\AttendanceRepository;
use App\Repositories\BreakRepository;
use App\Repositories\EmployeeRepository;
use DateTimeImmutable;

/**
 * Attendance: the employee's dashboard and four actions, the admin's daily overview,
 * the per-employee history, and the admin's corrections (edit / create).
 *
 * States are DERIVED from a record (never stored):
 *   not_started  no record
 *   working      record not finished, no open break
 *   on_break     record not finished, one open break
 *   finished     record has left_at   (End Work is final for the employee; the admin may correct)
 *
 * Employee "current record" = the latest UNFINISHED record (any date), otherwise today's record.
 * Every write that touches an existing day runs in a transaction behind a row lock.
 */
final class AttendanceService
{
    public const STATE_NOT_STARTED = 'not_started';
    public const STATE_WORKING     = 'working';
    public const STATE_ON_BREAK    = 'on_break';
    public const STATE_FINISHED    = 'finished';

    /** Days per page in the attendance histories. */
    public const HISTORY_PER_PAGE = 15;

    public function __construct(
        private readonly AttendanceRepository $records,
        private readonly BreakRepository $breaks,
        private readonly EmployeeRepository $employees,
        private readonly WorkTimeCalculator $calculator,
        private readonly Database $database,
        private readonly Clock $clock,
    ) {
    }

    // ------------------------------------------------------------------ employee dashboard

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

    // ------------------------------------------------------------------ admin daily list

    /**
     * One day for the whole company, in 3 queries (employees, records, breaks), every row
     * calculated by the same WorkTimeCalculator as the employee dashboard.
     *
     * @return array{
     *     rows: list<array{employee: Employee, record: AttendanceRecord|null, state: string, summary: array<string, mixed>|null}>,
     *     counts: array{working: int, on_break: int, finished: int, not_started: int},
     *     isToday: bool,
     *     now: DateTimeImmutable
     * }
     */
    public function dailyOverview(AttendanceFilter $filter): array
    {
        $now       = $this->clock->now();
        $employees = $this->employees->findForAttendanceDay($filter->date(), $filter->search());
        $records   = $this->records->findForDate($filter->date());

        $recordIds = array_values(array_map(static fn (AttendanceRecord $r): int => $r->getId(), $records));
        $breaks    = $this->breaks->findForAttendances($recordIds);

        $rows   = [];
        $counts = [self::STATE_WORKING => 0, self::STATE_ON_BREAK => 0, self::STATE_FINISHED => 0, self::STATE_NOT_STARTED => 0];

        foreach ($employees as $employee) {
            $record = $records[$employee->getId()] ?? null;

            if ($record === null) {
                $rows[] = ['employee' => $employee, 'record' => null, 'state' => self::STATE_NOT_STARTED, 'summary' => null];
                $counts[self::STATE_NOT_STARTED]++;
                continue;
            }

            $recordBreaks = $breaks[$record->getId()] ?? [];
            $state        = $this->stateOf($record, $recordBreaks);

            $rows[] = [
                'employee' => $employee,
                'record'   => $record,
                'state'    => $state,
                'summary'  => $this->calculator->summarize($record, $recordBreaks, $employee->getShiftDurationMinutes(), $now),
            ];
            $counts[$state]++;
        }

        return [
            'rows'    => $rows,
            'counts'  => $counts,
            'isToday' => $filter->date() === $now->format(Clock::DB_DATE),
            'now'     => $now,
        ];
    }

    // ------------------------------------------------------------------ history (admin + employee)

    /**
     * One page of an employee's attendance days, newest first, in 3 queries (count, page, breaks).
     * The CALLER decides which employee: the admin by id, the employee always themselves.
     *
     * @return array{
     *     rows: list<array{record: AttendanceRecord, breakCount: int, state: string, summary: array<string, mixed>}>,
     *     paginator: Paginator,
     *     today: string
     * }
     */
    public function history(Employee $employee, int $page): array
    {
        $now       = $this->clock->now();
        $total     = $this->records->countForEmployee($employee->getId());
        $paginator = new Paginator($total, self::HISTORY_PER_PAGE, $page);

        $records = $total === 0
            ? []
            : $this->records->findForEmployeePage($employee->getId(), $paginator->limit(), $paginator->offset());

        $breaks = $this->breaks->findForAttendances(
            array_map(static fn (AttendanceRecord $r): int => $r->getId(), $records)
        );

        $rows = [];

        foreach ($records as $record) {
            $recordBreaks = $breaks[$record->getId()] ?? [];

            $rows[] = [
                'record'     => $record,
                'breakCount' => count($recordBreaks),
                'state'      => $this->stateOf($record, $recordBreaks),
                'summary'    => $this->calculator->summarize($record, $recordBreaks, $employee->getShiftDurationMinutes(), $now),
            ];
        }

        return [
            'rows'      => $rows,
            'paginator' => $paginator,
            'today'     => $now->format(Clock::DB_DATE),
        ];
    }

    // ------------------------------------------------------------------ admin corrections

    public function findRecord(int $id): ?AttendanceRecord
    {
        return $this->records->findById($id);
    }

    /**
     * @return list<BreakSession>
     */
    public function breaksOf(AttendanceRecord $record): array
    {
        return $this->breaks->findForAttendance($record->getId());
    }

    /**
     * Saves corrected times and the complete list of breaks, in ONE transaction behind a row lock.
     *
     * @param array{joinedAt: string, leftAt: string|null, breaks: list<array{start: string, end: string|null}>} $data
     *        Output of AttendanceEditValidator::validate()
     *
     * @throws BusinessRuleException The employee is deleted, or the record vanished
     * @throws ValidationException   Any rule from concept 2.1
     */
    public function updateRecord(AttendanceRecord $record, Employee $employee, array $data): void
    {
        $this->assertEditable($employee);

        $day = $this->buildDay($record->getAttendanceDate()->format(Clock::DB_DATE), $data);

        $this->database->transaction(function () use ($record, $day): void {
            $locked = $this->records->findById($record->getId(), forUpdate: true)
                ?? throw new BusinessRuleException('This attendance record no longer exists.');

            $this->records->updateTimes($locked->getId(), $day['joinedAt'], $day['leftAt']);
            $this->breaks->replaceForAttendance($locked->getId(), $day['breaks']);
        });
    }

    /**
     * Creates a day for an employee (e.g. a forgotten Start Work). Returns the new record id.
     *
     * @param array{date: string, joinedAt: string, leftAt: string|null, breaks: list<array{start: string, end: string|null}>} $data
     *        Output of AttendanceEditValidator::validateForCreate()
     *
     * @throws BusinessRuleException The employee is deleted
     * @throws ValidationException   Future date, before joining, duplicate day, or any rule from concept 2.1
     */
    public function createRecord(Employee $employee, array $data): int
    {
        $this->assertEditable($employee);

        $date        = $data['date'];
        $today       = $this->clock->todayForDb();
        $joiningDate = $employee->getJoiningDate()->format(Clock::DB_DATE);

        if ($date > $today) {
            throw new ValidationException(['date' => 'The date cannot be in the future.']);
        }

        if ($date < $joiningDate) {
            throw new ValidationException(['date' => "The date is before the employee's joining date ({$employee->getJoiningDate()->format('j M Y')})."]);
        }

        if ($this->records->findForEmployeeOnDate($employee->getId(), $date) !== null) {
            throw new ValidationException(['date' => 'This employee already has a record on that date. Edit it instead.']);
        }

        $day = $this->buildDay($date, $data);

        try {
            return $this->database->transaction(function () use ($employee, $date, $day): int {
                $id = $this->records->insert($employee->getId(), $date, $day['joinedAt'], $day['leftAt']);
                $this->breaks->replaceForAttendance($id, $day['breaks']);

                return $id;
            });
        } catch (DatabaseException $exception) {
            // The employee pressed Start Work for that day a moment ago: the UNIQUE constraint caught it.
            if ($exception->isDuplicateKey()) {
                throw new ValidationException(['date' => 'This employee already has a record on that date. Edit it instead.']);
            }

            throw $exception;
        }
    }

    /**
     * Turns HH:MM times on $date into full moments and applies every rule. A time earlier than the
     * start time is on the NEXT day (days may run past midnight).
     *
     * @param array{joinedAt: string, leftAt: string|null, breaks: list<array{start: string, end: string|null}>} $data
     * @return array{joinedAt: string, leftAt: string|null, breaks: list<array{start: string, end: string|null}>} Y-m-d H:i:s
     * @throws ValidationException
     */
    private function buildDay(string $date, array $data): array
    {
        $now    = $this->clock->now();
        $today  = $now->format(Clock::DB_DATE);
        $errors = [];

        $joined = $this->moment($date, $data['joinedAt'], $data['joinedAt']);
        $left   = $data['leftAt'] === null ? null : $this->moment($date, $data['leftAt'], $data['joinedAt']);

        if ($joined > $now) {
            $errors['joined_at'] = 'The start time cannot be in the future.';
        }

        if ($left === null && $date < $today) {
            $errors['left_at'] = 'A day before today needs an end time.';
        } elseif ($left !== null && $left <= $joined) {
            $errors['left_at'] = 'The end time must be after the start time.';
        } elseif ($left !== null && $left > $now) {
            $errors['left_at'] = 'The end time cannot be in the future.';
        }

        // Breaks, sorted by start, checked against the day and against each other.
        $dayEnd = $left ?? $now;
        $breaks = array_map(fn (array $b): array => [
            'start' => $this->moment($date, $b['start'], $data['joinedAt']),
            'end'   => $b['end'] === null ? null : $this->moment($date, $b['end'], $data['joinedAt']),
        ], $data['breaks']);

        usort($breaks, static fn (array $a, array $b): int => $a['start'] <=> $b['start']);

        $previousEnd = null;
        $lastIndex   = count($breaks) - 1;

        foreach ($breaks as $index => $break) {
            $label = 'The break at ' . $break['start']->format('H:i');

            $problem = match (true) {
                $break['start'] < $joined || $break['start'] >= $dayEnd
                    => "{$label} must lie between the start and the end of the day.",
                $break['end'] === null && $left !== null
                    => "{$label} needs an end time, because the day has ended.",
                $break['end'] === null && $index !== $lastIndex
                    => "{$label} has no end time: only the last break can still be running.",
                $break['end'] !== null && $break['end'] <= $break['start']
                    => "{$label} must end after it starts.",
                $break['end'] !== null && $break['end'] > $dayEnd
                    => "{$label} must end before the end of the day" . ($left === null ? ' (or now).' : '.'),
                $previousEnd !== null && $break['start'] < $previousEnd
                    => "{$label} overlaps the previous break.",
                default => null,
            };

            if ($problem !== null) {
                $errors['breaks'] = $problem;
                break;
            }

            $previousEnd = $break['end'] ?? $dayEnd;
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return [
            'joinedAt' => $joined->format(Clock::DB_DATETIME),
            'leftAt'   => $left?->format(Clock::DB_DATETIME),
            'breaks'   => array_map(static fn (array $b): array => [
                'start' => $b['start']->format(Clock::DB_DATETIME),
                'end'   => $b['end']?->format(Clock::DB_DATETIME),
            ], $breaks),
        ];
    }

    /** "13:30" on $date; earlier than the start time → the next day. Seconds are always :00. */
    private function moment(string $date, string $time, string $joinedTime): DateTimeImmutable
    {
        $moment = $this->clock->fromDbDateTime("{$date} {$time}:00");

        return $time < $joinedTime ? $moment->modify('+1 day') : $moment;
    }

    /** Deleted employees are read-only everywhere, attendance included. */
    private function assertEditable(Employee $employee): void
    {
        if ($employee->isDeleted()) {
            throw new BusinessRuleException('Attendance of a deleted employee cannot be changed.');
        }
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