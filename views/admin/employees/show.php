<?php

declare(strict_types=1);

use App\Core\DurationFormatter;

/**
 * @var App\Core\View                 $view
 * @var App\Entities\Employee         $employee
 * @var list<App\Entities\Department> $departments
 */

$dash     = '—';
$text     = static fn (?string $value): string => $value === null || $value === '' ? $dash : $view->e($value);
$date     = static fn (?DateTimeImmutable $value): string => $value === null ? $dash : $view->e($value->format('j M Y'));
$dateTime = static fn (?DateTimeImmutable $value): string => $value === null ? $dash : $view->e($value->format('j M Y, g:i A'));
$photo    = $employee->getPhotoPath() !== null
    ? $view->url('/admin/employees/photo', ['id' => $employee->getId()])
    : $view->asset('img/default-avatar.png');

$departmentNames = array_map(static fn (App\Entities\Department $d): string => $d->getName(), $departments);
$label           = $employee->getEmployeeId() . ' (' . $employee->getName() . ')';
?>
<div class="center-screen in-app">
    <div class="center-card wide">
        <div class="card shadow-sm">
            <div class="card-body p-4">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
                    <div class="d-flex align-items-center gap-3">
                        <img src="<?= $photo ?>" alt="Photo of <?= $view->e($employee->getName()) ?>" class="profile-photo">
                        <div>
                            <h1 class="h4 mb-1"><?= $view->e($employee->getName()) ?></h1>
                            <div class="text-secondary">
                                <?= $view->e($employee->getEmployeeId()) ?> · <?= $view->e($employee->getDesignation()) ?>
                            </div>
                        </div>
                    </div>
                    <div>
                        <span class="badge <?= $employee->isActive() ? 'text-bg-success' : 'text-bg-secondary' ?>">
                            <?= $view->e($employee->getStatus()->label()) ?>
                        </span>
                        <?php if ($employee->isDeleted()): ?>
                            <span class="badge text-bg-danger">Deleted</span>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if ($employee->isDeleted()): ?>
                    <div class="alert alert-secondary small" role="alert">
                        Deleted on <?= $dateTime($employee->getDeletedAt()) ?>. The record is kept and can no longer be changed.
                    </div>
                <?php endif; ?>

                <h2 class="h6 text-uppercase text-secondary mt-4 mb-3">Work details</h2>
                <dl class="row mb-0">
                    <dt class="col-sm-4">Official email</dt>
                    <dd class="col-sm-8 text-break"><?= $text($employee->getXitEmail()) ?></dd>

                    <dt class="col-sm-4">Joining date</dt>
                    <dd class="col-sm-8"><?= $date($employee->getJoiningDate()) ?></dd>

                    <dt class="col-sm-4">Departments</dt>
                    <dd class="col-sm-8"><?= $departmentNames === [] ? $dash : $view->e(implode(', ', $departmentNames)) ?></dd>

                    <dt class="col-sm-4">Shift</dt>
                    <dd class="col-sm-8"><?= $view->e(DurationFormatter::format($employee->getShiftDurationMinutes())) ?></dd>
                </dl>

                <h2 class="h6 text-uppercase text-secondary mt-4 mb-3">Personal details</h2>
                <?php if (!$employee->isProfileComplete()): ?>
                    <p class="text-secondary small mb-0">Not filled in yet. The employee completes this at first login.</p>
                <?php else: ?>
                    <dl class="row mb-0">
                        <dt class="col-sm-4">Phone</dt>
                        <dd class="col-sm-8"><?= $text($employee->getPhone()) ?></dd>

                        <dt class="col-sm-4">Second phone</dt>
                        <dd class="col-sm-8"><?= $text($employee->getSecondPhone()) ?></dd>

                        <dt class="col-sm-4">Personal email</dt>
                        <dd class="col-sm-8 text-break"><?= $text($employee->getPersonalEmail()) ?></dd>

                        <dt class="col-sm-4">NID</dt>
                        <dd class="col-sm-8"><?= $text($employee->getNid()) ?></dd>

                        <dt class="col-sm-4">Birth date</dt>
                        <dd class="col-sm-8"><?= $date($employee->getBirthDate()) ?></dd>

                        <dt class="col-sm-4">Address</dt>
                        <dd class="col-sm-8 text-break"><?= $text($employee->getAddress()) ?></dd>
                    </dl>
                <?php endif; ?>

                <h2 class="h6 text-uppercase text-secondary mt-4 mb-3">Record</h2>
                <dl class="row mb-0 small">
                    <dt class="col-sm-4">Created</dt>
                    <dd class="col-sm-8"><?= $dateTime($employee->getCreatedAt()) ?></dd>

                    <dt class="col-sm-4">Last updated</dt>
                    <dd class="col-sm-8"><?= $dateTime($employee->getUpdatedAt()) ?></dd>

                    <dt class="col-sm-4">Profile completed</dt>
                    <dd class="col-sm-8"><?= $dateTime($employee->getProfileCompletedAt()) ?></dd>
                </dl>
            </div>

            <div class="card-footer bg-white d-flex flex-wrap align-items-center gap-2 p-3">
                <?php if (!$employee->isDeleted()): ?>
                    <a href="<?= $view->url('/admin/employees/edit', ['id' => $employee->getId()]) ?>" class="btn btn-primary">Edit</a>

                    <form method="post" action="<?= $view->url('/admin/employees/status') ?>">
                        <?= $view->csrfField() ?>
                        <input type="hidden" name="id" value="<?= $view->e($employee->getId()) ?>">
                        <input type="hidden" name="status" value="<?= $employee->isActive() ? 'inactive' : 'active' ?>">
                        <button type="submit" class="btn btn-outline-secondary">
                            <?= $employee->isActive() ? 'Deactivate' : 'Activate' ?>
                        </button>
                    </form>

                    <?php if (!$employee->isActive()): ?>
                        <form method="post" action="<?= $view->url('/admin/employees/delete') ?>"
                              data-confirm="<?= $view->e("Delete {$label}? They will disappear from the list and can no longer log in. Their records are kept.") ?>">
                            <?= $view->csrfField() ?>
                            <input type="hidden" name="id" value="<?= $view->e($employee->getId()) ?>">
                            <button type="submit" class="btn btn-outline-danger">Delete</button>
                        </form>
                    <?php endif; ?>
                <?php endif; ?>

                <a href="<?= $view->url('/admin/attendance/history', ['employee' => $employee->getId()]) ?>" class="btn btn-outline-primary">Attendance</a>

                <a href="<?= $view->url('/admin/dashboard') ?>" class="btn btn-outline-secondary ms-auto">Back to list</a>
            </div>
        </div>
    </div>
</div>