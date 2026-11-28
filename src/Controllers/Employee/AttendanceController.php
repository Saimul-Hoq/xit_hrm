<?php

declare(strict_types=1);

namespace App\Controllers\Employee;

use App\Core\Csrf;
use App\Core\Request;
use App\Core\Session;
use App\Core\Url;
use App\Services\AttendanceService;
use App\Services\AuthService;
use App\Traits\Redirects;

/**
 * The four attendance actions. All POST + CSRF, all redirect back to the dashboard (PRG),
 * so a refresh never repeats an action.
 *
 *   POST /employee/attendance/start    start()
 *   POST /employee/attendance/break    startBreak()
 *   POST /employee/attendance/resume   resume()
 *   POST /employee/attendance/end      end()
 *
 * Rule violations (e.g. "already on a break") are BusinessRuleExceptions: ErrorHandler shows
 * them as a red message on the dashboard.
 */
final class AttendanceController
{
    use Redirects;

    public function __construct(
        private readonly AuthService $auth,
        private readonly AttendanceService $attendance,
        private readonly Csrf $csrf,
        private readonly Session $session,
        private readonly Url $url,
    ) {
    }

    public function start(Request $request): void
    {
        $this->csrf->assertValid($request->input(Csrf::FIELD_NAME));
        $at = $this->attendance->startWork($this->auth->requireEmployee());

        $this->done('Work started at ' . $at->format('g:i A') . '.');
    }

    public function startBreak(Request $request): void
    {
        $this->csrf->assertValid($request->input(Csrf::FIELD_NAME));
        $at = $this->attendance->startBreak($this->auth->requireEmployee());

        $this->done('Break started at ' . $at->format('g:i A') . '.');
    }

    public function resume(Request $request): void
    {
        $this->csrf->assertValid($request->input(Csrf::FIELD_NAME));
        $at = $this->attendance->resumeWork($this->auth->requireEmployee());

        $this->done('Work resumed at ' . $at->format('g:i A') . '.');
    }

    public function end(Request $request): void
    {
        $this->csrf->assertValid($request->input(Csrf::FIELD_NAME));
        $at = $this->attendance->endWork($this->auth->requireEmployee());

        $this->done('Work ended at ' . $at->format('g:i A') . '.');
    }

    private function done(string $message): void
    {
        $this->session->flash('success', $message);
        $this->redirect('/employee/dashboard');
    }

    protected function url(): Url
    {
        return $this->url;
    }
}