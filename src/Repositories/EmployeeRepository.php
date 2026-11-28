<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Clock;
use App\Core\Database;
use App\Entities\Employee;
use App\Enums\EmployeeStatus;
use App\Filters\EmployeeFilter;
use InvalidArgumentException;

/**
 * All SQL for the `employees` table. Prepared statements only.
 *
 * Read methods return soft-deleted employees too: callers decide (the admin may view deleted
 * employees; login and the landing page must not). The list methods follow the filter's
 * "show deleted" flag.
 */
final class EmployeeRepository
{
    /** Every column EXCEPT password. */
    private const COLUMNS = 'id, employee_id, name, designation, xit_email, joining_date, status,
        shift_duration_minutes, phone, second_phone, personal_email, nid, photo_path, address,
        birth_date, profile_completed_at, deleted_at, created_at, updated_at';

    public function __construct(
        private readonly Database $database,
        private readonly Clock $clock,
    ) {
    }

    /**
     * By internal id (employees.id). Includes soft-deleted employees.
     */
    public function findById(int $id): ?Employee
    {
        $row = $this->database->fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM employees WHERE id = ?',
            [$id]
        );

        return $row === null ? null : Employee::fromArray($row, $this->clock);
    }

    /**
     * By the human-readable code (employees.employee_id, e.g. "XIT-001"). Includes soft-deleted.
     */
    public function findByEmployeeId(string $employeeId): ?Employee
    {
        $row = $this->database->fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM employees WHERE employee_id = ? LIMIT 1',
            [$employeeId]
        );

        return $row === null ? null : Employee::fromArray($row, $this->clock);
    }

    /**
     * How many employees match the filter (for pagination).
     */
    public function countMatching(EmployeeFilter $filter): int
    {
        [$where, $params] = $this->filterConditions($filter);

        $row = $this->database->fetchOne('SELECT COUNT(*) AS total FROM employees e' . $where, $params);

        return (int) ($row['total'] ?? 0);
    }

    /**
     * One page of matching employees, oldest first (creation order).
     *
     * @return list<Employee>
     */
    public function findMatching(EmployeeFilter $filter, int $limit, int $offset): array
    {
        [$where, $params] = $this->filterConditions($filter);

        $rows = $this->database->fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM employees e' . $where . ' ORDER BY e.id LIMIT ? OFFSET ?',
            [...$params, $limit, $offset]
        );

        return array_map(fn (array $row): Employee => Employee::fromArray($row, $this->clock), $rows);
    }

    /**
     * The highest number among IDs of the form <prefix><digits> (e.g. "XIT-007" → 7),
     * INCLUDING soft-deleted employees. 0 when there are none.
     *
     * @param string $prefix Upper-case letters followed by "-" (e.g. "XIT-"); safe to use in a REGEXP
     */
    public function highestEmployeeNumber(string $prefix): int
    {
        if (preg_match('/^[A-Z]+-$/', $prefix) !== 1) {
            throw new InvalidArgumentException("Invalid employee ID prefix '{$prefix}'.");
        }

        $row = $this->database->fetchOne(
            'SELECT MAX(CAST(SUBSTRING(employee_id, ?) AS UNSIGNED)) AS highest
               FROM employees
              WHERE employee_id REGEXP ?',
            [strlen($prefix) + 1, '^' . $prefix . '[0-9]+$']
        );

        return (int) ($row['highest'] ?? 0);
    }

    /**
     * Is this official email used by ANY employee (including soft-deleted)? Case-insensitive.
     */
    public function existsByXitEmail(string $xitEmail): bool
    {
        return $this->database->fetchOne('SELECT 1 FROM employees WHERE xit_email = ? LIMIT 1', [$xitEmail]) !== null;
    }

    /**
     * Inserts a new employee (Category A + password hash). Category B stays NULL until first login.
     * Returns the new internal id.
     */
    public function insert(
        string $employeeId,
        string $name,
        string $designation,
        string $xitEmail,
        string $joiningDate,
        EmployeeStatus $status,
        int $shiftDurationMinutes,
        string $passwordHash,
    ): int {
        $now = $this->clock->nowForDb();

        $this->database->execute(
            'INSERT INTO employees
                (employee_id, name, designation, xit_email, joining_date, status,
                 shift_duration_minutes, password, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$employeeId, $name, $designation, $xitEmail, $joiningDate, $status->value,
             $shiftDurationMinutes, $passwordHash, $now, $now]
        );

        return $this->database->lastInsertId();
    }

    /**
     * Turns the filter into " WHERE a AND b ..." plus the values for its placeholders.
     * Only fixed SQL pieces are concatenated; every user value is bound.
     *
     * @return array{0: string, 1: list<int|string>}
     */
    private function filterConditions(EmployeeFilter $filter): array
    {
        $conditions = [];
        $params     = [];

        if (!$filter->showDeleted()) {
            $conditions[] = 'e.deleted_at IS NULL';
        }

        if ($filter->status() !== null) {
            $conditions[] = 'e.status = ?';
            $params[]     = $filter->status()->value;
        }

        if ($filter->departmentId() !== null) {
            // EXISTS, not JOIN: an employee in two departments must still be ONE row.
            $conditions[] = 'EXISTS (SELECT 1 FROM employee_departments ed
                                      WHERE ed.employee_id = e.id AND ed.department_id = ?)';
            $params[]     = $filter->departmentId();
        }

        if ($filter->search() !== '') {
            // % and _ are LIKE wildcards: escape them so they are searched for literally.
            $like         = '%' . addcslashes($filter->search(), '\\%_') . '%';
            $conditions[] = '(e.name LIKE ? OR e.employee_id LIKE ? OR e.xit_email LIKE ?)';
            array_push($params, $like, $like, $like);
        }

        $where = $conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions);

        return [$where, $params];
    }
}