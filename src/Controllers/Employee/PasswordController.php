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
use App\Validators\PasswordChangeValidator;

/**
 *   GET  /employee/password   show()     form
 *   POST /employee/password   change()   verify current, store new, renew session
 *
 * Mirrors AdminAccountController (Step 16) for the employee role.
 */
final class PasswordController
{
    use Redirects;

    public function __construct(
        private readonly AuthService $auth,
        private readonly ProfileService $profiles,
        private readonly PasswordChangeValidator $validator,
        private readonly View $view,
        private readonly Csrf $csrf,
        private readonly Session $session,
        private readonly Url $url,
    ) {
    }

    public function show(Request $request): void
    {
        $employee = $this->auth->requireEmployee();

        echo $this->view->render('employee/password/change', [
            'title'    => 'Change password',
            'navbar'   => 'navbar-employee',
            'userName' => $employee->getName(),
        ]);
    }

    public function change(Request $request): void
    {
        $this->csrf->assertValid($request->input(Csrf::FIELD_NAME));
        $employee = $this->auth->requireEmployee();

        $data = $this->validator->validate($request->allInput());
        $this->profiles->changePassword($employee, $data['current_password'], $data['new_password']);

        $this->session->flash('success', 'Your password has been changed.');
        $this->redirect('/employee/dashboard');
    }

    protected function url(): Url
    {
        return $this->url;
    }
}