<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Paginator;
use App\Entities\Department;
use App\Entities\Employee;
use App\Enums\EmployeeStatus;
use App\Exceptions\BusinessRuleException;
use App\Exceptions\DatabaseException;
use App\Exceptions\ValidationException;
use App\Filters\EmployeeFilter;
use App\Repositories\DepartmentRepository;
use App\Repositories\EmployeeRepository;

/**
 * Business rules for managing employees (admin side): create, list, view, edit,
 * status change, soft delete.
 *
 * Rules enforced HERE (not just by hidden buttons):
 *   - ID and email are unique (deleted employees included), with a database backstop
 *   - deleted employees are read-only
 *   - an active employee cannot be deleted
 */
final class EmployeeService
{
    public const EMPLOYEE_ID_PREFIX = 'XIT-';

    /** Rows per page on the admin employee list. */
    public const PER_PAGE = 15;

    public function __construct(
        private readonly EmployeeRepository $employees,
        private readonly DepartmentRepository $departments,
        private readonly Database $database,
    ) {
    }

    // ------------------------------------------------------------------ reading

    /**
     * @return list<Department>
     */
    public function allDepartments(): array
    {
        return $this->departments->findAll();
    }

    /** By internal id; includes deleted employees. */
    public function find(int $id): ?Employee
    {
        return $this->employees->findById($id);
    }

    /**
     * @return list<Department>
     */
    public function departmentsOf(int $employeeId): array
    {
        return $this->departments->findForEmployee($employeeId);
    }

    /**
     * One page of the admin list: 3 queries in total (count, page, departments of that page).
     *
     * @return array{
     *     employees: list<Employee>,
     *     departments: array<int, list<Department>>,
     *     paginator: Paginator
     * } departments is keyed by the internal employee id
     */
    public function listEmployees(EmployeeFilter $filter): array
    {
        $total     = $this->employees->countMatching($filter);
        $paginator = new Paginator($total, self::PER_PAGE, $filter->page());

        $employees = $total === 0
            ? []
            : $this->employees->findMatching($filter, $paginator->limit(), $paginator->offset());

        $ids = array_map(static fn (Employee $employee): int => $employee->getId(), $employees);

        return [
            'employees'   => $employees,
            'departments' => $this->departments->findForEmployees($ids),
            'paginator'   => $paginator,
        ];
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

    // ------------------------------------------------------------------ writing

    /**
     * Creates the employee and their department links in ONE transaction.
     * Returns the new internal id.
     *
     * @param array{
     *     employeeId: string, name: string, designation: string, xitEmail: string,
     *     joiningDate: string, status: EmployeeStatus, shiftDurationMinutes: int,
     *     departmentIds: list<int>, temporaryPassword: string
     * } $data Output of EmployeeCreateValidator::validate()
     *
     * @throws ValidationException ID or email already used, or unknown departments
     */
    public function create(array $data): int
    {
        $this->assertUniqueAndValid($data, null);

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
            throw $this->duplicateKeyAsValidation($exception);
        }
    }

    /**
     * Saves the edited Category A fields and departments in ONE transaction.
     *
     * @param array{
     *     employeeId: string, name: string, designation: string, xitEmail: string,
     *     joiningDate: string, shiftDurationMinutes: int, departmentIds: list<int>
     * } $data Output of EmployeeCreateValidator::validateForUpdate()
     *
     * @throws BusinessRuleException The employee is deleted
     * @throws ValidationException   ID or email used by ANOTHER employee, or unknown departments
     */
    public function update(Employee $employee, array $data): void
    {
        $this->assertNotDeleted($employee, 'Deleted employees cannot be edited.');
        $this->assertUniqueAndValid($data, $employee->getId());

        try {
            $this->database->transaction(function () use ($employee, $data): void {
                $changed = $this->employees->update(
                    id:                   $employee->getId(),
                    employeeId:           $data['employeeId'],
                    name:                 $data['name'],
                    designation:          $data['designation'],
                    xitEmail:             $data['xitEmail'],
                    joiningDate:          $data['joiningDate'],
                    shiftDurationMinutes: $data['shiftDurationMinutes'],
                );

                if ($changed === 0) {
                    throw new BusinessRuleException('This employee was deleted in the meantime. Nothing was changed.');
                }

                $this->departments->replaceForEmployee($employee->getId(), $data['departmentIds']);
            });
        } catch (DatabaseException $exception) {
            throw $this->duplicateKeyAsValidation($exception);
        }
    }

    /**
     * @throws BusinessRuleException The employee is deleted
     */
    public function changeStatus(Employee $employee, EmployeeStatus $status): void
    {
        $this->assertNotDeleted($employee, 'The status of a deleted employee cannot be changed.');

        if ($this->employees->updateStatus($employee->getId(), $status) === 0) {
            throw new BusinessRuleException('This employee was deleted in the meantime. Nothing was changed.');
        }
    }

    /**
     * Soft delete: the row and its history stay; the employee disappears from lists and cannot log in.
     *
     * @throws BusinessRuleException Already deleted, or still active
     */
    public function delete(Employee $employee): void
    {
        $this->assertNotDeleted($employee, 'This employee is already deleted.');

        $activeMessage = 'An active employee cannot be deleted. Deactivate them first.';

        if ($employee->isActive()) {
            throw new BusinessRuleException($activeMessage);
        }

        // The SQL repeats the rule: if someone re-activated them a moment ago, nothing is deleted.
        if ($this->employees->softDelete($employee->getId()) === 0) {
            throw new BusinessRuleException($activeMessage);
        }
    }

    // ------------------------------------------------------------------ helpers

    private function assertNotDeleted(Employee $employee, string $message): void
    {
        if ($employee->isDeleted()) {
            throw new BusinessRuleException($message);
        }
    }

    /**
     * ID and email free (except for $exceptId itself), and every department exists.
     * All problems are reported at once.
     *
     * @param array{employeeId: string, xitEmail: string, departmentIds: list<int>} $data
     * @throws ValidationException
     */
    private function assertUniqueAndValid(array $data, ?int $exceptId): void
    {
        $errors = [];

        $owner = $this->employees->findByEmployeeId($data['employeeId']);

        if ($owner !== null && $owner->getId() !== $exceptId) {
            $errors['employee_id'] = 'This employee ID is already used (deleted employees included).';
        }

        if ($this->employees->existsByXitEmail($data['xitEmail'], $exceptId)) {
            $errors['xit_email'] = 'This email is already used by another employee.';
        }

        if (count($this->departments->existingIds($data['departmentIds'])) !== count($data['departmentIds'])) {
            $errors['departments'] = 'Choose departments from the list.';
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }
    }

    /**
     * Two saves at the same moment: the UNIQUE constraint caught what the checks above could not.
     * Any other database failure stays a DatabaseException (→ 500).
     */
    private function duplicateKeyAsValidation(DatabaseException $exception): \RuntimeException
    {
        if ($exception->isDuplicateKey()) {
            return new ValidationException([
                'employee_id' => 'This employee ID or email was just taken by another save. Please check and try again.',
            ]);
        }

        return $exception;
    }
}