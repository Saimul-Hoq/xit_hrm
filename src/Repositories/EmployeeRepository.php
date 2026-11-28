<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Clock;
use App\Core\Database;
use App\Entities\Employee;

/**
 * All SQL for the `employees` table. Prepared statements only.
 *
 * Read methods return soft-deleted employees too: callers decide (the admin may view deleted
 * employees; login and the landing page must not). Write methods arrive in Step 18 onwards.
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
}