<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Clock;
use App\Core\Csrf;
use App\Core\Request;
use App\Core\Session;
use App\Core\Url;
use App\Core\View;
use App\Entities\AttendanceRecord;
use App\Entities\Employee;
use App\Filters\AttendanceFilter;
use App\Services\AttendanceService;
use App\Services\AuthService;
use App\Services\EmployeeService;
use App\Traits\Redirects;
use App\Validators\AttendanceEditValidator;

/**
 * Admin: attendance.
 *
 *   GET  /admin/attendance?date=&q=                   index()     one day for the whole company
 *   GET  /admin/attendance/history?employee=&page=    history()   all days of one employee
 *   GET  /admin/attendance/edit?id=                   edit()      correct one day (times + breaks)
 *   POST /admin/attendance/edit                       update()    (id in the form)
 *   GET  /admin/attendance/create?employee=&date=     create()    add a missing day
 *   POST /admin/attendance/create                     store()     (employee in the form)
 */
final class AdminAttendanceController
{
    use Redirects;

    public function __construct(
        private readonly AuthService $auth,
        private readonly AttendanceService $attendance,
        private readonly EmployeeService $employees,
        private readonly AttendanceEditValidator $validator,
        private readonly View $view,
        private readonly Csrf $csrf,
        private readonly Session $session,
        private readonly Url $url,
        private readonly Clock $clock,
    ) {
    }

    // ------------------------------------------------------------------ lists

    public function index(Request $request): void
    {
        $admin  = $this->auth->requireAdmin();
        $today  = $this->clock->todayForDb();
        $filter = AttendanceFilter::fromQuery(
            ['date' => $request->query('date'), 'q' => $request->query('q')],
            $today,
        );

        $overview = $this->attendance->dailyOverview($filter);
        $day      = $this->clock->fromDbDate($filter->date());

        echo $this->view->render('admin/attendance/index', [
            'title'        => 'Attendance',
            'navbar'       => 'navbar-admin',
            'userName'     => $admin->getName(),
            'filter'       => $filter,
            'day'          => $day,
            'today'        => $today,
            'previousDate' => $day->modify('-1 day')->format('Y-m-d'),
            'nextDate'     => $filter->date() < $today ? $day->modify('+1 day')->format('Y-m-d') : null,
            'rows'         => $overview['rows'],
            'counts'       => $overview['counts'],
            'isToday'      => $overview['isToday'],
        ]);
    }

    public function history(Request $request): void
    {
        $admin    = $this->auth->requireAdmin();
        $employee = $this->findEmployeeOrRedirect($request->query('employee'));

        if ($employee === null) {
            return;
        }

        $history = $this->attendance->history($employee, self::page($request->query('page')));

        echo $this->view->render('admin/attendance/history', [
            'title'     => 'Attendance · ' . $employee->getEmployeeId(),
            'navbar'    => 'navbar-admin',
            'userName'  => $admin->getName(),
            'employee'  => $employee,
            'rows'      => $history['rows'],
            'paginator' => $history['paginator'],
            'today'     => $history['today'],
        ]);
    }

    // ------------------------------------------------------------------ edit

    public function edit(Request $request): void
    {
        $admin  = $this->auth->requireAdmin();
        $record = $this->findRecordOrRedirect($request->query('id'));

        if ($record === null) {
            return;
        }

        $employee = $this->employees->find($record->getEmployeeId());

        if ($employee === null || $employee->isDeleted()) {
            $this->readOnly($record->getEmployeeId());
            return;
        }

        echo $this->view->render('admin/attendance/edit', [
            'title'    => 'Edit attendance · ' . $employee->getEmployeeId(),
            'navbar'   => 'navbar-admin',
            'userName' => $admin->getName(),
            'employee' => $employee,
            'record'   => $record,
            'breaks'   => $this->attendance->breaksOf($record),
        ]);
    }

    public function update(Request $request): void
    {
        $this->csrf->assertValid($request->input(Csrf::FIELD_NAME));
        $this->auth->requireAdmin();

        $record = $this->findRecordOrRedirect($request->input('id'));

        if ($record === null) {
            return;
        }

        $employee = $this->employees->find($record->getEmployeeId());

        if ($employee === null) {
            $this->readOnly($record->getEmployeeId());
            return;
        }

        $data = $this->validator->validate($request->allInput());
        $this->attendance->updateRecord($record, $employee, $data);

        $this->session->flash('success', "Attendance of {$employee->getEmployeeId()} on "
            . $record->getAttendanceDate()->format('j M Y') . ' has been saved.');
        $this->redirect('/admin/attendance/history', ['employee' => $employee->getId()]);
    }

    // ------------------------------------------------------------------ create

    public function create(Request $request): void
    {
        $admin    = $this->auth->requireAdmin();
        $employee = $this->findEmployeeOrRedirect($request->query('employee'));

        if ($employee === null) {
            return;
        }

        if ($employee->isDeleted()) {
            $this->readOnly($employee->getId());
            return;
        }

        $today = $this->clock->todayForDb();
        $date  = (string) $request->query('date');
        $valid = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 && $date <= $today;

        echo $this->view->render('admin/attendance/create', [
            'title'    => 'Add attendance · ' . $employee->getEmployeeId(),
            'navbar'   => 'navbar-admin',
            'userName' => $admin->getName(),
            'employee' => $employee,
            'date'     => $valid ? $date : $today,
            'today'    => $today,
        ]);
    }

    public function store(Request $request): void
    {
        $this->csrf->assertValid($request->input(Csrf::FIELD_NAME));
        $this->auth->requireAdmin();

        $employee = $this->findEmployeeOrRedirect($request->input('employee'));

        if ($employee === null) {
            return;
        }

        $data = $this->validator->validateForCreate($request->allInput());
        $this->attendance->createRecord($employee, $data);

        $this->session->flash('success', "Attendance of {$employee->getEmployeeId()} on "
            . $this->clock->fromDbDate($data['date'])->format('j M Y') . ' has been added.');
        $this->redirect('/admin/attendance/history', ['employee' => $employee->getId()]);
    }

    // ------------------------------------------------------------------ helpers

    private function findRecordOrRedirect(?string $id): ?AttendanceRecord
    {
        $record = preg_match('/^[1-9]\d{0,9}$/', (string) $id) === 1 ? $this->attendance->findRecord((int) $id) : null;

        if ($record === null) {
            $this->session->flash('error', 'Attendance record not found.');
            $this->redirect('/admin/attendance');
        }

        return $record;
    }

    private function findEmployeeOrRedirect(?string $id): ?Employee
    {
        $employee = preg_match('/^[1-9]\d{0,9}$/', (string) $id) === 1 ? $this->employees->find((int) $id) : null;

        if ($employee === null) {
            $this->session->flash('error', 'Employee not found.');
            $this->redirect('/admin/attendance');
        }

        return $employee;
    }

    private function readOnly(int $employeeId): void
    {
        $this->session->flash('error', 'Attendance of a deleted employee cannot be changed.');
        $this->redirect('/admin/attendance/history', ['employee' => $employeeId]);
    }

    /** ?page= as a positive int; anything else → 1 (the Paginator clamps the upper end). */
    private static function page(?string $value): int
    {
        return preg_match('/^[1-9]\d{0,5}$/', (string) $value) === 1 ? (int) $value : 1;
    }

    protected function url(): Url
    {
        return $this->url;
    }
}