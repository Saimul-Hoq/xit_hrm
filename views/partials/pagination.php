<?php

declare(strict_types=1);

/**
 * Bootstrap page links for any list. Renders nothing when there is only one page.
 *
 * @var App\Core\View          $view
 * @var App\Core\Paginator     $paginator
 * @var string                 $path   e.g. '/admin/dashboard'
 * @var array<string, mixed>   $query  The current filters WITHOUT 'page'
 */

if ($paginator->lastPage() <= 1) {
    return;
}

// Page 1 gets no ?page=1, so the first page always has the same clean URL.
$pageUrl = static fn (int $page): string => $view->url($path, $page > 1 ? $query + ['page' => $page] : $query);
?>
<nav aria-label="Pages" class="mt-3">
    <ul class="pagination justify-content-center flex-wrap mb-0">
        <li class="page-item<?= $paginator->hasPrevious() ? '' : ' disabled' ?>">
            <?php if ($paginator->hasPrevious()): ?>
                <a class="page-link" href="<?= $pageUrl($paginator->previousPage()) ?>">Previous</a>
            <?php else: ?>
                <span class="page-link">Previous</span>
            <?php endif; ?>
        </li>

        <?php foreach ($paginator->pages() as $page): ?>
            <?php if ($page === null): ?>
                <li class="page-item disabled"><span class="page-link">…</span></li>
            <?php elseif ($page === $paginator->currentPage()): ?>
                <li class="page-item active" aria-current="page"><span class="page-link"><?= $view->e($page) ?></span></li>
            <?php else: ?>
                <li class="page-item"><a class="page-link" href="<?= $pageUrl($page) ?>"><?= $view->e($page) ?></a></li>
            <?php endif; ?>
        <?php endforeach; ?>

        <li class="page-item<?= $paginator->hasNext() ? '' : ' disabled' ?>">
            <?php if ($paginator->hasNext()): ?>
                <a class="page-link" href="<?= $pageUrl($paginator->nextPage()) ?>">Next</a>
            <?php else: ?>
                <span class="page-link">Next</span>
            <?php endif; ?>
        </li>
    </ul>
</nav>