<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\View;
use App\Filters\EmployeeFilter;
use App\Services\AuthService;
use App\Services\EmployeeService;

/**
 * GET /admin/dashboard: the employee list with search, filters and pagination.
 * Filters arrive in the URL (GET form), so the page is bookmarkable and needs no CSRF token.
 */
final class AdminDashboardController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly EmployeeService $employees,
        private readonly View $view,
    ) {
    }

    public function index(Request $request): void
    {
        $admin = $this->auth->requireAdmin();

        $filter = EmployeeFilter::fromQuery([
            'q'          => $request->query('q'),
            'status'     => $request->query('status'),
            'department' => $request->query('department'),
            'deleted'    => $request->query('deleted'),
            'page'       => $request->query('page'),
        ]);

        $list = $this->employees->listEmployees($filter);

        echo $this->view->render('admin/dashboard', [
            'title'               => 'Employees',
            'navbar'              => 'navbar-admin',
            'userName'            => $admin->getName(),
            'filter'              => $filter,
            'departments'         => $this->employees->allDepartments(),
            'employees'           => $list['employees'],
            'employeeDepartments' => $list['departments'],
            'paginator'           => $list['paginator'],
        ]);
    }
}