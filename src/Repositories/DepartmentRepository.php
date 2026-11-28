<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Entities\Department;

/**
 * All SQL for `departments` and reading the `employee_departments` link table.
 * Departments are always listed in seed order (by id).
 */
final class DepartmentRepository
{
    public function __construct(private readonly Database $database)
    {
    }

    /**
     * All five departments (for dropdowns and checkbox groups).
     *
     * @return list<Department>
     */
    public function findAll(): array
    {
        $rows = $this->database->fetchAll('SELECT id, name FROM departments ORDER BY id');

        return array_map(static fn (array $row): Department => Department::fromArray($row), $rows);
    }

    /**
     * The departments one employee belongs to (many-to-many through employee_departments).
     *
     * @param int $employeeId Internal employees.id (NOT the "XIT-001" code)
     * @return list<Department>
     */
    public function findForEmployee(int $employeeId): array
    {
        $rows = $this->database->fetchAll(
            'SELECT d.id, d.name
               FROM departments d
               JOIN employee_departments ed ON ed.department_id = d.id
              WHERE ed.employee_id = ?
              ORDER BY d.id',
            [$employeeId]
        );

        return array_map(static fn (array $row): Department => Department::fromArray($row), $rows);
    }
}