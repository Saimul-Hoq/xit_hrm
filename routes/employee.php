<?php

declare(strict_types=1);

use App\Controllers\Employee\AttendanceController;
use App\Controllers\Employee\EmployeeDashboardController;
use App\Controllers\Employee\PasswordController;
use App\Controllers\Employee\PhotoController;
use App\Controllers\Employee\ProfileController;
use App\Controllers\Public\EmployeeAuthController;
use App\Core\Router;
use App\Middleware\EmployeeMiddleware;
use App\Middleware\ProfileCompleteMiddleware;

/**
 * Employee routes, in two groups:
 *
 *   [EmployeeMiddleware]                              reachable BEFORE the profile is complete
 *   [EmployeeMiddleware, ProfileCompleteMiddleware]   everything else: EVERY new employee page goes here
 */
return static function (Router $router): void {
    $router->group([EmployeeMiddleware::class], static function (Router $router): void {
        $router->post('/employee/logout', EmployeeAuthController::class, 'logout');

        $router->get('/employee/profile/complete', ProfileController::class, 'showComplete');
        $router->post('/employee/profile/complete', ProfileController::class, 'complete');

        $router->group([ProfileCompleteMiddleware::class], static function (Router $router): void {
            $router->get('/employee/dashboard', EmployeeDashboardController::class, 'index');

            $router->post('/employee/attendance/start', AttendanceController::class, 'start');
            $router->post('/employee/attendance/break', AttendanceController::class, 'startBreak');
            $router->post('/employee/attendance/resume', AttendanceController::class, 'resume');
            $router->post('/employee/attendance/end', AttendanceController::class, 'end');
            $router->get('/employee/attendance/history', AttendanceController::class, 'history');

            $router->get('/employee/profile', ProfileController::class, 'show');
            $router->get('/employee/profile/edit', ProfileController::class, 'edit');
            $router->post('/employee/profile/edit', ProfileController::class, 'update');
            $router->post('/employee/profile/photo/remove', ProfileController::class, 'removePhoto');

            $router->get('/employee/photo', PhotoController::class, 'own');

            $router->get('/employee/password', PasswordController::class, 'show');
            $router->post('/employee/password', PasswordController::class, 'change');
        });
    });
};