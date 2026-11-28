<?php

declare(strict_types=1);

use App\Controllers\Admin\AdminAccountController;
use App\Controllers\Admin\AdminAttendanceController;
use App\Controllers\Admin\AdminAuthController;
use App\Controllers\Admin\AdminDashboardController;
use App\Controllers\Admin\AdminEmployeeController;
use App\Controllers\Employee\PhotoController;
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

        $router->get('/admin/employees/create', AdminEmployeeController::class, 'create');
        $router->post('/admin/employees/create', AdminEmployeeController::class, 'store');
        $router->get('/admin/employees/credentials', AdminEmployeeController::class, 'credentials');

        $router->get('/admin/employees/show', AdminEmployeeController::class, 'show');
        $router->get('/admin/employees/edit', AdminEmployeeController::class, 'edit');
        $router->post('/admin/employees/edit', AdminEmployeeController::class, 'update');
        $router->post('/admin/employees/status', AdminEmployeeController::class, 'changeStatus');
        $router->post('/admin/employees/delete', AdminEmployeeController::class, 'destroy');
        $router->get('/admin/employees/photo', PhotoController::class, 'forAdmin');

        $router->get('/admin/attendance', AdminAttendanceController::class, 'index');
        $router->get('/admin/attendance/history', AdminAttendanceController::class, 'history');
        $router->get('/admin/attendance/edit', AdminAttendanceController::class, 'edit');
        $router->post('/admin/attendance/edit', AdminAttendanceController::class, 'update');
        $router->get('/admin/attendance/create', AdminAttendanceController::class, 'create');
        $router->post('/admin/attendance/create', AdminAttendanceController::class, 'store');
    });
};