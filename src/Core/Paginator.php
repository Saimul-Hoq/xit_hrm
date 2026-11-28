<?php

declare(strict_types=1);

namespace App\Core;

use InvalidArgumentException;

/**
 * Page arithmetic for any list: given the total and the page size, which page are we on,
 * what OFFSET/LIMIT to query, and which page numbers to show.
 *
 * The requested page is CLAMPED into 1..lastPage, so ?page=99 shows the last page
 * and ?page=0 shows the first.
 */
final class Paginator
{
    private readonly int $lastPage;

    private readonly int $currentPage;

    public function __construct(
        private readonly int $totalItems,
        private readonly int $perPage,
        int $requestedPage,
    ) {
        if ($totalItems < 0 || $perPage < 1) {
            throw new InvalidArgumentException('Paginator needs totalItems >= 0 and perPage >= 1.');
        }

        $this->lastPage    = max(1, intdiv($totalItems + $perPage - 1, $perPage));
        $this->currentPage = min(max(1, $requestedPage), $this->lastPage);
    }

    public function totalItems(): int
    {
        return $this->totalItems;
    }

    public function currentPage(): int
    {
        return $this->currentPage;
    }

    public function lastPage(): int
    {
        return $this->lastPage;
    }

    /** SQL LIMIT */
    public function limit(): int
    {
        return $this->perPage;
    }

    /** SQL OFFSET */
    public function offset(): int
    {
        return ($this->currentPage - 1) * $this->perPage;
    }

    public function hasPrevious(): bool
    {
        return $this->currentPage > 1;
    }

    public function hasNext(): bool
    {
        return $this->currentPage < $this->lastPage;
    }

    public function previousPage(): int
    {
        return max(1, $this->currentPage - 1);
    }

    public function nextPage(): int
    {
        return min($this->lastPage, $this->currentPage + 1);
    }

    /** Position of the first item on this page, 1-based ("Showing 16–30 of 42"). 0 when empty. */
    public function firstItem(): int
    {
        return $this->totalItems === 0 ? 0 : $this->offset() + 1;
    }

    /** Position of the last item on this page. */
    public function lastItem(): int
    {
        return min($this->offset() + $this->perPage, $this->totalItems);
    }

    /**
     * Page numbers to display; null marks a gap ("…").
     * First and last always, plus $window pages either side of the current one:
     *   current 6 of 20 → [1, null, 4, 5, 6, 7, 8, null, 20]
     *
     * @return list<int|null>
     */
    public function pages(int $window = 2): array
    {
        $pages = [];

        for ($page = 1; $page <= $this->lastPage; $page++) {
            $visible = $page === 1
                || $page === $this->lastPage
                || abs($page - $this->currentPage) <= $window;

            if ($visible) {
                $pages[] = $page;
            } elseif (end($pages) !== null) {
                $pages[] = null; // one gap marker, not one per hidden page
            }
        }

        return $pages;
    }
}