<?php

declare(strict_types=1);

namespace App\Controllers\Employee;

use App\Core\Csrf;
use App\Core\Request;
use App\Core\Session;
use App\Core\Url;
use App\Core\View;
use App\Exceptions\BusinessRuleException;
use App\Services\AuthService;
use App\Services\ProfileService;
use App\Traits\Redirects;
use App\Validators\ProfileValidator;

/**
 * The employee's own profile.
 *
 *   GET  /employee/profile/complete       showComplete()   first-login form   [EmployeeMiddleware only]
 *   POST /employee/profile/complete       complete()
 *   GET  /employee/profile                show()           Category A read-only + Category B
 *   GET  /employee/profile/edit           edit()           Category B form
 *   POST /employee/profile/edit           update()
 *   POST /employee/profile/photo/remove   removePhoto()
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

    // ------------------------------------------------------------------ first login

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
        $this->assertCsrf($request);
        $employee = $this->auth->requireEmployee();

        if ($employee->isProfileComplete()) {
            $this->redirect('/employee/dashboard');
            return;
        }

        $data = $this->validator->validate($request->allInput());
        $this->profiles->completeProfile($employee, $data, $request->file('photo'));

        $this->session->flash('success', 'Your profile is complete. From now on, log in with your new password.');
        $this->redirect('/employee/dashboard');
    }

    // ------------------------------------------------------------------ view / edit

    public function show(Request $request): void
    {
        $employee = $this->auth->requireEmployee();

        echo $this->view->render('employee/profile/show', [
            'title'       => 'My profile',
            'navbar'      => 'navbar-employee',
            'userName'    => $employee->getName(),
            'employee'    => $employee,
            'departments' => $this->profiles->departmentsOf($employee),
        ]);
    }

    public function edit(Request $request): void
    {
        $employee = $this->auth->requireEmployee();

        echo $this->view->render('employee/profile/edit', [
            'title'    => 'Edit my profile',
            'navbar'   => 'navbar-employee',
            'userName' => $employee->getName(),
            'employee' => $employee,
        ]);
    }

    public function update(Request $request): void
    {
        $this->assertCsrf($request);
        $employee = $this->auth->requireEmployee();

        $data = $this->validator->validateForEdit($request->allInput());
        $this->profiles->updateProfile($employee, $data, $request->file('photo'));

        $this->session->flash('success', 'Your profile has been updated.');
        $this->redirect('/employee/profile');
    }

    public function removePhoto(Request $request): void
    {
        $this->assertCsrf($request);
        $employee = $this->auth->requireEmployee();

        $this->profiles->removePhoto($employee);

        $this->session->flash('success', 'Your photo has been removed.');
        $this->redirect('/employee/profile/edit');
    }

    // ------------------------------------------------------------------ helpers

    /**
     * A POST bigger than post_max_size arrives with $_POST AND $_FILES emptied by PHP, CSRF token
     * included. Without this check the user would see "Your form has expired" instead of the real reason.
     */
    private function assertCsrf(Request $request): void
    {
        $token = $request->input(Csrf::FIELD_NAME);

        if (($token ?? '') === '' && $request->contentLength() > 0) {
            throw new BusinessRuleException("The upload is too large. The photo may be at most {$this->profiles->photoSizeLabel()}.");
        }

        $this->csrf->assertValid($token);
    }

    protected function url(): Url
    {
        return $this->url;
    }
}