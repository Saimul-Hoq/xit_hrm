<?php

declare(strict_types=1);

use App\Core\DurationFormatter;

/**
 * @var App\Core\View                 $view
 * @var App\Entities\Employee         $employee
 * @var list<App\Entities\Department> $departments           all, for the checkboxes
 * @var list<int>                     $currentDepartmentIds  the stored ones
 */

$errors  = $view->errors();
$invalid = static fn (string $field): string => isset($errors[$field]) ? ' is-invalid' : '';

// After a failed save, show what was TYPED (old input) for every field; otherwise the stored values.
// The hidden "id" is part of every submission, so its presence in old input marks a resubmission.
$resubmitted = $view->old('id') !== '';
$shift       = DurationFormatter::split($employee->getShiftDurationMinutes());
$value       = static fn (string $field, string $stored): string => $resubmitted ? $view->old($field) : $stored;
$selected    = $resubmitted
    ? $view->oldList('departments')
    : array_map('strval', $currentDepartmentIds);
?>
<div class="center-screen in-app">
    <div class="center-card wide">
        <form method="post" action="<?= $view->url('/admin/employees/edit') ?>" class="card shadow-sm" novalidate>
            <div class="card-body p-4">
                <h1 class="h4 mb-4">Edit <?= $view->e($employee->getEmployeeId()) ?></h1>

                <?= $view->csrfField() ?>
                <input type="hidden" name="id" value="<?= $view->e($employee->getId()) ?>">

                <div class="row g-3">
                    <div class="col-md-4">
                        <label for="employee_id" class="form-label">Employee ID</label>
                        <input id="employee_id" name="employee_id" maxlength="20" autocomplete="off"
                               class="form-control<?= $invalid('employee_id') ?>"
                               value="<?= $view->e($value('employee_id', $employee->getEmployeeId())) ?>">
                        <?= $view->fieldError($errors, 'employee_id') ?>
                    </div>

                    <div class="col-md-8">
                        <label for="name" class="form-label">Name</label>
                        <input id="name" name="name" maxlength="100" autocomplete="off"
                               class="form-control<?= $invalid('name') ?>"
                               value="<?= $view->e($value('name', $employee->getName())) ?>">
                        <?= $view->fieldError($errors, 'name') ?>
                    </div>

                    <div class="col-md-6">
                        <label for="designation" class="form-label">Designation</label>
                        <input id="designation" name="designation" maxlength="100" autocomplete="off"
                               class="form-control<?= $invalid('designation') ?>"
                               value="<?= $view->e($value('designation', $employee->getDesignation())) ?>">
                        <?= $view->fieldError($errors, 'designation') ?>
                    </div>

                    <div class="col-md-6">
                        <label for="xit_email" class="form-label">Official email</label>
                        <input id="xit_email" name="xit_email" type="email" maxlength="255" autocomplete="off"
                               class="form-control<?= $invalid('xit_email') ?>"
                               value="<?= $view->e($value('xit_email', $employee->getXitEmail())) ?>">
                        <?= $view->fieldError($errors, 'xit_email') ?>
                    </div>

                    <div class="col-md-6">
                        <label for="joining_date" class="form-label">Joining date</label>
                        <input id="joining_date" name="joining_date" type="date"
                               class="form-control<?= $invalid('joining_date') ?>"
                               value="<?= $view->e($value('joining_date', $employee->getJoiningDate()->format('Y-m-d'))) ?>">
                        <?= $view->fieldError($errors, 'joining_date') ?>
                    </div>

                    <div class="col-md-6">
                        <label for="shift_hours" class="form-label">Shift duration</label>
                        <div class="row g-2">
                            <div class="col-6">
                                <div class="input-group">
                                    <input id="shift_hours" name="shift_hours" type="number" min="0" max="23"
                                           class="form-control<?= $invalid('shift_hours') . $invalid('shift') ?>"
                                           value="<?= $view->e($value('shift_hours', (string) $shift['hours'])) ?>">
                                    <span class="input-group-text">hours</span>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="input-group">
                                    <input id="shift_minutes" name="shift_minutes" type="number" min="0" max="59"
                                           class="form-control<?= $invalid('shift_minutes') . $invalid('shift') ?>"
                                           value="<?= $view->e($value('shift_minutes', (string) $shift['minutes'])) ?>">
                                    <span class="input-group-text">min</span>
                                </div>
                            </div>
                        </div>
                        <?= $view->fieldError($errors, 'shift_hours') ?>
                        <?= $view->fieldError($errors, 'shift_minutes') ?>
                        <?= $view->fieldError($errors, 'shift') ?>
                    </div>

                    <div class="col-12">
                        <span class="form-label d-block">Departments</span>
                        <?php foreach ($departments as $department): ?>
                            <?php $checkboxId = 'department_' . $department->getId(); ?>
                            <div class="form-check form-check-inline">
                                <input class="form-check-input<?= $invalid('departments') ?>" type="checkbox"
                                       name="departments[]" id="<?= $view->e($checkboxId) ?>"
                                       value="<?= $view->e($department->getId()) ?>"
                                       <?= in_array((string) $department->getId(), $selected, true) ? 'checked' : '' ?>>
                                <label class="form-check-label" for="<?= $view->e($checkboxId) ?>"><?= $view->e($department->getName()) ?></label>
                            </div>
                        <?php endforeach; ?>
                        <?= $view->fieldError($errors, 'departments') ?>
                    </div>
                </div>
            </div>

            <div class="card-footer bg-white d-flex justify-content-end gap-2 p-3">
                <a href="<?= $view->url('/admin/employees/show', ['id' => $employee->getId()]) ?>" class="btn btn-outline-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary">Save changes</button>
            </div>
        </form>
    </div>
</div>