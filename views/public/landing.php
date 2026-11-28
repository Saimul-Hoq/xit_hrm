<?php

declare(strict_types=1);

/**
 * Who is logging in? Only name + designation are shown (the brief), plus a name search.
 * Deliberately NO mention of the admin area: admins open /admin/login directly.
 *
 * @var App\Core\View               $view
 * @var string                      $search
 * @var list<App\Entities\Employee> $employees
 */
?>
<div class="center-screen">
    <div class="center-card wide">
        <div class="card shadow-sm">
            <div class="card-body p-4">
                <h1 class="h4 mb-1"><?= $view->e($view->appName()) ?></h1>
                <p class="text-secondary mb-3">Choose your name to log in.</p>

                <form method="get" action="<?= $view->url('/') ?>" class="d-flex gap-2" role="search">
                    <label for="q" class="visually-hidden">Search by name</label>
                    <input id="q" name="q" type="search" class="form-control" maxlength="100"
                           placeholder="Search by name" value="<?= $view->e($search) ?>">
                    <button type="submit" class="btn btn-primary">Search</button>
                </form>
            </div>

            <?php if ($employees === []): ?>
                <div class="card-body border-top text-center text-secondary py-5">
                    <?php if ($search !== ''): ?>
                        Nobody matches "<?= $view->e($search) ?>". <a href="<?= $view->url('/') ?>">Show everyone</a>.
                    <?php else: ?>
                        No employees yet.
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="list-group list-group-flush border-top">
                    <?php foreach ($employees as $employee): ?>
                        <a href="<?= $view->url('/employee/login', ['employee' => $employee->getEmployeeId()]) ?>"
                           class="list-group-item list-group-item-action px-4 py-3">
                            <div class="fw-semibold"><?= $view->e($employee->getName()) ?></div>
                            <div class="small text-secondary"><?= $view->e($employee->getDesignation()) ?></div>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>