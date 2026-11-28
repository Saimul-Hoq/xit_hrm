<?php

declare(strict_types=1);

use App\Core\DurationFormatter;
use App\Services\AttendanceService;

/**
 * Admin: every attendance day of one employee, newest first, with Edit / Add record
 * (not for deleted employees: their attendance is read-only).
 *
 * @var App\Core\View          $view
 * @var App\Entities\Employee  $employee
 * @var list<array{record: App\Entities\AttendanceRecord, breakCount: int, state: string, summary: array<string, mixed>}> $rows
 * @var App\Core\Paginator     $paginator
 * @var string                 $today      YYYY-MM-DD
 */

$time     = static fn (?DateTimeImmutable $moment): string => $moment === null ? '—' : $view->e($moment->format('g:i A'));
$editable = !$employee->isDeleted();

/** A running day on an earlier date was never ended. */
$badge = static function (string $state, bool $isToday): array {
    return match ($state) {
        AttendanceService::STATE_FINISHED => ['text-bg-secondary', 'Finished'],
        AttendanceService::STATE_WORKING  => $isToday ? ['text-bg-success', 'Working'] : ['text-bg-warning', 'Not ended'],
        default                           => $isToday ? ['text-bg-warning', 'On break'] : ['text-bg-warning', 'Not ended'],
    };
};
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0"><?= $view->e($employee->getName()) ?></h1>
        <div class="text-secondary">
            <?= $view->e($employee->getEmployeeId()) ?> · Attendance history ·
            Shift <?= $view->e(DurationFormatter::format($employee->getShiftDurationMinutes())) ?>
            <?php if ($employee->isDeleted()): ?>
                <span class="badge text-bg-danger ms-1">Deleted</span>
            <?php endif; ?>
        </div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <?php if ($editable): ?>
            <a href="<?= $view->url('/admin/attendance/create', ['employee' => $employee->getId()]) ?>" class="btn btn-primary">Add record</a>
        <?php endif; ?>
        <a href="<?= $view->url('/admin/employees/show', ['id' => $employee->getId()]) ?>" class="btn btn-outline-secondary">Employee details</a>
        <a href="<?= $view->url('/admin/attendance') ?>" class="btn btn-outline-secondary">Daily list</a>
    </div>
</div>

<?php if ($rows === []): ?>
    <div class="card shadow-sm">
        <div class="card-body text-center text-secondary py-5">No attendance recorded yet.</div>
    </div>
<?php else: ?>
    <p class="text-secondary small mb-2">
        Showing <?= $view->e($paginator->firstItem()) ?>–<?= $view->e($paginator->lastItem()) ?>
        of <?= $view->e($paginator->totalItems()) ?> day<?= $paginator->totalItems() === 1 ? '' : 's' ?>
    </p>

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 table-roomy">
                <thead class="table-light">
                    <tr>
                        <th scope="col">Date</th>
                        <th scope="col">Status</th>
                        <th scope="col">Started</th>
                        <th scope="col">Ended</th>
                        <th scope="col">Worked</th>
                        <th scope="col">Break</th>
                        <?php if ($editable): ?>
                            <th scope="col" class="col-action"><span class="visually-hidden">Actions</span></th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                        <?php
                        $record  = $row['record'];
                        $summary = $row['summary'];
                        [$badgeClass, $badgeText] = $badge($row['state'], $record->getAttendanceDate()->format('Y-m-d') === $today);
                        ?>
                        <tr>
                            <td class="text-nowrap"><?= $view->e($record->getAttendanceDate()->format('D, j M Y')) ?></td>
                            <td><span class="badge <?= $view->e($badgeClass) ?>"><?= $view->e($badgeText) ?></span></td>
                            <td class="text-nowrap"><?= $time($record->getJoinedAt()) ?></td>
                            <td class="text-nowrap"><?= $time($record->getLeftAt()) ?></td>
                            <td class="text-nowrap">
                                <span class="fw-semibold <?= $summary['shiftMet'] ? 'worktime-met' : 'worktime-short' ?>">
                                    <?= $view->e(DurationFormatter::format($summary['workedMinutes'])) ?>
                                </span>
                            </td>
                            <td class="text-nowrap">
                                <?= $view->e(DurationFormatter::format($summary['breakMinutes'])) ?>
                                <?php if ($row['breakCount'] > 0): ?>
                                    <span class="small text-secondary">(<?= $view->e($row['breakCount']) ?>)</span>
                                <?php endif; ?>
                            </td>
                            <?php if ($editable): ?>
                                <td class="col-action">
                                    <a href="<?= $view->url('/admin/attendance/edit', ['id' => $record->getId()]) ?>"
                                       class="btn btn-sm btn-outline-primary">Edit</a>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?= $view->partial('pagination', [
        'paginator' => $paginator,
        'path'      => '/admin/attendance/history',
        'query'     => ['employee' => $employee->getId()],
    ]) ?>
<?php endif; ?>