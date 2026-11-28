<?php

declare(strict_types=1);

/**
 * Admin login. One generic error ("The email or password is incorrect.") for every failure.
 *
 * @var App\Core\View $view
 */

$errors = $view->errors();
?>
<div class="center-screen">
    <div class="center-card login">
        <div class="card shadow-sm">
            <div class="card-body p-4 p-sm-5">
                <h1 class="h3 mb-4">Admin login</h1>

                <?php if (isset($errors['login'])): ?>
                    <div class="alert alert-danger py-2" role="alert"><?= $view->e($errors['login']) ?></div>
                <?php endif; ?>

                <form method="post" action="<?= $view->url('/admin/login') ?>" novalidate>
                    <?= $view->csrfField() ?>

                    <div class="mb-3">
                        <label for="email" class="form-label">Email</label>
                        <input id="email" name="email" type="email" maxlength="255" autocomplete="username" autofocus
                               class="form-control<?= isset($errors['email']) ? ' is-invalid' : '' ?>"
                               value="<?= $view->e($view->old('email')) ?>">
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

                    <div class="d-grid">
                        <button type="submit" class="btn btn-primary btn-lg">Log in</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>