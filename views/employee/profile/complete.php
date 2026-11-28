<?php

declare(strict_types=1);

/**
 * First-login profile completion. Passwords are never refilled after an error
 * (ErrorHandler excludes every field whose name contains "password" from old input),
 * and a browser can never refill a file input: the photo must be chosen again.
 * Photo and NID are optional here; the employee can add them later on the edit page.
 *
 * @var App\Core\View         $view
 * @var App\Entities\Employee $employee
 */

$errors  = $view->errors();
$invalid = static fn (string $field): string => isset($errors[$field]) ? ' is-invalid' : '';
?>
<div class="center-screen in-app">
    <div class="center-card wide">
        <form method="post" action="<?= $view->url('/employee/profile/complete') ?>" enctype="multipart/form-data"
              class="card shadow-sm" novalidate>
            <div class="card-body p-4">
                <h1 class="h4 mb-1">Complete your profile</h1>
                <p class="text-secondary mb-4">
                    Welcome, <?= $view->e($employee->getName()) ?>. Before you start, set your own password
                    and fill in your details.
                </p>

                <?= $view->csrfField() ?>

                <h2 class="h6 text-uppercase text-secondary mb-3">Your new password</h2>
                <div class="row g-3">
                    <div class="col-md-6">
                        <?= $view->partial('password-input', [
                            'id'           => 'new_password',
                            'name'         => 'new_password',
                            'label'        => 'New password',
                            'errors'       => $errors,
                            'autocomplete' => 'new-password',
                        ]) ?>
                        <div class="form-text">At least 8 characters, different from your temporary password.</div>
                    </div>
                    <div class="col-md-6">
                        <?= $view->partial('password-input', [
                            'id'           => 'new_password_confirmation',
                            'name'         => 'new_password_confirmation',
                            'label'        => 'Repeat new password',
                            'errors'       => $errors,
                            'autocomplete' => 'new-password',
                        ]) ?>
                    </div>
                </div>

                <h2 class="h6 text-uppercase text-secondary mt-4 mb-3">Personal details</h2>
                <div class="row g-3">
                    <div class="col-12">
                        <label for="photo" class="form-label">Photo <span class="text-secondary">(optional)</span></label>
                        <input id="photo" name="photo" type="file" accept="image/jpeg,image/png"
                               class="form-control<?= $invalid('photo') ?>">
                        <?= $view->fieldError($errors, 'photo') ?>
                        <div class="form-text">JPG or PNG, at most 2 MB. You can also add it later.</div>
                    </div>

                    <div class="col-md-6">
                        <label for="phone" class="form-label">Phone</label>
                        <input id="phone" name="phone" type="tel" maxlength="20" autocomplete="tel"
                               class="form-control<?= $invalid('phone') ?>" value="<?= $view->e($view->old('phone')) ?>">
                        <?= $view->fieldError($errors, 'phone') ?>
                    </div>

                    <div class="col-md-6">
                        <label for="second_phone" class="form-label">Second phone <span class="text-secondary">(optional)</span></label>
                        <input id="second_phone" name="second_phone" type="tel" maxlength="20" autocomplete="off"
                               class="form-control<?= $invalid('second_phone') ?>" value="<?= $view->e($view->old('second_phone')) ?>">
                        <?= $view->fieldError($errors, 'second_phone') ?>
                    </div>

                    <div class="col-md-6">
                        <label for="personal_email" class="form-label">Personal email</label>
                        <input id="personal_email" name="personal_email" type="email" maxlength="255" autocomplete="email"
                               class="form-control<?= $invalid('personal_email') ?>" value="<?= $view->e($view->old('personal_email')) ?>">
                        <?= $view->fieldError($errors, 'personal_email') ?>
                    </div>

                    <div class="col-md-6">
                        <label for="nid" class="form-label">NID number <span class="text-secondary">(optional)</span></label>
                        <input id="nid" name="nid" inputmode="numeric" maxlength="25" autocomplete="off"
                               class="form-control<?= $invalid('nid') ?>" value="<?= $view->e($view->old('nid')) ?>">
                        <?= $view->fieldError($errors, 'nid') ?>
                    </div>

                    <div class="col-md-6">
                        <label for="birth_date" class="form-label">Birth date</label>
                        <input id="birth_date" name="birth_date" type="date" autocomplete="bday"
                               class="form-control<?= $invalid('birth_date') ?>" value="<?= $view->e($view->old('birth_date')) ?>">
                        <?= $view->fieldError($errors, 'birth_date') ?>
                    </div>

                    <div class="col-12">
                        <label for="address" class="form-label">Address</label>
                        <textarea id="address" name="address" rows="2" maxlength="255" autocomplete="street-address"
                                  class="form-control<?= $invalid('address') ?>"><?= $view->e($view->old('address')) ?></textarea>
                        <?= $view->fieldError($errors, 'address') ?>
                    </div>
                </div>
            </div>

            <div class="card-footer bg-white d-flex justify-content-end p-3">
                <button type="submit" class="btn btn-primary">Save and continue</button>
            </div>
        </form>
    </div>
</div>