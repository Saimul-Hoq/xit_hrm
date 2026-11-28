<?php

declare(strict_types=1);

/**
 * Front controller: EVERY request that is not a real file enters here (see public/.htaccess).
 *
 *   1. bootstrap (startup checks, autoloader, config, logging, global error handling)
 *   2. HTTPS behind a proxy (InfinityFree)
 *   3. security headers
 *   4. core objects  ← this file is the ONLY place where objects are created and wired
 *   5. lazy factories for controllers / middleware / services / repositories
 *   6. router: load routes, dispatch, inside ErrorHandler's safety net
 */

use App\Controllers\Admin\AdminAccountController;
use App\Controllers\Admin\AdminAttendanceController;
use App\Controllers\Admin\AdminAuthController;
use App\Controllers\Admin\AdminDashboardController;
use App\Controllers\Admin\AdminEmployeeController;
use App\Controllers\Employee\AttendanceController;
use App\Controllers\Employee\EmployeeDashboardController;
use App\Controllers\Employee\PasswordController;
use App\Controllers\Employee\PhotoController;
use App\Controllers\Employee\ProfileController;
use App\Controllers\Public\EmployeeAuthController;
use App\Controllers\Public\LandingController;
use App\Core\Clock;
use App\Core\Config;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\ErrorHandler;
use App\Core\Request;
use App\Core\Router;
use App\Core\Session;
use App\Core\Url;
use App\Core\View;
use App\Middleware\AdminMiddleware;
use App\Middleware\EmployeeMiddleware;
use App\Middleware\GuestMiddleware;
use App\Middleware\ProfileCompleteMiddleware;
use App\Repositories\AdminRepository;
use App\Repositories\AttendanceRepository;
use App\Repositories\BreakRepository;
use App\Repositories\DepartmentRepository;
use App\Repositories\EmployeeRepository;
use App\Services\AdminAccountService;
use App\Services\AttendanceService;
use App\Services\AuthService;
use App\Services\EmployeeService;
use App\Services\FileUploadService;
use App\Services\ProfileService;
use App\Services\WorkTimeCalculator;
use App\Validators\AttendanceEditValidator;
use App\Validators\EmployeeCreateValidator;
use App\Validators\LoginValidator;
use App\Validators\PasswordChangeValidator;
use App\Validators\ProfileValidator;

$projectRoot = dirname(__DIR__);

/** @var Config $config */
$config = require $projectRoot . '/bootstrap.php';

// ---------------------------------------------------------------- 2. HTTPS behind a proxy
// InfinityFree ends HTTPS at its proxy, so PHP itself sees plain HTTP. With TRUST_PROXY_HTTPS=true
// the proxy's X-Forwarded-Proto header decides, so the session cookie gets "Secure" and HSTS is sent.
// (A client faking the header over plain HTTP only breaks its own cookie: browsers ignore Secure
// cookies and HSTS received over HTTP.)
if ($config->get('app.trust_proxy_https')
    && strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') {
    $_SERVER['HTTPS'] = 'on';
}

// ---------------------------------------------------------------- 3. security headers
header_remove('X-Powered-By');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
header('Cache-Control: no-store');

// ---------------------------------------------------------------- 4. core objects
$clock   = new Clock($config->get('app.timezone'));
$url     = new Url($config->get('app.base_path'));
$request = Request::fromGlobals($url->basePath());

// HSTS: browsers that saw this over HTTPS refuse plain HTTP for 30 days (production only, never locally).
if ($request->isHttps() && $config->get('app.env') === 'production') {
    header('Strict-Transport-Security: max-age=2592000');
}

$session = new Session(
    $config->get('app.session.name'),
    $request->isHttps(),
    $url->basePath(),
    $config->get('app.session.idle_minutes') * 60,
    $config->get('app.session.lifetime_minutes') * 60,
);
$csrf    = new Csrf($session);
$view    = new View($projectRoot . '/views', $url, $csrf, $session, $config->get('app.name'));

