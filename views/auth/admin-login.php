<?php

declare(strict_types=1);

/** @var App\Core\View $view */

$errors = $view->errors();
?>
<div class="center-screen">
    <div class="center-card">
        <div class="card shadow-sm">
            <div class="card-body p-4">
                <h1 class="h4 mb-1">Admin login</h1>
                <p class="text-muted small mb-4"><?= $view->e($view->appName()) ?></p>

                <?php if (isset($errors['login'])): ?>
                    <div class="alert alert-danger" role="alert"><?= $view->e($errors['login']) ?></div>
                <?php endif; ?>

                <form method="post" action="<?= $view->url('/admin/login') ?>" novalidate>
                    <?= $view->csrfField() ?>

                    <div class="mb-3">
                        <label for="email" class="form-label">Email</label>
                        <input type="email" id="email" name="email"
                               class="form-control<?= isset($errors['email']) ? ' is-invalid' : '' ?>"
                               value="<?= $view->e($view->old('email')) ?>"
                               autocomplete="username" autofocus>
                        <?= $view->fieldError($errors, 'email') ?>
                    </div>

                    <div class="mb-4">
                        <?= $view->partial('password-input', [
                            'id'           => 'password',
                            'name'         => 'password',
                            'label'        => 'Password',
                            'errors'       => $errors,
                            'autocomplete' => 'current-password',
                        ]) ?>
                    </div>

                    <button type="submit" class="btn btn-primary w-100">Log in</button>
                </form>
            </div>
        </div>
    </div>
</div>