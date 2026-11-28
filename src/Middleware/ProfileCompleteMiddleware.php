<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Services\AuthService;

/**
 * Runs AFTER EmployeeMiddleware on every employee page except profile completion and logout.
 * An employee who has not completed their first-login profile is sent to the completion page.
 */
final class ProfileCompleteMiddleware implements MiddlewareInterface
{
    public function __construct(private readonly AuthService $auth)
    {
    }

    public function handle(Request $request): ?string
    {
        $employee = $this->auth->currentEmployee();

        if ($employee === null) {
            return '/'; // only if registered without EmployeeMiddleware in front of it
        }

        return $employee->isProfileComplete() ? null : '/employee/profile/complete';
    }
}