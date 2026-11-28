<?php

declare(strict_types=1);

use App\Core\DurationFormatter;
use App\Services\AttendanceService;

/**
 * Admin daily attendance list. Figures are calculated at page load (no live ticking: reload to refresh).
 *
 * The table uses .table-even (app.css): every column gets its content width plus an equal share of
 * the spare width, so the gaps between all 8 columns are identical. "cols-8" must match the columns.
 *
 * @var App\Core\View                 $view
 * @var App\Filters\AttendanceFilter  $filter
 * @var DateTimeImmutable             $day
 * @var string                        $today          YYYY-MM-DD
 * @var string                        $previousDate   YYYY-MM-DD
 * @var string|null                   $nextDate       null when the shown day is today
 * @var list<array{employee: App\Entities\Employee, record: App\Entities\AttendanceRecord|null, state: string, summary: array<string, mixed>|null}> $rows
 * @var array{working: int, on_break: int, finished: int, not_started: int} $counts
 * @var bool                          $isToday
 */

$dash = '—';
$time = static fn (?DateTimeImmutable $moment): string => $moment === null ? '—' : $view->e($moment->format('g:i A'));

/** State → [badge class, label]. A running day on a PAST date was never ended. */
$badge = static function (string $state) use ($isToday): array {
    return match ($state) {
        AttendanceService::STATE_FINISHED => ['text-bg-secondary', 'Finished'],
        AttendanceService::STATE_WORKING  => $isToday ? ['text-bg-success', 'Working'] : ['text-bg-warning', 'Not ended'],
        AttendanceService::STATE_ON_BREAK => $isToday ? ['text-bg-warning', 'On break'] : ['text-bg-warning', 'Not ended'],
        default                           => $isToday ? ['text-bg-light border', 'Not started'] : ['text-bg-danger', 'Absent'],
    };
};

$filterQuery = static fn (string $date): array => $filter->search() === '' ? ['date' => $date] : ['date' => $date, 'q' => $filter->search()];

// Any filter active? (a day other than today, or a search)
$filtered = !$isToday || $filter->search() !== '';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">Attendance</h1>
        <div class="text-secondary"><?= $view->e($day->format('l, j F Y')) ?><?= $isToday ? ' (today)' : '' ?></div>
    </div>
    <div class="d-flex flex-wrap gap-2" role="group" aria-label="Change day">
        <a href="<?= $view->url('/admin/attendance', $filterQuery($previousDate)) ?>" class="btn btn-outline-secondary">‹ Previous day</a>
        <?php if ($nextDate !== null): ?>
            <a href="<?= $view->url('/admin/attendance', $filterQuery($nextDate)) ?>" class="btn btn-outline-secondary">Next day ›</a>
            <a href="<?= $view->url('/admin/attendance', $filterQuery($today)) ?>" class="btn btn-outline-secondary">Today</a>
        <?php endif; ?>
    </div>
</div>

<form method="get" action="<?= $view->url('/admin/attendance') ?>" class="card shadow-sm mb-3">
    <div class="card-body">
        <div class="row g-3 align-items-end">
            <div class="col-sm-5 col-lg-3">
                <label for="date" class="form-label">Date</label>
                <input id="date" name="date" type="date" class="form-control" max="<?= $view->e($today) ?>"
                       value="<?= $view->e($filter->date()) ?>">
            </div>
            <div class="col-sm-7 col-lg-6">
                <label for="q" class="form-label">Search</label>
                <input id="q" name="q" type="search" class="form-control" maxlength="100"
                       placeholder="Name, employee ID or email" value="<?= $view->e($filter->search()) ?>">
            </div>
            <div class="col-lg-3 d-grid">
                <button type="submit" class="btn btn-primary">Show</button>
            </div>

            <?php if ($filtered): ?>
                <div class="col-12 d-flex justify-content-end">
                    <a href="<?= $view->url('/admin/attendance') ?>" class="btn btn-sm btn-outline-secondary">Clear filters</a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</form>

