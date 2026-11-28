<?php

declare(strict_types=1);

use App\Core\DurationFormatter;
use App\Services\AttendanceService;

/**
 * The employee's OWN attendance history, newest first.
 *
 * @var App\Core\View          $view
 * @var App\Entities\Employee  $employee
 * @var list<array{record: App\Entities\AttendanceRecord, breakCount: int, state: string, summary: array<string, mixed>}> $rows
 * @var App\Core\Paginator     $paginator
 * @var string                 $today      YYYY-MM-DD
 */

$time = static fn (?DateTimeImmutable $moment): string => $moment === null ? '—' : $view->e($moment->format('g:i A'));

/** A running day on an earlier date was never ended. */
$badge = static function (string $state, bool $isToday): array {
    return match ($state) {
        AttendanceService::STATE_FINISHED => ['text-bg-secondary', 'Finished'],
        AttendanceService::STATE_WORKING  => $isToday ? ['text-bg-success', 'Working'] : ['text-bg-warning', 'Not ended'],
        default                           => $isToday ? ['text-bg-warning', 'On break'] : ['text-bg-warning', 'Not ended'],
    };
};
?>
<div class="center-screen in-app">
    <div class="center-card wide xwide">
        <div class="card shadow-sm">
            <div class="card-body p-4">
                <h1 class="h4 mb-1">My attendance</h1>
                <p class="text-secondary mb-0">
                    Your shift: <?= $view->e(DurationFormatter::format($employee->getShiftDurationMinutes())) ?>.
                    Worked time is green once it reaches your shift.
                </p>
            </div>

            <?php if ($rows === []): ?>
                <div class="card-body border-top text-center text-secondary py-5">No attendance recorded yet.</div>
            <?php else: ?>
                <div class="table-responsive border-top">
                    <table class="table table-hover align-middle mb-0 table-roomy">
                        <thead class="table-light">
                            <tr>
                                <th scope="col" class="ps-4">Date</th>
                                <th scope="col">Status</th>
                                <th scope="col">Started</th>
                                <th scope="col">Ended</th>
                                <th scope="col">Worked</th>
                                <th scope="col" class="pe-4">Break</th>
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
                                    <td class="text-nowrap ps-4"><?= $view->e($record->getAttendanceDate()->format('D, j M Y')) ?></td>
                                    <td><span class="badge <?= $view->e($badgeClass) ?>"><?= $view->e($badgeText) ?></span></td>
                                    <td class="text-nowrap"><?= $time($record->getJoinedAt()) ?></td>
                                    <td class="text-nowrap"><?= $time($record->getLeftAt()) ?></td>
                                    <td class="text-nowrap">
                                        <span class="fw-semibold <?= $summary['shiftMet'] ? 'worktime-met' : 'worktime-short' ?>">
                                            <?= $view->e(DurationFormatter::format($summary['workedMinutes'])) ?>
                                        </span>
                                    </td>
                                    <td class="text-nowrap pe-4">
                                        <?= $view->e(DurationFormatter::format($summary['breakMinutes'])) ?>
                                        <?php if ($row['breakCount'] > 0): ?>
                                            <span class="small text-secondary">(<?= $view->e($row['breakCount']) ?>)</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="card-footer bg-white p-3">
                    <p class="text-secondary small text-center mb-0">
                        Showing <?= $view->e($paginator->firstItem()) ?>–<?= $view->e($paginator->lastItem()) ?>
                        of <?= $view->e($paginator->totalItems()) ?> day<?= $paginator->totalItems() === 1 ? '' : 's' ?>
                    </p>
                    <?= $view->partial('pagination', [
                        'paginator' => $paginator,
                        'path'      => '/employee/attendance/history',
                        'query'     => [],
                    ]) ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>