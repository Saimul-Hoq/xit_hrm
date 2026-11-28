<?php

declare(strict_types=1);

namespace App\Controllers\Public;

use App\Core\Request;
use App\Core\View;
use App\Services\AuthService;

/**
 * GET /  The landing page: who is logging in? Name + designation only, with a name search.
 */
final class LandingController
{
    private const SEARCH_MAX_LENGTH = 100;

    public function __construct(
        private readonly AuthService $auth,
        private readonly View $view,
    ) {
    }

    public function index(Request $request): void
    {
        $search = mb_substr(trim((string) $request->query('q')), 0, self::SEARCH_MAX_LENGTH);

        echo $this->view->render('public/landing', [
            'title'     => 'Log in',
            'search'    => $search,
            'employees' => $this->auth->loginCandidates($search),
        ], 'guest');
    }
}