// Lazy: no connection is opened unless a repository actually runs a query.
$database = new Database(
    host:     $config->get('database.host'),
    port:     $config->get('database.port'),
    name:     $config->get('database.name'),
    user:     $config->get('database.user'),
    password: $config->get('database.password'),
    charset:  $config->get('database.charset'),
    clock:    $clock,
);

// Created before the output buffer, so it only ever discards buffers opened after it.
$errorHandler = new ErrorHandler($view, $session, $url, $config->get('app.debug'));

// ---------------------------------------------------------------- 5. lazy factories
/**
 * Class name => how to build it. A factory receives $resolve to ask for other objects.
 * Nothing here is built until a matched route needs it, and each is built at most once per request.
 *
 * @var array<string, Closure(Closure): object> $factories
 */
$factories = [
    // Repositories
    AdminRepository::class      => static fn (Closure $resolve): object => new AdminRepository($database, $clock),
    EmployeeRepository::class   => static fn (Closure $resolve): object => new EmployeeRepository($database, $clock),
    DepartmentRepository::class => static fn (Closure $resolve): object => new DepartmentRepository($database),
    AttendanceRepository::class => static fn (Closure $resolve): object => new AttendanceRepository($database, $clock),
    BreakRepository::class      => static fn (Closure $resolve): object => new BreakRepository($database, $clock),

    // Services
    AuthService::class => static fn (Closure $resolve): object => new AuthService(
        $resolve(AdminRepository::class),
        $resolve(EmployeeRepository::class),
        $session,
        $csrf,
    ),
    AdminAccountService::class => static fn (Closure $resolve): object => new AdminAccountService(
        $resolve(AdminRepository::class),
        $resolve(AuthService::class),
    ),
    EmployeeService::class => static fn (Closure $resolve): object => new EmployeeService(
        $resolve(EmployeeRepository::class),
        $resolve(DepartmentRepository::class),
        $database,
    ),
    FileUploadService::class => static fn (Closure $resolve): object => new FileUploadService(
        $projectRoot . '/storage/uploads/photos',
        $config->get('app.upload.max_bytes'),
    ),
    ProfileService::class => static fn (Closure $resolve): object => new ProfileService(
        $resolve(EmployeeRepository::class),
        $resolve(DepartmentRepository::class),
        $resolve(FileUploadService::class),
        $resolve(AuthService::class),
        $clock,
    ),
    WorkTimeCalculator::class => static fn (Closure $resolve): object => new WorkTimeCalculator(),
    AttendanceService::class  => static fn (Closure $resolve): object => new AttendanceService(
        $resolve(AttendanceRepository::class),
        $resolve(BreakRepository::class),
        $resolve(EmployeeRepository::class),
        $resolve(WorkTimeCalculator::class),
        $database,
        $clock,
    ),

    // Validators
    LoginValidator::class          => static fn (Closure $resolve): object => new LoginValidator(),
    PasswordChangeValidator::class => static fn (Closure $resolve): object => new PasswordChangeValidator(),
    EmployeeCreateValidator::class => static fn (Closure $resolve): object => new EmployeeCreateValidator(),
    ProfileValidator::class        => static fn (Closure $resolve): object => new ProfileValidator(),
    AttendanceEditValidator::class => static fn (Closure $resolve): object => new AttendanceEditValidator(),

    // Middleware
    GuestMiddleware::class           => static fn (Closure $resolve): object => new GuestMiddleware($resolve(AuthService::class)),
    AdminMiddleware::class           => static fn (Closure $resolve): object => new AdminMiddleware($resolve(AuthService::class)),
    EmployeeMiddleware::class        => static fn (Closure $resolve): object => new EmployeeMiddleware($resolve(AuthService::class)),
    ProfileCompleteMiddleware::class => static fn (Closure $resolve): object => new ProfileCompleteMiddleware($resolve(AuthService::class)),

    // Controllers: public
    LandingController::class => static fn (Closure $resolve): object => new LandingController(
        $resolve(AuthService::class),
        $view,
    ),
    EmployeeAuthController::class => static fn (Closure $resolve): object => new EmployeeAuthController(
        $resolve(AuthService::class),
        $resolve(LoginValidator::class),
        $view,
        $csrf,
        $session,
        $url,
    ),

    // Controllers: admin
    AdminAuthController::class => static fn (Closure $resolve): object => new AdminAuthController(
        $resolve(AuthService::class),
        $resolve(LoginValidator::class),
        $view,
        $csrf,
        $session,
        $url,
    ),
    AdminDashboardController::class => static fn (Closure $resolve): object => new AdminDashboardController(
        $resolve(AuthService::class),
        $resolve(EmployeeService::class),
        $view,
    ),
    AdminAccountController::class => static fn (Closure $resolve): object => new AdminAccountController(
        $resolve(AuthService::class),
        $resolve(AdminAccountService::class),
        $resolve(PasswordChangeValidator::class),
        $view,
        $csrf,
        $session,
        $url,
    ),
    AdminEmployeeController::class => static fn (Closure $resolve): object => new AdminEmployeeController(
        $resolve(AuthService::class),
        $resolve(EmployeeService::class),
        $resolve(EmployeeCreateValidator::class),
        $view,
        $csrf,
        $session,
        $url,
        $clock,
    ),
    AdminAttendanceController::class => static fn (Closure $resolve): object => new AdminAttendanceController(
        $resolve(AuthService::class),
        $resolve(AttendanceService::class),
        $resolve(EmployeeService::class),
        $resolve(AttendanceEditValidator::class),
        $view,
        $csrf,
        $session,
        $url,
        $clock,
    ),

    // Controllers: employee
    EmployeeDashboardController::class => static fn (Closure $resolve): object => new EmployeeDashboardController(
        $resolve(AuthService::class),
        $resolve(AttendanceService::class),
        $view,
        $config->get('app.timezone'),
    ),
    AttendanceController::class => static fn (Closure $resolve): object => new AttendanceController(
        $resolve(AuthService::class),
        $resolve(AttendanceService::class),
        $view,
        $csrf,
        $session,
        $url,
    ),
    ProfileController::class => static fn (Closure $resolve): object => new ProfileController(
        $resolve(AuthService::class),
        $resolve(ProfileService::class),
        $resolve(ProfileValidator::class),
        $view,
        $csrf,
        $session,
        $url,
    ),
    PhotoController::class => static fn (Closure $resolve): object => new PhotoController(
        $resolve(AuthService::class),
        $resolve(EmployeeService::class),
        $resolve(FileUploadService::class),
    ),
    PasswordController::class => static fn (Closure $resolve): object => new PasswordController(
        $resolve(AuthService::class),
        $resolve(ProfileService::class),
        $resolve(PasswordChangeValidator::class),
        $view,
        $csrf,
        $session,
        $url,
    ),
];

/** @var array<string, object> $instances Objects already built during this request. */
$instances = [];

$resolve = static function (string $class) use (&$resolve, &$factories, &$instances): object {
    if (isset($instances[$class])) {
        return $instances[$class];
    }

    if (!isset($factories[$class])) {
        throw new LogicException("No factory registered for {$class}.");
    }

    return $instances[$class] = $factories[$class]($resolve);
};

// ---------------------------------------------------------------- 6. dispatch
ob_start(); // Output stays undecided until the end, so an error can still replace it.

try {
    $session->start();

    $router = new Router(
        $resolve,
        $url,
        static fn (Request $request) => $errorHandler->notFound(),
        static fn (Request $request, array $allowed) => $errorHandler->methodNotAllowed(),
    );

    foreach (['public', 'admin', 'employee'] as $routeFile) {
        $router->loadRoutes($projectRoot . "/routes/{$routeFile}.php");
    }

    $router->dispatch($request);
} catch (Throwable $exception) {
    $errorHandler->handle($exception, $request);
}

while (ob_get_level() > 0) {
    ob_end_flush();
}