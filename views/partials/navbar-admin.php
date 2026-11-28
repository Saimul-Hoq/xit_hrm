<?php

declare(strict_types=1);

/**
 * Admin navigation bar.
 *
 * Logout is a POST form with a CSRF token: a GET link could be triggered by
 * prefetching or by another site.
 *
 * @var App\Core\View $view
 * @var string|null   $userName
 */
?>
<nav class="navbar navbar-expand-md navbar-dark bg-dark">
    <div class="container">
        <a class="navbar-brand" href="<?= $view->url('/admin/dashboard') ?>"><?= $view->e($view->appName()) ?> · Admin</a>

        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#adminNav"
                aria-controls="adminNav" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="adminNav">
            <ul class="navbar-nav me-auto">
                <li class="nav-item">
                    <a class="nav-link" href="<?= $view->url('/admin/dashboard') ?>">Employees</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="<?= $view->url('/admin/employees/create') ?>">Add employee</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="<?= $view->url('/admin/attendance') ?>">Attendance</a>
                </li>
            </ul>

            <ul class="navbar-nav align-items-md-center">
                <?php if ($userName !== null): ?>
                    <li class="nav-item">
                        <span class="navbar-text me-md-3"><?= $view->e($userName) ?></span>
                    </li>
                <?php endif; ?>
                <li class="nav-item">
                    <a class="nav-link me-md-2" href="<?= $view->url('/admin/account/password') ?>">Change password</a>
                </li>
                <li class="nav-item">
                    <form method="post" action="<?= $view->url('/admin/logout') ?>" class="d-flex py-2 py-md-0">
                        <?= $view->csrfField() ?>
                        <button type="submit" class="btn btn-outline-light btn-sm">Log out</button>
                    </form>
                </li>
            </ul>
        </div>
    </div>
</nav>