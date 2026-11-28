<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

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
 * Admin login and logout.
 *
 *   GET  /admin/login   showLogin()   (GuestMiddleware)
 *   POST /admin/login   login()       (GuestMiddleware)
 *   POST /admin/logout  logout()      (AdminMiddleware)
 *
 * The /admin/login URL is never linked from any public page.
 */
final class AdminAuthController
{
    use Redirects;

    private const LOGIN_FAILED = 'The email or password is incorrect.';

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
        echo $this->view->render('auth/admin-login', ['title' => 'Admin login'], 'guest');
    }

    public function login(Request $request): void
    {
        $this->csrf->assertValid($request->input(Csrf::FIELD_NAME));

        $credentials = $this->validator->validate($request->allInput());

        if (!$this->auth->attemptAdminLogin($credentials['email'], $credentials['password'])) {
            // One message for "unknown email" AND "wrong password".
            throw new ValidationException(['login' => self::LOGIN_FAILED]);
        }

        $admin = $this->auth->currentAdmin();
        $this->session->flash('success', 'Welcome back, ' . ($admin?->getName() ?? 'admin') . '.');
        $this->redirect('/admin/dashboard');
    }

    public function logout(Request $request): void
    {
        $this->csrf->assertValid($request->input(Csrf::FIELD_NAME));

        $this->auth->logout();
        $this->session->flash('success', 'You have been logged out.');
        $this->redirect('/admin/login');
    }

    protected function url(): Url
    {
        return $this->url;
    }
}