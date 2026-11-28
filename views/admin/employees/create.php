<?php

declare(strict_types=1);

/**
 * @var App\Core\View                 $view
 * @var list<App\Entities\Department> $departments
 * @var string                        $suggestedEmployeeId
 * @var string                        $today               YYYY-MM-DD
 */

$errors              = $view->errors();
$selectedDepartments = $view->oldList('departments');
$status              = $view->old('status', 'active');
$invalid             = static fn (string $field): string => isset($errors[$field]) ? ' is-invalid' : '';
?>
<div class="center-screen in-app">
    <div class="center-card wide">
        <form method="post" action="<?= $view->url('/admin/employees/create') ?>" class="card shadow-sm" novalidate>
            <div class="card-body p-4">
                <h1 class="h4 mb-4">Add employee</h1>

                <?= $view->csrfField() ?>

                <div class="row g-3">
                    <div class="col-md-4">
                        <label for="employee_id" class="form-label">Employee ID</label>
                        <input id="employee_id" name="employee_id" maxlength="20" autocomplete="off"
                               class="form-control<?= $invalid('employee_id') ?>"
                               value="<?= $view->e($view->old('employee_id', $suggestedEmployeeId)) ?>">
                        <?= $view->fieldError($errors, 'employee_id') ?>
                    </div>

                    <div class="col-md-8">
                        <label for="name" class="form-label">Name</label>
                        <input id="name" name="name" maxlength="100" autocomplete="off"
                               class="form-control<?= $invalid('name') ?>"
                               value="<?= $view->e($view->old('name')) ?>">
                        <?= $view->fieldError($errors, 'name') ?>
                    </div>

                    <div class="col-md-6">
                        <label for="designation" class="form-label">Designation</label>
                        <input id="designation" name="designation" maxlength="100" autocomplete="off"
                               class="form-control<?= $invalid('designation') ?>"
                               value="<?= $view->e($view->old('designation')) ?>">
                        <?= $view->fieldError($errors, 'designation') ?>
                    </div>

                    <div class="col-md-6">
                        <label for="xit_email" class="form-label">Official email</label>
                        <input id="xit_email" name="xit_email" type="email" maxlength="255" autocomplete="off"
                               class="form-control<?= $invalid('xit_email') ?>"
                               value="<?= $view->e($view->old('xit_email')) ?>">
                        <?= $view->fieldError($errors, 'xit_email') ?>
                    </div>

                    <div class="col-md-6">
                        <label for="joining_date" class="form-label">Joining date</label>
                        <input id="joining_date" name="joining_date" type="date"
                               class="form-control<?= $invalid('joining_date') ?>"
                               value="<?= $view->e($view->old('joining_date', $today)) ?>">
                        <?= $view->fieldError($errors, 'joining_date') ?>
                    </div>

                    <div class="col-md-6">
                        <span class="form-label d-block">Status</span>
                        <div class="pt-1">
                            <?php foreach (['active' => 'Active', 'inactive' => 'Inactive'] as $value => $label): ?>
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input<?= $invalid('status') ?>" type="radio" name="status"
                                           id="status_<?= $view->e($value) ?>" value="<?= $view->e($value) ?>"
                                           <?= $status === $value ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="status_<?= $view->e($value) ?>"><?= $view->e($label) ?></label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <?= $view->fieldError($errors, 'status') ?>
                    </div>

                    <div class="col-12">
                        <span class="form-label d-block">Departments</span>
                        <?php foreach ($departments as $department): ?>
                            <?php $checkboxId = 'department_' . $department->getId(); ?>
                            <div class="form-check form-check-inline">
                                <input class="form-check-input<?= $invalid('departments') ?>" type="checkbox"
                                       name="departments[]" id="<?= $view->e($checkboxId) ?>"
                                       value="<?= $view->e($department->getId()) ?>"
                                       <?= in_array((string) $department->getId(), $selectedDepartments, true) ? 'checked' : '' ?>>
                                <label class="form-check-label" for="<?= $view->e($checkboxId) ?>"><?= $view->e($department->getName()) ?></label>
                            </div>
                        <?php endforeach; ?>
                        <?= $view->fieldError($errors, 'departments') ?>
                    </div>

                    <div class="col-md-6">
                        <label for="shift_hours" class="form-label">Shift duration</label>
                        <div class="row g-2">
                            <div class="col-6">
                                <div class="input-group">
                                    <input id="shift_hours" name="shift_hours" type="number" min="0" max="23"
                                           class="form-control<?= $invalid('shift_hours') . $invalid('shift') ?>"
                                           value="<?= $view->e($view->old('shift_hours', '8')) ?>">
                                    <span class="input-group-text">hours</span>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="input-group">
                                    <input id="shift_minutes" name="shift_minutes" type="number" min="0" max="59"
                                           class="form-control<?= $invalid('shift_minutes') . $invalid('shift') ?>"
                                           value="<?= $view->e($view->old('shift_minutes', '0')) ?>">
                                    <span class="input-group-text">min</span>
                                </div>
                            </div>
                        </div>
                        <?= $view->fieldError($errors, 'shift_hours') ?>
                        <?= $view->fieldError($errors, 'shift_minutes') ?>
                        <?= $view->fieldError($errors, 'shift') ?>
                    </div>

                    <div class="col-md-6">
                        <?= $view->partial('password-input', [
                            'id'           => 'temporary_password',
                            'name'         => 'temporary_password',
                            'label'        => 'Temporary password',
                            'errors'       => $errors,
                            'autocomplete' => 'new-password',
                        ]) ?>
                        <div class="form-text">At least 8 characters. The employee must change it at first login.</div>
                    </div>
                </div>
            </div>

            <div class="card-footer bg-white d-flex justify-content-end gap-2 p-3">
                <a href="<?= $view->url('/admin/dashboard') ?>" class="btn btn-outline-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary">Create employee</button>
            </div>
        </form>
    </div>
</div>