<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Entities\Employee;
use App\Exceptions\AuthorizationException;
use App\Exceptions\BusinessRuleException;
use App\Exceptions\ValidationException;
use App\Repositories\EmployeeRepository;

/**
 * The employee's own profile.
 * Step 22: first-login completion. Step 23: viewing, editing Category B fields, photo.
 */
final class ProfileService
{
    private const EARLIEST_BIRTH_DATE = '1900-01-01';

    public function __construct(
        private readonly EmployeeRepository $employees,
        private readonly AuthService $auth,
        private readonly Clock $clock,
    ) {
    }

    /**
     * Saves the new password and the Category B fields in ONE update, then renews the session.
     *
     * @param array{
     *     newPassword: string, phone: string, secondPhone: string|null, personalEmail: string,
     *     nid: string, birthDate: string, address: string
     * } $data Output of ProfileValidator
     *
     * @throws BusinessRuleException Already completed (e.g. a second tab / double submit)
     * @throws ValidationException   Same as the temporary password, or birth date out of range
     */
    public function completeProfile(Employee $employee, array $data): void
    {
        if ($employee->isProfileComplete()) {
            throw new BusinessRuleException('Your profile is already complete.');
        }

        $currentHash = $this->employees->findPasswordHash($employee->getId())
            ?? throw new AuthorizationException("Employee {$employee->getId()} has no row.");

        $errors = [];

        // The temporary password is only stored as a hash: compare by verifying against it.
        if (password_verify($data['newPassword'], $currentHash)) {
            $errors['new_password'] = 'Choose a password that is different from your temporary password.';
        }

        // Dates as YYYY-MM-DD strings compare correctly as text.
        if ($data['birthDate'] >= $this->clock->todayForDb()) {
            $errors['birth_date'] = 'Birth date must be in the past.';
        } elseif ($data['birthDate'] < self::EARLIEST_BIRTH_DATE) {
            $errors['birth_date'] = 'Please enter your real birth date.';
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $saved = $this->employees->completeProfile(
            id:            $employee->getId(),
            passwordHash:  password_hash($data['newPassword'], PASSWORD_DEFAULT),
            phone:         $data['phone'],
            secondPhone:   $data['secondPhone'],
            personalEmail: $data['personalEmail'],
            nid:           $data['nid'],
            address:       $data['address'],
            birthDate:     $data['birthDate'],
        );

        if ($saved === 0) {
            throw new BusinessRuleException('Your profile was already completed in another tab.');
        }

        // The password changed: new session id + CSRF token (same rule as the admin password change).
        $this->auth->renewSession();
    }
}