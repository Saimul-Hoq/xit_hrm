<?php

declare(strict_types=1);

namespace App\Controllers\Employee;

use App\Core\Request;
use App\Core\View;
use App\Services\AttendanceService;
use App\Services\AuthService;

/**
 * GET /employee/dashboard: today's attendance (state, figures, breaks, the allowed buttons).
 */
final class EmployeeDashboardController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly AttendanceService $attendance,
        private readonly View $view,
        private readonly string $timezone,
    ) {
    }

    public function index(Request $request): void
    {
        $employee  = $this->auth->requireEmployee();
        $dashboard = $this->attendance->dashboard($employee);

        echo $this->view->render('employee/dashboard', [
            'title'    => 'Dashboard',
            'navbar'   => 'navbar-employee',
            'userName' => $employee->getName(),
            'employee' => $employee,
            'state'    => $dashboard['state'],
            'record'   => $dashboard['record'],
            'breaks'   => $dashboard['breaks'],
            'summary'  => $dashboard['summary'],
            'now'      => $dashboard['now'],
            'timezone' => $this->timezone,
        ]);
    }
}