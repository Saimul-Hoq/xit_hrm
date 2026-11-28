<?php

declare(strict_types=1);

namespace App\Services;

use App\Entities\Admin;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ValidationException;
use App\Repositories\AdminRepository;

/**
 * The logged-in admin managing their OWN account.
 * (There is no feature for creating admins or changing other admins: they are added manually.)
 */
final class AdminAccountService
{
    public function __construct(
        private readonly AdminRepository $admins,
        private readonly AuthService $auth,
    ) {
    }

    /**
     * Verifies the current password, stores the new hash, and renews the session.
     * Input FORMAT (lengths, confirmation) is already checked by PasswordChangeValidator.
     *
     * @throws ValidationException When the current password is wrong (shown under that field)
     */
    public function changePassword(Admin $admin, string $currentPassword, string $newPassword): void
    {
        $hash = $this->admins->findPasswordHash($admin->getId());

        if ($hash === null) {
            throw new AuthorizationException("Admin #{$admin->getId()} no longer exists (password change).");
        }

        if (!password_verify($currentPassword, $hash)) {
            throw new ValidationException(['current_password' => 'The current password is incorrect.']);
        }

        $this->admins->updatePassword($admin->getId(), password_hash($newPassword, PASSWORD_DEFAULT));

        $this->auth->renewSession();
    }
}