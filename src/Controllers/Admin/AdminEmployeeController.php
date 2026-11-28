<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Clock;
use App\Core\Csrf;
use App\Core\Request;
use App\Core\Session;
use App\Core\Url;
use App\Core\View;
use App\Services\AuthService;
use App\Services\EmployeeService;
use App\Traits\Redirects;
use App\Validators\EmployeeCreateValidator;

/**
 * Admin: employee management.
 *
 *   GET  /admin/employees/create        create()        form
 *   POST /admin/employees/create        store()         save, then show credentials once
 *   GET  /admin/employees/credentials   credentials()   the temporary password, ONE time only
 *
 * (Steps 20: show, edit, status change, soft delete.)
 */
final class AdminEmployeeController
{
    use Redirects;

    /** One-request flash data holding the new employee's login details. */
    private const CREDENTIALS_KEY = 'new_employee_credentials';

    public function __construct(
        private readonly AuthService $auth,
        private readonly EmployeeService $employees,
        private readonly EmployeeCreateValidator $createValidator,
        private readonly View $view,
        private readonly Csrf $csrf,
        private readonly Session $session,
        private readonly Url $url,
        private readonly Clock $clock,
    ) {
    }

    public function create(Request $request): void
    {
        $admin = $this->auth->requireAdmin();

        echo $this->view->render('admin/employees/create', [
            'title'               => 'Add employee',
            'navbar'              => 'navbar-admin',
            'userName'            => $admin->getName(),
            'departments'         => $this->employees->allDepartments(),
            'suggestedEmployeeId' => $this->employees->suggestEmployeeId(),
            'today'               => $this->clock->todayForDb(),
        ]);
    }

    public function store(Request $request): void
    {
        $this->csrf->assertValid($request->input(Csrf::FIELD_NAME));
        $this->auth->requireAdmin();

        $data = $this->createValidator->validate($request->allInput());
        $this->employees->create($data);

        // Readable on the NEXT request only (the credentials page), then gone for good.
        $this->session->flashData(self::CREDENTIALS_KEY, [
            'employeeId'        => $data['employeeId'],
            'name'              => $data['name'],
            'xitEmail'          => $data['xitEmail'],
            'temporaryPassword' => $data['temporaryPassword'],
        ]);

        $this->session->flash('success', "Employee {$data['employeeId']} has been created.");
        $this->redirect('/admin/employees/credentials');
    }

    public function credentials(Request $request): void
    {
        $admin       = $this->auth->requireAdmin();
        $credentials = $this->session->getFlashData(self::CREDENTIALS_KEY);

        if (!is_array($credentials)) {
            $this->session->flash('info', 'Login details are shown only once, right after an employee is created.');
            $this->redirect('/admin/dashboard');
            return;
        }

        echo $this->view->render('admin/employees/credentials', [
            'title'       => 'Login details',
            'navbar'      => 'navbar-admin',
            'userName'    => $admin->getName(),
            'credentials' => $credentials,
        ]);
    }

    protected function url(): Url
    {
        return $this->url;
    }
}