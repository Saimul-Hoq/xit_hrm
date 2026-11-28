<?php

declare(strict_types=1);

use App\Controllers\Admin\AdminAuthController;
use App\Core\Router;
use App\Middleware\GuestMiddleware;

/**
 * Public routes: reachable without logging in.
 *
 * Added later:
 *   Step 21: GET /                         landing page
 *            GET/POST /employee/login      (GuestMiddleware)
 *
 * The admin login URL is never linked from any public page.
 */
return static function (Router $router): void {
    // Only for visitors who are NOT logged in.
    $router->group([GuestMiddleware::class], static function (Router $router): void {
        $router->get('/admin/login', AdminAuthController::class, 'showLogin');
        $router->post('/admin/login', AdminAuthController::class, 'login');
    });
};