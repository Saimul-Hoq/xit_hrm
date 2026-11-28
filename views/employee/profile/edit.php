<?php

declare(strict_types=1);

/**
 * Category B only. After a failed save every field shows what was TYPED; otherwise the stored values.
 * The hidden "form" field is part of every submission, so its presence in old input marks a resubmission.
 *
 * "Remove photo" belongs to a SEPARATE form (forms cannot be nested): the button sits next to the
 * photo but uses form="remove-photo-form" to submit the small form placed after the edit form.
 *
 * @var App\Core\View         $view
 * @var App\Entities\Employee $employee
 */

$errors      = $view->errors();
$invalid     = static fn (string $field): string => isset($errors[$field]) ? ' is-invalid' : '';
$resubmitted = $view->old('form') !== '';
$value       = static fn (string $field, ?string $stored): string => $resubmitted ? $view->old($field) : (string) $stored;
$hasPhoto    = $employee->getPhotoPath() !== null;
$photo       = $hasPhoto ? $view->url('/employee/photo') : $view->asset('img/default-avatar.png');
?>
<div class="center-screen in-app">
    <div class="center-card wide">
        <form method="post" action="<?= $view->url('/employee/profile/edit') ?>" enctype="multipart/form-data"
              class="card shadow-sm" novalidate>
            <div class="card-body p-4">
                <h1 class="h4 mb-4">Edit personal details</h1>

                <?= $view->csrfField() ?>
                <input type="hidden" name="form" value="profile">

                <div class="row g-3">
                    <div class="col-12">
                        <span class="form-label d-block">Photo <span class="text-secondary">(optional)</span></span>
                        <div class="d-flex align-items-center gap-3">
                            <img src="<?= $photo ?>" alt="<?= $hasPhoto ? 'Your current photo' : 'No photo yet' ?>" class="profile-photo">
                            <div class="flex-grow-1">
                                <label for="photo" class="visually-hidden"><?= $hasPhoto ? 'Replace photo' : 'Add a photo' ?></label>
                                <input id="photo" name="photo" type="file" accept="image/jpeg,image/png"
                                       class="form-control<?= $invalid('photo') ?>">
                                <?= $view->fieldError($errors, 'photo') ?>
                                <div class="form-text">
                                    JPG or PNG, at most 2 MB<?= $hasPhoto ? ', to replace the current photo.' : '.' ?>
                                </div>
                                <?php if ($hasPhoto): ?>
                                    <button type="submit" form="remove-photo-form" class="btn btn-sm btn-outline-danger mt-2">
                                        Remove photo
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label for="phone" class="form-label">Phone</label>
                        <input id="phone" name="phone" type="tel" maxlength="20" autocomplete="tel"
                               class="form-control<?= $invalid('phone') ?>" value="<?= $view->e($value('phone', $employee->getPhone())) ?>">
                        <?= $view->fieldError($errors, 'phone') ?>
                    </div>

                    <div class="col-md-6">
                        <label for="second_phone" class="form-label">Second phone <span class="text-secondary">(optional)</span></label>
                        <input id="second_phone" name="second_phone" type="tel" maxlength="20" autocomplete="off"
                               class="form-control<?= $invalid('second_phone') ?>" value="<?= $view->e($value('second_phone', $employee->getSecondPhone())) ?>">
                        <?= $view->fieldError($errors, 'second_phone') ?>
                    </div>

                    <div class="col-md-6">
                        <label for="personal_email" class="form-label">Personal email</label>
                        <input id="personal_email" name="personal_email" type="email" maxlength="255" autocomplete="email"
                               class="form-control<?= $invalid('personal_email') ?>" value="<?= $view->e($value('personal_email', $employee->getPersonalEmail())) ?>">
                        <?= $view->fieldError($errors, 'personal_email') ?>
                    </div>

                    <div class="col-md-6">
                        <label for="nid" class="form-label">NID number <span class="text-secondary">(optional)</span></label>
                        <input id="nid" name="nid" inputmode="numeric" maxlength="25" autocomplete="off"
                               class="form-control<?= $invalid('nid') ?>" value="<?= $view->e($value('nid', $employee->getNid())) ?>">
                        <?= $view->fieldError($errors, 'nid') ?>
                    </div>

                    <div class="col-md-6">
                        <label for="birth_date" class="form-label">Birth date</label>
                        <input id="birth_date" name="birth_date" type="date" autocomplete="bday"
                               class="form-control<?= $invalid('birth_date') ?>"
                               value="<?= $view->e($value('birth_date', $employee->getBirthDate()?->format('Y-m-d'))) ?>">
                        <?= $view->fieldError($errors, 'birth_date') ?>
                    </div>

                    <div class="col-12">
                        <label for="address" class="form-label">Address</label>
                        <textarea id="address" name="address" rows="2" maxlength="255" autocomplete="street-address"
                                  class="form-control<?= $invalid('address') ?>"><?= $view->e($value('address', $employee->getAddress())) ?></textarea>
                        <?= $view->fieldError($errors, 'address') ?>
                    </div>
                </div>
            </div>

            <div class="card-footer bg-white d-flex justify-content-end gap-2 p-3">
                <a href="<?= $view->url('/employee/profile') ?>" class="btn btn-outline-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary">Save changes</button>
            </div>
        </form>

        <?php if ($hasPhoto): ?>
            <form id="remove-photo-form" method="post" action="<?= $view->url('/employee/profile/photo/remove') ?>"
                  data-confirm="Remove your profile photo? A placeholder will be shown instead.">
                <?= $view->csrfField() ?>
            </form>
        <?php endif; ?>
    </div>
</div>