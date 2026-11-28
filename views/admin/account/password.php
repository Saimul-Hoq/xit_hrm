<?php

declare(strict_types=1);

/** @var App\Core\View $view */

$errors = $view->errors();
?>
<div class="center-screen in-app">
    <div class="center-card">
        <div class="card shadow-sm">
            <div class="card-body p-4">
                <h1 class="h4 mb-4">Change password</h1>

                <form method="post" action="<?= $view->url('/admin/account/password') ?>" novalidate>
                    <?= $view->csrfField() ?>

                    <div class="mb-3">
                        <?= $view->partial('password-input', [
                            'id'           => 'current_password',
                            'name'         => 'current_password',
                            'label'        => 'Current password',
                            'errors'       => $errors,
                            'autocomplete' => 'current-password',
                        ]) ?>
                    </div>

                    <div class="mb-3">
                        <?= $view->partial('password-input', [
                            'id'           => 'new_password',
                            'name'         => 'new_password',
                            'label'        => 'New password',
                            'errors'       => $errors,
                            'autocomplete' => 'new-password',
                        ]) ?>
                        <div class="form-text">At least 8 characters.</div>
                    </div>

                    <div class="mb-4">
                        <?= $view->partial('password-input', [
                            'id'           => 'new_password_confirmation',
                            'name'         => 'new_password_confirmation',
                            'label'        => 'Repeat new password',
                            'errors'       => $errors,
                            'autocomplete' => 'new-password',
                        ]) ?>
                    </div>

                    <div class="d-grid gap-3">
                        <button type="submit" class="btn btn-primary">Change password</button>
                        <a href="<?= $view->url('/admin/dashboard') ?>" class="btn btn-outline-secondary">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>