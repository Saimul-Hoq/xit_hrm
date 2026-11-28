<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Csrf;
use App\Core\Session;
use App\Entities\Admin;
use App\Entities\Employee;
use App\Enums\Role;
use App\Exceptions\AuthorizationException;
use App\Repositories\AdminRepository;
use App\Repositories\EmployeeRepository;
use App\Validators\Validator;

/**
 * Who is logged in, and logging in/out, for both roles.
 *
 * The session stores ONLY the role and the internal id. The user is reloaded from the database
 * on every request (cached for the rest of that request), so a deactivated or deleted employee
 * is logged out on their very next click.
 */
final class AuthService
{
    private const SESSION_ROLE_KEY = 'auth_role';
    private const SESSION_ID_KEY   = 'auth_id';

    /**
     * bcrypt hash (cost 12) of a random string nobody knows. Verified against when the account
     * does not exist (or may not log in), so every failed login costs the same time.
     */
    private const DUMMY_HASH = '$2y$12$cjqINNJJaY7Ij3MSZIvjF.GfyapmMA2pg2N4CUJGfHHFIFx65VpIm';

    private ?Admin $admin = null;
    private bool $adminLoaded = false;

    private ?Employee $employee = null;
    private bool $employeeLoaded = false;

    public function __construct(
        private readonly AdminRepository $admins,
        private readonly EmployeeRepository $employees,
        private readonly Session $session,
        private readonly Csrf $csrf,
    ) {
    }

    // ------------------------------------------------------------------ admin

    public function attemptAdminLogin(string $email, string $password): bool
    {
        /*
         * ┌──────────────────────────────────────────────────────────────────────┐
         * │ LOCKOUT HOOK (not implemented, see Step 30):                         │
         * │ count recent failures per account/IP here and refuse early.          │
         * └──────────────────────────────────────────────────────────────────────┘
         */
        $credentials = $this->admins->findCredentialsByEmail($email);

        if ($credentials === null) {
            password_verify($password, self::DUMMY_HASH);
            return false;
        }

        if (!password_verify($password, $credentials['passwordHash'])) {
            return false;
        }

        $admin = $credentials['admin'];

        if (password_needs_rehash($credentials['passwordHash'], PASSWORD_DEFAULT)) {
            $this->admins->updatePassword($admin->getId(), password_hash($password, PASSWORD_DEFAULT));
        }

        $this->beginAuthenticatedSession(Role::Admin, $admin->getId());
        $this->admin       = $admin;
        $this->adminLoaded = true;

        return true;
    }

    public function currentAdmin(): ?Admin
    {
        if ($this->adminLoaded) {
            return $this->admin;
        }

        $this->adminLoaded = true;

        if ($this->currentRole() !== Role::Admin) {
            return $this->admin = null;
        }

        $this->admin = $this->admins->findById((int) $this->session->get(self::SESSION_ID_KEY));

        if ($this->admin === null) {
            $this->logout(); // the admin row no longer exists
        }

        return $this->admin;
    }

    public function requireAdmin(): Admin
    {
        return $this->currentAdmin() ?? throw new AuthorizationException('Admin login required.');
    }

    // ------------------------------------------------------------------ employee

    public function attemptEmployeeLogin(string $employeeId, string $password): bool
    {
        /*
         * ┌──────────────────────────────────────────────────────────────────────┐
         * │ LOCKOUT HOOK (not implemented, see Step 30): same as for admins.     │
         * └──────────────────────────────────────────────────────────────────────┘
         */
        $credentials = $this->employees->findCredentialsByEmployeeId($employeeId);

        if ($credentials === null || !self::canLogIn($credentials['employee'])) {
            password_verify($password, self::DUMMY_HASH); // same cost as a real check
            return false;
        }

        if (!password_verify($password, $credentials['passwordHash'])) {
            return false;
        }

        $employee = $credentials['employee'];

        if (password_needs_rehash($credentials['passwordHash'], PASSWORD_DEFAULT)) {
            $this->employees->updatePassword($employee->getId(), password_hash($password, PASSWORD_DEFAULT));
        }

        $this->beginAuthenticatedSession(Role::Employee, $employee->getId());
        $this->employee       = $employee;
        $this->employeeLoaded = true;

        return true;
    }

    /**
     * The logged-in employee, re-checked against the database. If they were deactivated or
     * deleted since logging in, the session is ended here and a warning is flashed.
     */
    public function currentEmployee(): ?Employee
    {
        if ($this->employeeLoaded) {
            return $this->employee;
        }

        $this->employeeLoaded = true;

        if ($this->currentRole() !== Role::Employee) {
            return $this->employee = null;
        }

        $employee = $this->employees->findById((int) $this->session->get(self::SESSION_ID_KEY));

        if ($employee === null || !self::canLogIn($employee)) {
            $this->logout();
            $this->session->flash('warning', 'Your account is not active. Please contact the admin.');

            return null;
        }

        return $this->employee = $employee;
    }

    public function requireEmployee(): Employee
    {
        return $this->currentEmployee() ?? throw new AuthorizationException('Employee login required.');
    }

    /**
     * Landing page list: everyone who may log in, optionally filtered by name.
     *
     * @return list<Employee>
     */
    public function loginCandidates(string $nameSearch): array
    {
        return $this->employees->findActiveByName($nameSearch);
    }

    /**
     * The employee behind a login link (?employee=XIT-001), or null if the code is malformed,
     * unknown, or belongs to someone who may not log in.
     */
    public function findLoginCandidate(string $employeeId): ?Employee
    {
        if (preg_match(Validator::EMPLOYEE_ID_PATTERN, $employeeId) !== 1) {
            return null;
        }

        $employee = $this->employees->findByEmployeeId($employeeId);

        return $employee !== null && self::canLogIn($employee) ? $employee : null;
    }

    // ------------------------------------------------------------------ both roles

    public function currentRole(): ?Role
    {
        $role = $this->session->get(self::SESSION_ROLE_KEY);
        $id   = $this->session->get(self::SESSION_ID_KEY);

        if (!is_string($role) || !is_int($id) || $id < 1) {
            return null;
        }

        return Role::tryFrom($role);
    }

    /**
     * New session id + new CSRF token: after login and after a password change.
     */
    public function renewSession(): void
    {
        $this->session->regenerate();
        $this->csrf->rotate();
    }

    public function logout(): void
    {
        $this->session->destroy();
        $this->session->start(); // fresh, empty session (so a flash message can still be set)

        $this->admin          = null;
        $this->adminLoaded    = false;
        $this->employee       = null;
        $this->employeeLoaded = false;
    }

    /** The ONE rule for who may log in as an employee. */
    private static function canLogIn(Employee $employee): bool
    {
        return $employee->isActive() && !$employee->isDeleted();
    }

    private function beginAuthenticatedSession(Role $role, int $id): void
    {
        $this->renewSession();
        $this->session->set(self::SESSION_ROLE_KEY, $role->value);
        $this->session->set(self::SESSION_ID_KEY, $id);
    }
}