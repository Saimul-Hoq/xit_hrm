<?php

declare(strict_types=1);

namespace App\Controllers\Employee;

use App\Core\Csrf;
use App\Core\Request;
use App\Core\Session;
use App\Core\Url;
use App\Core\View;
use App\Services\AuthService;
use App\Services\ProfileService;
use App\Traits\Redirects;
use App\Validators\ProfileValidator;

/**
 * The employee's own profile.
 *
 *   GET  /employee/profile/complete   showComplete()   first-login form   [EmployeeMiddleware only]
 *   POST /employee/profile/complete   complete()
 *
 * (Step 23: show, edit, photo.)
 */
final class ProfileController
{
    use Redirects;

    public function __construct(
        private readonly AuthService $auth,
        private readonly ProfileService $profiles,
        private readonly ProfileValidator $validator,
        private readonly View $view,
        private readonly Csrf $csrf,
        private readonly Session $session,
        private readonly Url $url,
    ) {
    }

    public function showComplete(Request $request): void
    {
        $employee = $this->auth->requireEmployee();

        if ($employee->isProfileComplete()) {
            $this->redirect('/employee/dashboard');
            return;
        }

        echo $this->view->render('employee/profile/complete', [
            'title'    => 'Complete your profile',
            'navbar'   => 'navbar-employee',
            'userName' => $employee->getName(),
            'employee' => $employee,
        ]);
    }

    public function complete(Request $request): void
    {
        $this->csrf->assertValid($request->input(Csrf::FIELD_NAME));
        $employee = $this->auth->requireEmployee();

        if ($employee->isProfileComplete()) {
            $this->redirect('/employee/dashboard');
            return;
        }

        $data = $this->validator->validate($request->allInput());
        $this->profiles->completeProfile($employee, $data);

        $this->session->flash('success', 'Your profile is complete. From now on, log in with your new password.');
        $this->redirect('/employee/dashboard');
    }

    protected function url(): Url
    {
        return $this->url;
    }
}