<div class="d-flex flex-wrap gap-2 mb-3">
    <?php if ($isToday): ?>
        <span class="badge text-bg-success fs-6">Working: <?= $view->e($counts['working']) ?></span>
        <span class="badge text-bg-warning fs-6">On break: <?= $view->e($counts['on_break']) ?></span>
    <?php else: ?>
        <span class="badge text-bg-warning fs-6">Not ended: <?= $view->e($counts['working'] + $counts['on_break']) ?></span>
    <?php endif; ?>
    <span class="badge text-bg-secondary fs-6">Finished: <?= $view->e($counts['finished']) ?></span>
    <span class="badge <?= $isToday ? 'text-bg-light border' : 'text-bg-danger' ?> fs-6">
        <?= $isToday ? 'Not started' : 'Absent' ?>: <?= $view->e($counts['not_started']) ?>
    </span>
</div>

<?php if ($rows === []): ?>
    <div class="card shadow-sm">
        <div class="card-body text-center text-secondary py-5">
            <?php if ($filter->search() !== ''): ?>
                Nobody matches "<?= $view->e($filter->search()) ?>" on this day.
                <a href="<?= $view->url('/admin/attendance', ['date' => $filter->date()]) ?>">Clear the search</a>.
            <?php else: ?>
                No employees on this day.
            <?php endif; ?>
        </div>
    </div>
<?php else: ?>
    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover mb-0 table-even cols-8 table-roomy">
                <thead class="table-light">
                    <tr>
                        <th scope="col">Employee</th>
                        <th scope="col">Status</th>
                        <th scope="col">Started</th>
                        <th scope="col">Ended</th>
                        <th scope="col">Worked</th>
                        <th scope="col">Break</th>
                        <th scope="col">Shift</th>
                        <th scope="col"><span class="visually-hidden">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                        <?php
                        $employee = $row['employee'];
                        $record   = $row['record'];
                        $summary  = $row['summary'];
                        [$badgeClass, $badgeText] = $badge($row['state']);
                        ?>
                        <tr>
                            <td>
                                <div class="fw-semibold"><?= $view->e($employee->getName()) ?></div>
                                <div class="small text-secondary"><?= $view->e($employee->getEmployeeId()) ?></div>
                            </td>
                            <td><span class="badge <?= $view->e($badgeClass) ?>"><?= $view->e($badgeText) ?></span></td>
                            <td><?= $time($record?->getJoinedAt()) ?></td>
                            <td><?= $time($record?->getLeftAt()) ?></td>
                            <td>
                                <?php if ($summary === null): ?>
                                    <?= $dash ?>
                                <?php else: ?>
                                    <span class="fw-semibold <?= $summary['shiftMet'] ? 'worktime-met' : 'worktime-short' ?>">
                                        <?= $view->e(DurationFormatter::format($summary['workedMinutes'])) ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td><?= $summary === null ? $dash : $view->e(DurationFormatter::format($summary['breakMinutes'])) ?></td>
                            <td><?= $view->e(DurationFormatter::format($employee->getShiftDurationMinutes())) ?></td>
                            <td>
                                <div class="d-flex gap-2">
                                    <?php if (!$employee->isDeleted()): ?>
                                        <?php if ($record !== null): ?>
                                            <a href="<?= $view->url('/admin/attendance/edit', ['id' => $record->getId()]) ?>"
                                               class="btn btn-sm btn-outline-primary">Edit</a>
                                        <?php else: ?>
                                            <a href="<?= $view->url('/admin/attendance/create', ['employee' => $employee->getId(), 'date' => $filter->date()]) ?>"
                                               class="btn btn-sm btn-outline-primary">Add</a>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                    <a href="<?= $view->url('/admin/attendance/history', ['employee' => $employee->getId()]) ?>"
                                       class="btn btn-sm btn-outline-secondary">History</a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>