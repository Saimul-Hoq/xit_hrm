<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Clock;
use App\Core\Request;
use App\Core\View;
use App\Filters\AttendanceFilter;
use App\Services\AttendanceService;
use App\Services\AuthService;

/**
 * Admin: attendance.
 *
 *   GET /admin/attendance?date=&q=   index()   one day for the whole company
 *
 * (Step 28: per-employee history. Step 29: edit and create records.)
 */
final class AdminAttendanceController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly AttendanceService $attendance,
        private readonly View $view,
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
}