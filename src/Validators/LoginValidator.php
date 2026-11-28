<?php

declare(strict_types=1);

namespace App\Validators;

/**
 * Login forms, in two modes:
 *
 *   validate()               admin:    email + password
 *   validateEmployeeLogin()  employee: employee_id (hidden field from the login link) + password
 *
 * Login passwords are only checked for presence and a sane length: the length rules for
 * NEW passwords must not lock out a password that was valid when it was set.
 */
final class LoginValidator extends Validator
{
    private bool $employeeMode = false;

    /**
     * @param array<string, string|list<string>> $input
     * @return array{employeeId: string, password: string}
     */
    public function validateEmployeeLogin(array $input): array
    {
        $this->employeeMode = true;

        try {
            return $this->validate($input);
        } finally {
            $this->employeeMode = false;
        }
    }

    /**
     * @param array<string, string|list<string>> $input
     * @return array<string, string>
     */
    protected function rules(array $input): array
    {
        $password = $this->raw($input, 'password');

        $this->required('password', $password, 'Password');
        $this->maxLength('password', $password, 255, 'Password');

        if ($this->employeeMode) {
            $employeeId = strtoupper($this->text($input, 'employee_id'));

            if ($this->required('employee_id', $employeeId, 'Employee ID')) {
                $this->employeeId('employee_id', $employeeId, 'Employee ID');
            }

            return ['employeeId' => $employeeId, 'password' => $password];
        }

        $email = mb_strtolower($this->text($input, 'email'));

        $this->required('email', $email, 'Email');
        $this->email('email', $email, 'Email');
        $this->maxLength('email', $email, 255, 'Email');

        return ['email' => $email, 'password' => $password];
    }
}