<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Services\AuthService;

/**
 * Lets the request through only for a logged-in employee who is still active and not deleted.
 * Everyone else goes to the landing page (there is no generic employee login page:
 * the login link is personal, ?employee=XIT-001).
 */
final class EmployeeMiddleware implements MiddlewareInterface
{
    public function __construct(private readonly AuthService $auth)
    {
    }

    public function handle(Request $request): ?string
    {
        return $this->auth->currentEmployee() === null ? '/' : null;
    }
}