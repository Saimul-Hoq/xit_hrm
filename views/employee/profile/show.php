<?php

declare(strict_types=1);

use App\Core\DurationFormatter;

/**
 * The employee's own profile. Category A (set by the admin) is read-only;
 * Category B can be changed on the edit page.
 *
 * @var App\Core\View                 $view
 * @var App\Entities\Employee         $employee
 * @var list<App\Entities\Department> $departments
 */

$dash  = '—';
$text  = static fn (?string $value): string => $value === null || $value === '' ? $dash : $view->e($value);
$date  = static fn (?DateTimeImmutable $value): string => $value === null ? $dash : $view->e($value->format('j M Y'));
$photo = $employee->getPhotoPath() !== null ? $view->url('/employee/photo') : $view->asset('img/default-avatar.png');

$departmentNames = array_map(static fn (App\Entities\Department $d): string => $d->getName(), $departments);
?>
<div class="center-screen in-app">
    <div class="center-card wide">
        <div class="card shadow-sm">
            <div class="card-body p-4">
                <div class="d-flex align-items-center gap-3 mb-4">
                    <img src="<?= $photo ?>" alt="Your photo" class="profile-photo">
                    <div>
                        <h1 class="h4 mb-1"><?= $view->e($employee->getName()) ?></h1>
                        <div class="text-secondary">
                            <?= $view->e($employee->getEmployeeId()) ?> · <?= $view->e($employee->getDesignation()) ?>
                        </div>
                    </div>
                </div>

                <h2 class="h6 text-uppercase text-secondary mb-3">Work details</h2>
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
                <p class="form-text mb-0">Work details are managed by the admin.</p>

                <h2 class="h6 text-uppercase text-secondary mt-4 mb-3">Personal details</h2>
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
            </div>

            <div class="card-footer bg-white d-flex justify-content-end p-3">
                <a href="<?= $view->url('/employee/profile/edit') ?>" class="btn btn-primary">Edit personal details</a>
            </div>
        </div>
    </div>
</div>