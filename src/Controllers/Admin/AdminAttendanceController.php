<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Clock;
use App\Core\Request;
use App\Core\Session;
use App\Core\Url;
use App\Core\View;
use App\Filters\AttendanceFilter;
use App\Services\AttendanceService;
use App\Services\AuthService;
use App\Services\EmployeeService;
use App\Traits\Redirects;

/**
 * Admin: attendance.
 *
 *   GET /admin/attendance?date=&q=                  index()     one day for the whole company
 *   GET /admin/attendance/history?employee=&page=   history()   all days of one employee
 *
 * (Step 29: edit and create records.)
 */
final class AdminAttendanceController
{
    use Redirects;

    public function __construct(
        private readonly AuthService $auth,
        private readonly AttendanceService $attendance,
        private readonly EmployeeService $employees,
        private readonly View $view,
        private readonly Session $session,
        private readonly Url $url,
        private readonly Clock $clock,
    ) {
    }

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
        $admin = $this->auth->requireAdmin();
        $id    = (string) $request->query('employee');

        $employee = preg_match('/^[1-9]\d{0,9}$/', $id) === 1 ? $this->employees->find((int) $id) : null;

        if ($employee === null) {
            $this->session->flash('error', 'Employee not found.');
            $this->redirect('/admin/attendance');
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