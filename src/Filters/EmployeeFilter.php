<?php

declare(strict_types=1);

namespace App\Filters;

use App\Enums\EmployeeStatus;

/**
 * The admin employee list's filters, parsed from the URL query string.
 *
 *   ?q=rahim&status=active&department=4&deleted=1&page=2
 *
 * Invalid values fall back to the default instead of producing errors: this only READS data,
 * and a tampered URL should simply show an unfiltered (or empty) list.
 */
final class EmployeeFilter
{
    public const SEARCH_MAX_LENGTH = 100;

    private function __construct(
        private readonly string $search,
        private readonly ?EmployeeStatus $status,
        private readonly ?int $departmentId,
        private readonly bool $showDeleted,
        private readonly int $page,
    ) {
    }

    /**
     * @param array<string, string|null> $query Keys: q, status, department, deleted, page
     */
    public static function fromQuery(array $query): self
    {
        $search     = mb_substr(trim((string) ($query['q'] ?? '')), 0, self::SEARCH_MAX_LENGTH);
        $department = (string) ($query['department'] ?? '');
        $page       = (string) ($query['page'] ?? '');

        return new self(
            search:       $search,
            status:       EmployeeStatus::tryFrom((string) ($query['status'] ?? '')),
            departmentId: preg_match('/^[1-9]\d{0,9}$/', $department) === 1 ? (int) $department : null,
            showDeleted:  ($query['deleted'] ?? '') === '1',
            page:         preg_match('/^[1-9]\d{0,5}$/', $page) === 1 ? (int) $page : 1,
        );
    }

    public function search(): string
    {
        return $this->search;
    }

    /** null = all statuses */
    public function status(): ?EmployeeStatus
    {
        return $this->status;
    }

    /** null = all departments */
    public function departmentId(): ?int
    {
        return $this->departmentId;
    }

    public function showDeleted(): bool
    {
        return $this->showDeleted;
    }

    /** As requested; the Paginator clamps it to the real range. */
    public function page(): int
    {
        return $this->page;
    }

    /** True when no filter is active (the page number does not count). */
    public function isDefault(): bool
    {
        return $this->search === ''
            && $this->status === null
            && $this->departmentId === null
            && !$this->showDeleted;
    }

    /**
     * The active filters as URL parameters, WITHOUT the page (page links add their own).
     * Defaults are left out to keep URLs short.
     *
     * @return array<string, string|int>
     */
    public function toQuery(): array
    {
        $query = [];

        if ($this->search !== '') {
            $query['q'] = $this->search;
        }

        if ($this->status !== null) {
            $query['status'] = $this->status->value;
        }

        if ($this->departmentId !== null) {
            $query['department'] = $this->departmentId;
        }

        if ($this->showDeleted) {
            $query['deleted'] = 1;
        }

        return $query;
    }
}