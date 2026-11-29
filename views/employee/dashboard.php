<?php

declare(strict_types=1);

use App\Core\DurationFormatter;
use App\Services\AttendanceService;

/**
 * The attendance dashboard. Figures are calculated by the server at $now; dashboard.js only adds
 * the seconds elapsed since the page loaded (see #attendance-live data-* attributes).
 *
 * @var App\Core\View                      $view
 * @var App\Entities\Employee              $employee
 * @var string                             $state      AttendanceService::STATE_*
 * @var App\Entities\AttendanceRecord|null $record
 * @var list<App\Entities\BreakSession>    $breaks
 * @var array{workedSeconds: int, breakSeconds: int, remainingSeconds: int, workedMinutes: int, breakMinutes: int, expectedFinish: DateTimeImmutable, shiftMet: bool}|null $summary
 * @var DateTimeImmutable                  $now
 * @var string                             $timezone
 */

$time  = static fn (DateTimeImmutable $moment): string => $view->e($moment->format('g:i A'));
$clock = static fn (int $seconds): string => sprintf('%02d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
$shift = $employee->getShiftDurationMinutes();

[$badgeClass, $badgeText] = match ($state) {
    AttendanceService::STATE_WORKING  => ['text-bg-success', 'Working'],
    AttendanceService::STATE_ON_BREAK => ['text-bg-warning', 'On break'],
    AttendanceService::STATE_FINISHED => ['text-bg-secondary', 'Finished'],
    default                           => ['text-bg-light border', 'Not started'],
};

$dayShown       = $record?->getAttendanceDate() ?? $now;
$fromEarlierDay = $record !== null && $record->getAttendanceDate()->format('Y-m-d') !== $now->format('Y-m-d');

// "Time left" box. Minutes rounded UP, so worked (rounded down) + left = the shift exactly.
// Same rules as dashboard.js: change both together.
if ($summary !== null) {
    $remaining  = $summary['remainingSeconds'];
    $shortAtEnd = $record !== null && $record->isFinished() && $remaining > 0;
    $leftLabel  = $shortAtEnd ? 'Short by' : 'Time left';
    $leftText   = $remaining === 0 ? 'Shift complete' : DurationFormatter::format(intdiv($remaining + 59, 60));
    $leftClass  = $remaining === 0 ? 'worktime-met' : ($shortAtEnd ? 'worktime-short' : '');
}
?>
<div class="center-screen in-app">
    <div class="center-card wide xwide">
        <div class="card shadow-sm">
            <div class="card-body p-4 p-lg-5">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-4">
                    <div>
                        <h1 class="h3 mb-1">Hello, <?= $view->e($employee->getName()) ?></h1>
                        <div class="text-secondary"><?= $view->e($dayShown->format('l, j F Y')) ?></div>
                    </div>
                    <span class="badge fs-6 <?= $view->e($badgeClass) ?>"><?= $view->e($badgeText) ?></span>
                </div>

                <?php if ($fromEarlierDay): ?>
                    <div class="alert alert-warning small" role="alert">
                        This working day started on <?= $view->e($record->getAttendanceDate()->format('j F Y')) ?>
                        and has not been ended yet. End it now, or ask the admin to correct the times.
                    </div>
                <?php endif; ?>

                <?php if ($record === null || $summary === null): ?>
                    <p class="fs-5 mb-0">
                        You have not started work today. Your shift is
                        <strong><?= $view->e(DurationFormatter::format($shift)) ?></strong>.
                    </p>
                <?php else: ?>
                    <div id="attendance-live"
                         data-state="<?= $view->e($state) ?>"
                         data-worked-seconds="<?= $view->e($summary['workedSeconds']) ?>"
                         data-break-seconds="<?= $view->e($summary['breakSeconds']) ?>"
                         data-shift-minutes="<?= $view->e($shift) ?>"
                         data-expected-finish="<?= $view->e($summary['expectedFinish']->getTimestamp()) ?>"
                         data-timezone="<?= $view->e($timezone) ?>">

                        <div class="row g-3">
                            <div class="col-6 col-md-4">
                                <div class="border rounded p-4 h-100">
                                    <div class="text-secondary">Started</div>
                                    <div class="fs-3 fw-semibold"><?= $time($record->getJoinedAt()) ?></div>
                                </div>
                            </div>

                            <div class="col-6 col-md-4">
                                <div class="border rounded p-4 h-100">
                                    <div class="text-secondary">Worked</div>
                                    <div class="fs-3 fw-semibold <?= $summary['shiftMet'] ? 'worktime-met' : 'worktime-short' ?>" data-live="worked">
                                        <?= $view->e(DurationFormatter::format($summary['workedMinutes'])) ?>
                                    </div>
                                    <div class="fs-6 text-secondary attendance-clock" data-live="worked-clock">
                                        <?= $view->e($clock($summary['workedSeconds'])) ?>
                                    </div>
                                </div>
                            </div>

                            <div class="col-6 col-md-4">
                                <div class="border rounded p-4 h-100">
                                    <div class="text-secondary"><?= $view->e($leftLabel) ?></div>
                                    <div class="fs-3 fw-semibold <?= $view->e($leftClass) ?>" data-live="left">
                                        <?= $view->e($leftText) ?>
                                    </div>
                                    <div class="fs-6 text-secondary attendance-clock" data-live="left-clock">
                                        <?= $view->e($clock($remaining)) ?>
                                    </div>
                                </div>
                            </div>

                            <div class="col-6 col-md-4">
                                <div class="border rounded p-4 h-100">
                                    <div class="text-secondary">Break</div>
                                    <div class="fs-3 fw-semibold" data-live="break">
                                        <?= $view->e(DurationFormatter::format($summary['breakMinutes'])) ?>
                                    </div>
                                    <div class="fs-6 text-secondary attendance-clock" data-live="break-clock">
                                        <?= $view->e($clock($summary['breakSeconds'])) ?>
                                    </div>
                                </div>
                            </div>

                            <div class="col-6 col-md-4">
                                <div class="border rounded p-4 h-100">
                                    <div class="text-secondary">Shift</div>
                                    <div class="fs-3 fw-semibold"><?= $view->e(DurationFormatter::format($shift)) ?></div>
                                </div>
                            </div>

                            <div class="col-6 col-md-4">
                                <div class="border rounded p-4 h-100">
                                    <?php if ($record->isFinished()): ?>
                                        <div class="text-secondary">Ended</div>
                                        <div class="fs-3 fw-semibold"><?= $time($record->getLeftAt()) ?></div>
                                    <?php else: ?>
                                        <div class="text-secondary">Expected finish</div>
                                        <div class="fs-3 fw-semibold" data-live="expected"><?= $time($summary['expectedFinish']) ?></div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <?php if ($breaks !== []): ?>
                            <h2 class="h6 text-uppercase text-secondary mt-4 mb-2">Breaks</h2>
                            <ul class="list-group">
                                <?php foreach ($breaks as $break): ?>
                                    <li class="list-group-item d-flex justify-content-between">
                                        <span>
                                            <?= $time($break->getStartedAt()) ?> –
                                            <?= $break->isOpen() ? 'now' : $time($break->getEndedAt()) ?>
                                        </span>
                                        <span class="text-secondary">
                                            <?php if ($break->isOpen()): ?>
                                                ongoing
                                            <?php else: ?>
                                                <?= $view->e(DurationFormatter::fromSeconds($break->getEndedAt()->getTimestamp() - $break->getStartedAt()->getTimestamp())) ?>
                                            <?php endif; ?>
                                        </span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="card-footer bg-white d-flex flex-wrap justify-content-end align-items-center gap-2 p-3 px-lg-5">
                <?php if ($state === AttendanceService::STATE_NOT_STARTED): ?>
                    <form method="post" action="<?= $view->url('/employee/attendance/start') ?>">
                        <?= $view->csrfField() ?>
                        <button type="submit" class="btn btn-primary btn-lg">Start work</button>
                    </form>

                <?php elseif ($state === AttendanceService::STATE_WORKING): ?>
                    <form method="post" action="<?= $view->url('/employee/attendance/break') ?>">
                        <?= $view->csrfField() ?>
                        <button type="submit" class="btn btn-warning btn-lg">Take a break</button>
                    </form>
                    <form method="post" action="<?= $view->url('/employee/attendance/end') ?>"
                          data-confirm="End work for today? This cannot be undone.">
                        <?= $view->csrfField() ?>
                        <button type="submit" class="btn btn-outline-danger btn-lg">End work</button>
                    </form>

                <?php elseif ($state === AttendanceService::STATE_ON_BREAK): ?>
                    <span class="small text-secondary me-auto">Resume work before ending the day.</span>
                    <form method="post" action="<?= $view->url('/employee/attendance/resume') ?>">
                        <?= $view->csrfField() ?>
                        <button type="submit" class="btn btn-success btn-lg">Resume work</button>
                    </form>

                <?php else: ?>
                    <span class="text-secondary">Your working day is complete.</span>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script src="<?= $view->asset('js/dashboard.js') ?>" defer></script>