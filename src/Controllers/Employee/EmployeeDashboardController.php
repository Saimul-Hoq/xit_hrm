<?php

declare(strict_types=1);

namespace App\Controllers\Employee;

use App\Core\Request;
use App\Core\View;
use App\Services\AuthService;

/**
 * GET /employee/dashboard
 * PLACEHOLDER: Step 26 rebuilds this into the attendance dashboard (Start Work / Break / End Work).
 */
final class EmployeeDashboardController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly View $view,
    ) {
    }

    public function index(Request $request): void
    {
        $employee = $this->auth->requireEmployee();

        echo $this->view->render('employee/dashboard', [
            'title'    => 'Dashboard',
            'navbar'   => 'navbar-employee',
            'userName' => $employee->getName(),
        ]);
    }
}