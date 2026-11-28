<?php

declare(strict_types=1);

/**
 * Admin: correct one attendance day (start, end, all breaks).
 * After a failed save every field shows what was TYPED (hidden "form" field marks a resubmission).
 * Breaks: existing rows + 2 empty rows. Clear both fields of a row to remove that break.
 *
 * @var App\Core\View                   $view
 * @var App\Entities\Employee           $employee
 * @var App\Entities\AttendanceRecord   $record
 * @var list<App\Entities\BreakSession> $breaks
 */

$errors      = $view->errors();
$invalid     = static fn (string $field): string => isset($errors[$field]) ? ' is-invalid' : '';
$resubmitted = $view->old('form') !== '';
$hm          = static fn (?DateTimeImmutable $moment): string => $moment === null ? '' : $moment->format('H:i');

$joined = $resubmitted ? $view->old('joined_at') : $hm($record->getJoinedAt());
$left   = $resubmitted ? $view->old('left_at') : $hm($record->getLeftAt());
$starts = $resubmitted ? $view->oldList('break_start') : array_map(static fn ($b): string => $hm($b->getStartedAt()), $breaks);
$ends   = $resubmitted ? $view->oldList('break_end') : array_map(static fn ($b): string => $hm($b->getEndedAt()), $breaks);
$rows   = $resubmitted ? max(count($starts), count($ends), 1) : max(count($breaks) + 2, 3);
$date   = $record->getAttendanceDate();
?>
<div class="center-screen in-app">
    <div class="center-card wide">
        <form method="post" action="<?= $view->url('/admin/attendance/edit') ?>" class="card shadow-sm" novalidate>
            <div class="card-body p-4">
                <h1 class="h4 mb-1">Edit attendance</h1>
                <p class="text-secondary mb-4">
                    <?= $view->e($employee->getName()) ?> · <?= $view->e($employee->getEmployeeId()) ?> ·
                    <strong><?= $view->e($date->format('l, j F Y')) ?></strong>
                </p>

                <?= $view->csrfField() ?>
                <input type="hidden" name="id" value="<?= $view->e($record->getId()) ?>">
                <input type="hidden" name="form" value="attendance">

                <div class="row g-3">
                    <div class="col-sm-6">
                        <label for="joined_at" class="form-label">Start time</label>
                        <input id="joined_at" name="joined_at" type="time" class="form-control<?= $invalid('joined_at') ?>"
                               value="<?= $view->e($joined) ?>">
                        <?= $view->fieldError($errors, 'joined_at') ?>
                    </div>
                    <div class="col-sm-6">
                        <label for="left_at" class="form-label">End time</label>
                        <input id="left_at" name="left_at" type="time" class="form-control<?= $invalid('left_at') ?>"
                               value="<?= $view->e($left) ?>">
                        <?= $view->fieldError($errors, 'left_at') ?>
                        <div class="form-text">Leave empty only if the day (today) is still running.</div>
                    </div>
                </div>
                <p class="form-text mb-0 mt-2">A time earlier than the start time counts as the next day.</p>

                <h2 class="h6 text-uppercase text-secondary mt-4 mb-1">Breaks</h2>
                <p class="form-text mt-0 mb-3">
                    Clear both fields of a row to remove that break. Leave "End" empty only for a break that is still running.
                </p>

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
                <button type="submit" class="btn btn-primary">Save attendance</button>
            </div>
        </form>
    </div>
</div>