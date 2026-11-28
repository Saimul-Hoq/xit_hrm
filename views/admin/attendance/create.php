<?php

declare(strict_types=1);

/**
 * Admin: add a missing attendance day for one employee (any non-future date).
 * Same fields as the edit form, plus the date.
 *
 * @var App\Core\View          $view
 * @var App\Entities\Employee  $employee
 * @var string                 $date   YYYY-MM-DD (pre-filled)
 * @var string                 $today  YYYY-MM-DD (max for the date picker)
 */

$errors      = $view->errors();
$invalid     = static fn (string $field): string => isset($errors[$field]) ? ' is-invalid' : '';
$resubmitted = $view->old('form') !== '';

$starts = $resubmitted ? $view->oldList('break_start') : [];
$ends   = $resubmitted ? $view->oldList('break_end') : [];
$rows   = $resubmitted ? max(count($starts), count($ends), 1) : 3;
?>
<div class="center-screen in-app">
    <div class="center-card wide">
        <form method="post" action="<?= $view->url('/admin/attendance/create') ?>" class="card shadow-sm" novalidate>
            <div class="card-body p-4">
                <h1 class="h4 mb-1">Add attendance</h1>
                <p class="text-secondary mb-4">
                    <?= $view->e($employee->getName()) ?> · <?= $view->e($employee->getEmployeeId()) ?>
                </p>

                <?= $view->csrfField() ?>
                <input type="hidden" name="employee" value="<?= $view->e($employee->getId()) ?>">
                <input type="hidden" name="form" value="attendance">

                <div class="row g-3">
                    <div class="col-sm-4">
                        <label for="date" class="form-label">Date</label>
                        <input id="date" name="date" type="date" max="<?= $view->e($today) ?>"
                               class="form-control<?= $invalid('date') ?>"
                               value="<?= $view->e($resubmitted ? $view->old('date') : $date) ?>">
                        <?= $view->fieldError($errors, 'date') ?>
                    </div>
                    <div class="col-sm-4">
                        <label for="joined_at" class="form-label">Start time</label>
                        <input id="joined_at" name="joined_at" type="time" class="form-control<?= $invalid('joined_at') ?>"
                               value="<?= $view->e($view->old('joined_at')) ?>">
                        <?= $view->fieldError($errors, 'joined_at') ?>
                    </div>
                    <div class="col-sm-4">
                        <label for="left_at" class="form-label">End time</label>
                        <input id="left_at" name="left_at" type="time" class="form-control<?= $invalid('left_at') ?>"
                               value="<?= $view->e($view->old('left_at')) ?>">
                        <?= $view->fieldError($errors, 'left_at') ?>
                    </div>
                </div>
                <p class="form-text mb-0 mt-2">
                    Leave "End time" empty only for a day that is still running today.
                    A time earlier than the start time counts as the next day.
                </p>

                <h2 class="h6 text-uppercase text-secondary mt-4 mb-1">Breaks</h2>
                <p class="form-text mt-0 mb-3">Fill a row per break; leave unused rows empty.</p>

                <?php if (isset($errors['breaks'])): ?>
                    <div class="alert alert-danger py-2 small" role="alert"><?= $view->e($errors['breaks']) ?></div>
                <?php endif; ?>

                <?php for ($i = 0; $i < $rows; $i++): ?>
                    <div class="row g-2 align-items-center mb-2">
                        <div class="col-2 col-sm-1 text-secondary small">#<?= $view->e($i + 1) ?></div>
                        <div class="col">
                            <label for="break_start_<?= $view->e($i) ?>" class="visually-hidden">Break <?= $view->e($i + 1) ?> start</label>
                            <input id="break_start_<?= $view->e($i) ?>" name="break_start[]" type="time" class="form-control"
                                   value="<?= $view->e($starts[$i] ?? '') ?>">
                        </div>
                        <div class="col-auto text-secondary">–</div>
                        <div class="col">
                            <label for="break_end_<?= $view->e($i) ?>" class="visually-hidden">Break <?= $view->e($i + 1) ?> end</label>
                            <input id="break_end_<?= $view->e($i) ?>" name="break_end[]" type="time" class="form-control"
                                   value="<?= $view->e($ends[$i] ?? '') ?>">
                        </div>
                    </div>
                <?php endfor; ?>
            </div>

            <div class="card-footer bg-white d-flex justify-content-end gap-2 p-3">
                <a href="<?= $view->url('/admin/attendance/history', ['employee' => $employee->getId()]) ?>" class="btn btn-outline-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary">Add attendance</button>
            </div>
        </form>
    </div>
</div>