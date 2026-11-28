<?php

declare(strict_types=1);

/**
 * Shown ONCE right after creating an employee. A refresh redirects to the dashboard.
 *
 * @var App\Core\View $view
 * @var array{employeeId: string, name: string, xitEmail: string, temporaryPassword: string} $credentials
 */
?>
<div class="center-screen in-app">
    <div class="center-card">
        <div class="card shadow-sm">
            <div class="card-body p-4">
                <h1 class="h4 mb-3">Login details</h1>

                <div class="alert alert-warning small" role="alert">
                    Hand these details to the employee <strong>now</strong>. The temporary password
                    is shown only once and cannot be viewed again. The employee must change it at first login.
                </div>

                <dl class="row mb-4">
                    <dt class="col-5">Employee ID</dt>
                    <dd class="col-7"><?= $view->e($credentials['employeeId']) ?></dd>

                    <dt class="col-5">Name</dt>
                    <dd class="col-7"><?= $view->e($credentials['name']) ?></dd>

                    <dt class="col-5">Official email</dt>
                    <dd class="col-7 text-break"><?= $view->e($credentials['xitEmail']) ?></dd>

                    <dt class="col-5">Temporary password</dt>
                    <dd class="col-7"><code class="fs-6 text-break"><?= $view->e($credentials['temporaryPassword']) ?></code></dd>
                </dl>

                <div class="d-grid gap-2">
                    <a href="<?= $view->url('/admin/employees/create') ?>" class="btn btn-primary">Add another employee</a>
                    <a href="<?= $view->url('/admin/dashboard') ?>" class="btn btn-outline-secondary">Go to dashboard</a>
                </div>
            </div>
        </div>
    </div>
</div>