<?php

declare(strict_types=1);

use App\Controllers\Admin\AdminAccountController;
use App\Controllers\Admin\AdminAuthController;
use App\Controllers\Admin\AdminDashboardController;
use App\Core\Router;
use App\Middleware\AdminMiddleware;

/**
 * Admin routes. Every route here sits inside ONE group protected by AdminMiddleware,
 * so no admin page can be left unprotected by accident.
 */
return static function (Router $router): void {
    $router->group([AdminMiddleware::class], static function (Router $router): void {
        $router->get('/admin/dashboard', AdminDashboardController::class, 'index');
        $router->post('/admin/logout', AdminAuthController::class, 'logout');

        $router->get('/admin/account/password', AdminAccountController::class, 'showPasswordForm');
        $router->post('/admin/account/password', AdminAccountController::class, 'changePassword');
    });
};