<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Entities\Department;
use App\Enums\EmployeeStatus;
use App\Exceptions\DatabaseException;
use App\Exceptions\ValidationException;
use App\Repositories\DepartmentRepository;
use App\Repositories\EmployeeRepository;

/**
 * Business rules for managing employees (admin side).
 * Step 18: creating. Steps 19–20 add listing, viewing, editing, status change and soft delete.
 */
final class EmployeeService
{
    public const EMPLOYEE_ID_PREFIX = 'XIT-';

    public function __construct(
        private readonly EmployeeRepository $employees,
        private readonly DepartmentRepository $departments,
        private readonly Database $database,
    ) {
    }

    /**
     * @return list<Department>
     */
    public function allDepartments(): array
    {
        return $this->departments->findAll();
    }

    /**
     * Default for the "Employee ID" field: highest existing XIT number + 1 (soft-deleted included),
     * zero-padded to 3 digits: XIT-001, XIT-002, ... XIT-999, XIT-1000.
     */
    public function suggestEmployeeId(): string
    {
        $next = $this->employees->highestEmployeeNumber(self::EMPLOYEE_ID_PREFIX) + 1;

        return sprintf('%s%03d', self::EMPLOYEE_ID_PREFIX, $next);
    }

    /**
     * Creates the employee and their department links in ONE transaction.
     * Returns the new internal id.
     *
     * @param array{
     *     employeeId: string, name: string, designation: string, xitEmail: string,
     *     joiningDate: string, status: EmployeeStatus, shiftDurationMinutes: int,
     *     departmentIds: list<int>, temporaryPassword: string
     * } $data Output of EmployeeCreateValidator
     *
     * @throws ValidationException ID or email already used, or unknown departments
     */
    public function create(array $data): int
    {
        $errors = [];

        if ($this->employees->findByEmployeeId($data['employeeId']) !== null) {
            $errors['employee_id'] = 'This employee ID is already used (deleted employees included).';
        }

        if ($this->employees->existsByXitEmail($data['xitEmail'])) {
            $errors['xit_email'] = 'This email is already used by another employee.';
        }

        if (count($this->departments->existingIds($data['departmentIds'])) !== count($data['departmentIds'])) {
            $errors['departments'] = 'Choose departments from the list.';
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        try {
            return $this->database->transaction(function () use ($data): int {
                $id = $this->employees->insert(
                    employeeId:           $data['employeeId'],
                    name:                 $data['name'],
                    designation:          $data['designation'],
                    xitEmail:             $data['xitEmail'],
                    joiningDate:          $data['joiningDate'],
                    status:               $data['status'],
                    shiftDurationMinutes: $data['shiftDurationMinutes'],
                    passwordHash:         password_hash($data['temporaryPassword'], PASSWORD_DEFAULT),
                );

                $this->departments->replaceForEmployee($id, $data['departmentIds']);

                return $id;
            });
        } catch (DatabaseException $exception) {
            // Two admins saved the same ID/email at the same moment: the UNIQUE constraint caught it.
            if ($exception->isDuplicateKey()) {
                throw new ValidationException([
                    'employee_id' => 'This employee ID or email was just taken by another save. Please check and try again.',
                ]);
            }

            throw $exception;
        }
    }
}