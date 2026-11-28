<?php

declare(strict_types=1);

namespace App\Validators;

use App\Enums\EmployeeStatus;

/**
 * "Add employee" form: Category A fields + departments + temporary password (format only).
 * Uniqueness of the ID and email, and whether the departments exist, are checked by EmployeeService.
 *
 * Step 20 extends this class for the edit form (same fields, no password).
 */
final class EmployeeCreateValidator extends Validator
{
    /**
     * @param array<string, string|list<string>> $input
     * @return array{
     *     employeeId: string, name: string, designation: string, xitEmail: string,
     *     joiningDate: string, status: EmployeeStatus|null, shiftDurationMinutes: int,
     *     departmentIds: list<int>, temporaryPassword: string
     * }
     */
    protected function rules(array $input): array
    {
        $employeeId  = strtoupper($this->text($input, 'employee_id'));
        $name        = $this->text($input, 'name');
        $designation = $this->text($input, 'designation');
        $xitEmail    = mb_strtolower($this->text($input, 'xit_email'));
        $joiningDate = $this->text($input, 'joining_date');
        $status      = EmployeeStatus::tryFrom($this->text($input, 'status'));
        $password    = $this->raw($input, 'temporary_password');

        if ($this->required('employee_id', $employeeId, 'Employee ID')) {
            $this->employeeId('employee_id', $employeeId, 'Employee ID');
        }

        $this->required('name', $name, 'Name');
        $this->maxLength('name', $name, 100, 'Name');

        $this->required('designation', $designation, 'Designation');
        $this->maxLength('designation', $designation, 100, 'Designation');

        $this->required('xit_email', $xitEmail, 'Official email');
        $this->email('xit_email', $xitEmail, 'Official email');
        $this->maxLength('xit_email', $xitEmail, 255, 'Official email');

        $this->required('joining_date', $joiningDate, 'Joining date');
        $this->date('joining_date', $joiningDate, 'Joining date');

        if ($status === null) {
            $this->addError('status', 'Choose a status.');
        }

        $departmentIds = $this->idList($input, 'departments', 'Departments');

        if ($departmentIds === [] && !$this->hasError('departments')) {
            $this->addError('departments', 'Choose at least one department.');
        }

        // Shift: entered as hours + minutes, stored as minutes.
        $hours   = $this->integerBetween('shift_hours', $this->text($input, 'shift_hours'), 0, 23, 'Hours');
        $minutes = $this->integerBetween('shift_minutes', $this->text($input, 'shift_minutes'), 0, 59, 'Minutes');

        if ($hours !== null && $minutes !== null && $hours * 60 + $minutes === 0) {
            $this->addError('shift', 'The shift must be longer than 0 minutes.');
        }

        $this->newPassword('temporary_password', $password, 'Temporary password');

        return [
            'employeeId'           => $employeeId,
            'name'                 => $name,
            'designation'          => $designation,
            'xitEmail'             => $xitEmail,
            'joiningDate'          => $joiningDate,
            'status'               => $status,
            'shiftDurationMinutes' => ($hours ?? 0) * 60 + ($minutes ?? 0),
            'departmentIds'        => $departmentIds,
            'temporaryPassword'    => $password,
        ];
    }
}