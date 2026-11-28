<?php

declare(strict_types=1);

use App\Controllers\Employee\EmployeeDashboardController;
use App\Controllers\Public\EmployeeAuthController;
use App\Core\Router;
use App\Middleware\EmployeeMiddleware;

/**
 * Employee routes. Every route sits behind EmployeeMiddleware.
 *
 * Step 22 splits this into two groups:
 *   [EmployeeMiddleware]                              logout, profile completion
 *   [EmployeeMiddleware, ProfileCompleteMiddleware]   everything else (dashboard, ...)
 */
return static function (Router $router): void {
    $router->group([EmployeeMiddleware::class], static function (Router $router): void {
        $router->post('/employee/logout', EmployeeAuthController::class, 'logout');
        $router->get('/employee/dashboard', EmployeeDashboardController::class, 'index');
    });
};