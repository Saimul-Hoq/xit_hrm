<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Clock;
use App\Core\Csrf;
use App\Core\Request;
use App\Core\Session;
use App\Core\Url;
use App\Core\View;
use App\Entities\Employee;
use App\Enums\EmployeeStatus;
use App\Exceptions\BusinessRuleException;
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
 *   GET  /admin/employees/show?id=      show()          details + actions
 *   GET  /admin/employees/edit?id=      edit()          edit form
 *   POST /admin/employees/edit          update()        save edits          (id in the form)
 *   POST /admin/employees/status        changeStatus()  activate/deactivate (id in the form)
 *   POST /admin/employees/delete        destroy()       soft delete         (id in the form)
 */
final class AdminEmployeeController
{
    use Redirects;

    /** One-request flash data holding the new employee's login details. */
    private const CREDENTIALS_KEY = 'new_employee_credentials';

    public function __construct(
        private readonly AuthService $auth,
        private readonly EmployeeService $employees,
        private readonly EmployeeCreateValidator $validator,
        private readonly View $view,
        private readonly Csrf $csrf,
        private readonly Session $session,
        private readonly Url $url,
        private readonly Clock $clock,
    ) {
    }

    // ------------------------------------------------------------------ create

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

        $data = $this->validator->validate($request->allInput());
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

    // ------------------------------------------------------------------ view / edit

    public function show(Request $request): void
    {
        $admin    = $this->auth->requireAdmin();
        $employee = $this->findOrRedirect($request->query('id'));

        if ($employee === null) {
            return;
        }

        echo $this->view->render('admin/employees/show', [
            'title'       => $employee->getEmployeeId() . ' · ' . $employee->getName(),
            'navbar'      => 'navbar-admin',
            'userName'    => $admin->getName(),
            'employee'    => $employee,
            'departments' => $this->employees->departmentsOf($employee->getId()),
        ]);
    }

    public function edit(Request $request): void
    {
        $admin    = $this->auth->requireAdmin();
        $employee = $this->findOrRedirect($request->query('id'));

        if ($employee === null) {
            return;
        }

        if ($employee->isDeleted()) {
            $this->session->flash('error', 'Deleted employees cannot be edited.');
            $this->redirect('/admin/employees/show', ['id' => $employee->getId()]);
            return;
        }

        $currentDepartmentIds = array_map(
            static fn ($department): int => $department->getId(),
            $this->employees->departmentsOf($employee->getId())
        );

        echo $this->view->render('admin/employees/edit', [
            'title'                => 'Edit ' . $employee->getEmployeeId(),
            'navbar'               => 'navbar-admin',
            'userName'             => $admin->getName(),
            'employee'             => $employee,
            'departments'          => $this->employees->allDepartments(),
            'currentDepartmentIds' => $currentDepartmentIds,
        ]);
    }

    public function update(Request $request): void
    {
        $this->csrf->assertValid($request->input(Csrf::FIELD_NAME));
        $this->auth->requireAdmin();

        $employee = $this->findOrRedirect($request->input('id'));

        if ($employee === null) {
            return;
        }

        $data = $this->validator->validateForUpdate($request->allInput());
        $this->employees->update($employee, $data);

        $this->session->flash('success', "Employee {$data['employeeId']} has been updated.");
        $this->redirect('/admin/employees/show', ['id' => $employee->getId()]);
    }

    // ------------------------------------------------------------------ status / delete

    public function changeStatus(Request $request): void
    {
        $this->csrf->assertValid($request->input(Csrf::FIELD_NAME));
        $this->auth->requireAdmin();

        $employee = $this->findOrRedirect($request->input('id'));

        if ($employee === null) {
            return;
        }

        $status = EmployeeStatus::tryFrom((string) $request->input('status'));

        if ($status === null) {
            throw new BusinessRuleException('Choose a valid status.');
        }

        $this->employees->changeStatus($employee, $status);

        $this->session->flash('success', "{$employee->getEmployeeId()} is now " . strtolower($status->label()) . '.');
        $this->redirect('/admin/employees/show', ['id' => $employee->getId()]);
    }

    public function destroy(Request $request): void
    {
        $this->csrf->assertValid($request->input(Csrf::FIELD_NAME));
        $this->auth->requireAdmin();

        $employee = $this->findOrRedirect($request->input('id'));

        if ($employee === null) {
            return;
        }

        $this->employees->delete($employee);

        $this->session->flash('success', "Employee {$employee->getEmployeeId()} has been deleted.");
        $this->redirect('/admin/dashboard');
    }

    // ------------------------------------------------------------------ helpers

    /**
     * A valid, existing internal id → the Employee. Anything else → flash + redirect to the list, null.
     */
    private function findOrRedirect(?string $id): ?Employee
    {
        $employee = preg_match('/^[1-9]\d{0,9}$/', (string) $id) === 1
            ? $this->employees->find((int) $id)
            : null;

        if ($employee === null) {
            $this->session->flash('error', 'Employee not found.');
            $this->redirect('/admin/dashboard');
        }

        return $employee;
    }

    protected function url(): Url
    {
        return $this->url;
    }
}