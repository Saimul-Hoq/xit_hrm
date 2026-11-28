<?php

declare(strict_types=1);

use App\Controllers\Admin\AdminAuthController;
use App\Controllers\Public\EmployeeAuthController;
use App\Controllers\Public\LandingController;
use App\Core\Router;
use App\Middleware\GuestMiddleware;

/**
 * Pages for people who are NOT logged in. GuestMiddleware sends a logged-in user
 * to their own dashboard instead.
 */
return static function (Router $router): void {
    $router->group([GuestMiddleware::class], static function (Router $router): void {
        $router->get('/', LandingController::class, 'index');

        $router->get('/admin/login', AdminAuthController::class, 'showLogin');
        $router->post('/admin/login', AdminAuthController::class, 'login');

        $router->get('/employee/login', EmployeeAuthController::class, 'showLogin');
        $router->post('/employee/login', EmployeeAuthController::class, 'login');
    });
};