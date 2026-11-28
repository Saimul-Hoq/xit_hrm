<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\View;
use App\Exceptions\AuthorizationException;
use App\Services\AuthService;

/**
 * GET /admin/dashboard (AdminMiddleware)
 *
 * PLACEHOLDER: Step 19 turns this into the employee list with search, filters and pagination.
 */
final class AdminDashboardController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly View $view,
    ) {
    }

    public function index(Request $request): void
    {
        $admin = $this->auth->currentAdmin();

        // AdminMiddleware guarantees an admin; this guards against a wiring mistake.
        if ($admin === null) {
            throw new AuthorizationException('Admin dashboard reached without a logged-in admin.');
        }

        echo $this->view->render('admin/dashboard', [
            'title'    => 'Dashboard',
            'navbar'   => 'navbar-admin',
            'userName' => $admin->getName(),
        ]);
    }
}