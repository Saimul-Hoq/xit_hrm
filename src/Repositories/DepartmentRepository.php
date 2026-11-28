<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Entities\Department;

/**
 * All SQL for `departments` and the `employee_departments` link table.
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

    /**
     * The departments of MANY employees in ONE query (avoids one query per list row).
     * Every requested id is a key in the result, with [] when it has no departments.
     *
     * @param list<int> $employeeIds Internal employees.id values
     * @return array<int, list<Department>>
     */
    public function findForEmployees(array $employeeIds): array
    {
        if ($employeeIds === []) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($employeeIds), '?'));

        $rows = $this->database->fetchAll(
            "SELECT ed.employee_id, d.id, d.name
               FROM employee_departments ed
               JOIN departments d ON d.id = ed.department_id
              WHERE ed.employee_id IN ({$placeholders})
              ORDER BY ed.employee_id, d.id",
            $employeeIds
        );

        $byEmployee = array_fill_keys($employeeIds, []);

        foreach ($rows as $row) {
            $byEmployee[(int) $row['employee_id']][] = Department::fromArray($row);
        }

        return $byEmployee;
    }

    /**
     * Which of these ids really exist? Placeholders are generated from the COUNT only;
     * the values are still bound, so this dynamic SQL stays injection-proof.
     *
     * @param list<int> $ids
     * @return list<int>
     */
    public function existingIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($ids), '?'));
        $rows         = $this->database->fetchAll("SELECT id FROM departments WHERE id IN ({$placeholders})", $ids);

        return array_map(static fn (array $row): int => (int) $row['id'], $rows);
    }

    /**
     * Makes the employee belong to exactly these departments.
     * Several writes: call it inside Database::transaction().
     *
     * @param int       $employeeId    Internal employees.id
     * @param list<int> $departmentIds
     */
    public function replaceForEmployee(int $employeeId, array $departmentIds): void
    {
        $this->database->execute('DELETE FROM employee_departments WHERE employee_id = ?', [$employeeId]);

        foreach (array_unique($departmentIds) as $departmentId) {
            $this->database->execute(
                'INSERT INTO employee_departments (employee_id, department_id) VALUES (?, ?)',
                [$employeeId, $departmentId]
            );
        }
    }
}