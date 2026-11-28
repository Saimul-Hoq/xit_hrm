<?php

declare(strict_types=1);

/**
 * Employee navigation bar. Links are added as their pages are built
 * (Attendance history: Step 28).
 *
 * @var App\Core\View $view
 * @var string|null   $userName
 */
?>
<nav class="navbar navbar-expand-md navbar-dark bg-dark">
    <div class="container">
        <a class="navbar-brand" href="<?= $view->url('/employee/dashboard') ?>"><?= $view->e($view->appName()) ?></a>

        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#employeeNav"
                aria-controls="employeeNav" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="employeeNav">
            <ul class="navbar-nav me-auto">
                <li class="nav-item">
                    <a class="nav-link" href="<?= $view->url('/employee/dashboard') ?>">Dashboard</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="<?= $view->url('/employee/profile') ?>">Profile</a>
                </li>
            </ul>

            <ul class="navbar-nav align-items-md-center">
                <?php if ($userName !== null): ?>
                    <li class="nav-item">
                        <span class="navbar-text me-md-3"><?= $view->e($userName) ?></span>
                    </li>
                <?php endif; ?>
                <li class="nav-item">
                    <a class="nav-link me-md-2" href="<?= $view->url('/employee/password') ?>">Change password</a>
                </li>
                <li class="nav-item">
                    <form method="post" action="<?= $view->url('/employee/logout') ?>" class="d-flex py-2 py-md-0">
                        <?= $view->csrfField() ?>
                        <button type="submit" class="btn btn-outline-light btn-sm">Log out</button>
                    </form>
                </li>
            </ul>
        </div>
    </div>
</nav>