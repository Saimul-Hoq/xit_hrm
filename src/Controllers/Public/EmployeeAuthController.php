<?php

declare(strict_types=1);

namespace App\Controllers\Public;

use App\Core\Csrf;
use App\Core\Request;
use App\Core\Session;
use App\Core\Url;
use App\Core\View;
use App\Exceptions\ValidationException;
use App\Services\AuthService;
use App\Traits\Redirects;
use App\Validators\LoginValidator;

/**
 *   GET  /employee/login?employee=XIT-001   showLogin()   personal login page
 *   POST /employee/login                    login()
 *   POST /employee/logout                   logout()      (behind EmployeeMiddleware)
 */
final class EmployeeAuthController
{
    use Redirects;

    public function __construct(
        private readonly AuthService $auth,
        private readonly LoginValidator $validator,
        private readonly View $view,
        private readonly Csrf $csrf,
        private readonly Session $session,
        private readonly Url $url,
    ) {
    }

    public function showLogin(Request $request): void
    {
        $code     = strtoupper(trim((string) $request->query('employee')));
        $employee = $this->auth->findLoginCandidate($code);

        if ($employee === null) {
            $this->session->flash('error', 'This login link is not valid. Please choose your name from the list.');
            $this->redirect('/');
            return;
        }

        echo $this->view->render('auth/employee-login', [
            'title'    => 'Log in',
            'employee' => $employee,
        ], 'guest');
    }

    public function login(Request $request): void
    {
        $this->csrf->assertValid($request->input(Csrf::FIELD_NAME));

        $data = $this->validator->validateEmployeeLogin($request->allInput());

        if (!$this->auth->attemptEmployeeLogin($data['employeeId'], $data['password'])) {
            throw new ValidationException(['login' => 'The password is incorrect.']);
        }

        $name = $this->auth->requireEmployee()->getName();

        $this->session->flash('success', "Welcome, {$name}.");
        $this->redirect('/employee/dashboard');
    }

    public function logout(Request $request): void
    {
        $this->csrf->assertValid($request->input(Csrf::FIELD_NAME));

        $this->auth->logout();

        $this->session->flash('success', 'You have been logged out.');
        $this->redirect('/');
    }

    protected function url(): Url
    {
        return $this->url;
    }
}