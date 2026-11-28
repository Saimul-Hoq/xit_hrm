<?php

declare(strict_types=1);

/**
 * Personal login page, reached from the landing list (?employee=XIT-001).
 * Shows name + official email; the code travels as a hidden field.
 *
 * @var App\Core\View         $view
 * @var App\Entities\Employee $employee
 */

$errors = $view->errors();
$error  = $errors['login'] ?? $errors['employee_id'] ?? null;
?>
<div class="center-screen">
    <div class="center-card login">
        <div class="card shadow-sm">
            <div class="card-body p-4 p-sm-5">
                <h1 class="h3 mb-1"><?= $view->e($employee->getName()) ?></h1>
                <p class="text-secondary text-break mb-4"><?= $view->e($employee->getXitEmail()) ?></p>

                <?php if ($error !== null): ?>
                    <div class="alert alert-danger py-2" role="alert"><?= $view->e($error) ?></div>
                <?php endif; ?>

                <form method="post" action="<?= $view->url('/employee/login') ?>" novalidate>
                    <?= $view->csrfField() ?>
                    <input type="hidden" name="employee_id" value="<?= $view->e($employee->getEmployeeId()) ?>">

                    <div class="mb-4">
                        <?= $view->partial('password-input', [
                            'id'           => 'password',
                            'name'         => 'password',
                            'label'        => 'Password',
                            'errors'       => $errors,
                            'autocomplete' => 'current-password',
                        ]) ?>
                    </div>

                    <div class="d-grid">
                        <button type="submit" class="btn btn-primary btn-lg">Log in</button>
                    </div>
                </form>

                <div class="d-flex flex-column align-items-center gap-1 small mt-3">
                    <a href="<?= $view->url('/') ?>">Not you? Back to the list</a>
                    <span class="text-secondary">Forgot password? Ask the admin.</span>
                </div>
            </div>
        </div>
    </div>
</div>