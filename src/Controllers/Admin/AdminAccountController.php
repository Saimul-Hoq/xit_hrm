<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Csrf;
use App\Core\Request;
use App\Core\Session;
use App\Core\Url;
use App\Core\View;
use App\Services\AdminAccountService;
use App\Services\AuthService;
use App\Traits\Redirects;
use App\Validators\PasswordChangeValidator;

/**
 * The logged-in admin's own account.
 *
 *   GET  /admin/account/password   showPasswordForm()   (AdminMiddleware)
 *   POST /admin/account/password   changePassword()     (AdminMiddleware)
 */
final class AdminAccountController
{
    use Redirects;

    public function __construct(
        private readonly AuthService $auth,
        private readonly AdminAccountService $accounts,
        private readonly PasswordChangeValidator $validator,
        private readonly View $view,
        private readonly Csrf $csrf,
        private readonly Session $session,
        private readonly Url $url,
    ) {
    }

    public function showPasswordForm(Request $request): void
    {
        $admin = $this->auth->requireAdmin();

        echo $this->view->render('admin/account/password', [
            'title'    => 'Change password',
            'navbar'   => 'navbar-admin',
            'userName' => $admin->getName(),
        ]);
    }

    public function changePassword(Request $request): void
    {
        $this->csrf->assertValid($request->input(Csrf::FIELD_NAME));

        $admin = $this->auth->requireAdmin();
        $data  = $this->validator->validate($request->allInput());

        $this->accounts->changePassword($admin, $data['current_password'], $data['new_password']);

        $this->session->flash('success', 'Your password has been changed.');
        $this->redirect('/admin/dashboard');
    }

    protected function url(): Url
    {
        return $this->url;
    }
}