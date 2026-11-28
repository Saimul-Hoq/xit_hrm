<?php

declare(strict_types=1);

use App\Core\DurationFormatter;

/**
 * @var App\Core\View                               $view
 * @var App\Filters\EmployeeFilter                  $filter
 * @var list<App\Entities\Department>               $departments          all, for the dropdown
 * @var list<App\Entities\Employee>                 $employees            this page
 * @var array<int, list<App\Entities\Department>>   $employeeDepartments  keyed by internal id
 * @var App\Core\Paginator                          $paginator
 */

$statusOptions  = ['' => 'All', 'active' => 'Active', 'inactive' => 'Inactive'];
$selectedStatus = $filter->status()?->value ?? '';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">Employees</h1>
    <a href="<?= $view->url('/admin/employees/create') ?>" class="btn btn-primary">Add employee</a>
</div>

<form method="get" action="<?= $view->url('/admin/dashboard') ?>" class="card shadow-sm mb-3">
    <div class="card-body">
        <div class="row g-3 align-items-end">
            <div class="col-lg-4">
                <label for="q" class="form-label">Search</label>
                <input id="q" name="q" type="search" class="form-control" maxlength="100"
                       placeholder="Name, employee ID or email" value="<?= $view->e($filter->search()) ?>">
            </div>

            <div class="col-sm-6 col-lg-3">
                <label for="department" class="form-label">Department</label>
                <select id="department" name="department" class="form-select">
                    <option value="">All departments</option>
                    <?php foreach ($departments as $department): ?>
                        <option value="<?= $view->e($department->getId()) ?>"
                            <?= $filter->departmentId() === $department->getId() ? 'selected' : '' ?>>
                            <?= $view->e($department->getName()) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-sm-6 col-lg-3">
                <span class="form-label d-block">Status</span>
                <div class="pb-2">
                    <?php foreach ($statusOptions as $value => $label): ?>
                        <?php $radioId = 'status_' . ($value === '' ? 'all' : $value); ?>
                        <div class="form-check form-check-inline">
                            <input class="form-check-input" type="radio" name="status" id="<?= $view->e($radioId) ?>"
                                   value="<?= $view->e($value) ?>" <?= $selectedStatus === $value ? 'checked' : '' ?>>
                            <label class="form-check-label" for="<?= $view->e($radioId) ?>"><?= $view->e($label) ?></label>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="col-lg-2 d-grid">
                <button type="submit" class="btn btn-primary">Filter</button>
            </div>

            <div class="col-12 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="form-check mb-0">
                    <input class="form-check-input" type="checkbox" name="deleted" id="deleted" value="1"
                        <?= $filter->showDeleted() ? 'checked' : '' ?>>
                    <label class="form-check-label" for="deleted">Show deleted employees</label>
                </div>
                <?php if (!$filter->isDefault()): ?>
                    <a href="<?= $view->url('/admin/dashboard') ?>" class="btn btn-sm btn-outline-secondary">Reset filters</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</form>

<?php if ($employees === []): ?>
    <div class="card shadow-sm">
        <div class="card-body text-center text-secondary py-5">
            <?php if ($filter->isDefault()): ?>
                No employees yet. <a href="<?= $view->url('/admin/employees/create') ?>">Add the first one</a>.
            <?php else: ?>
                No employees match these filters. <a href="<?= $view->url('/admin/dashboard') ?>">Reset filters</a>.
            <?php endif; ?>
        </div>
    </div>
<?php else: ?>
    <p class="text-secondary small mb-2">
        Showing <?= $view->e($paginator->firstItem()) ?>–<?= $view->e($paginator->lastItem()) ?>
        of <?= $view->e($paginator->totalItems()) ?> employee<?= $paginator->totalItems() === 1 ? '' : 's' ?>
    </p>

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 table-roomy">
                <thead class="table-light">
                    <tr>
                        <th scope="col">Employee ID</th>
                        <th scope="col">Name</th>
                        <th scope="col">Designation</th>
                        <th scope="col">Official email</th>
                        <th scope="col">Departments</th>
                        <th scope="col">Shift</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="col-action"><span class="visually-hidden">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($employees as $employee): ?>
                        <?php
                        $names = array_map(
                            static fn (App\Entities\Department $department): string => $department->getName(),
                            $employeeDepartments[$employee->getId()] ?? []
                        );
                        ?>
                        <tr>
                            <td class="text-nowrap"><?= $view->e($employee->getEmployeeId()) ?></td>
                            <td><?= $view->e($employee->getName()) ?></td>
                            <td><?= $view->e($employee->getDesignation()) ?></td>
                            <td class="text-break"><?= $view->e($employee->getXitEmail()) ?></td>
                            <td><?= $names === [] ? '—' : $view->e(implode(', ', $names)) ?></td>
                            <td class="text-nowrap"><?= $view->e(DurationFormatter::format($employee->getShiftDurationMinutes())) ?></td>
                            <td class="text-nowrap">
                                <span class="badge <?= $employee->isActive() ? 'text-bg-success' : 'text-bg-secondary' ?>">
                                    <?= $view->e($employee->getStatus()->label()) ?>
                                </span>
                                <?php if ($employee->isDeleted()): ?>
                                    <span class="badge text-bg-danger">Deleted</span>
                                <?php endif; ?>
                            </td>
                            <td class="col-action">
                                <a href="<?= $view->url('/admin/employees/show', ['id' => $employee->getId()]) ?>"
                                   class="btn btn-sm btn-outline-primary">View</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?= $view->partial('pagination', [
        'paginator' => $paginator,
        'path'      => '/admin/dashboard',
        'query'     => $filter->toQuery(),
    ]) ?>
<?php endif; ?>