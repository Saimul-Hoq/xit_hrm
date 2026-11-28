<?php

declare(strict_types=1);

namespace App\Core;

use App\Exceptions\BusinessRuleException;

/**
 * Cross-Site Request Forgery protection (synchronizer token pattern).
 *
 * - One random token per session, stored in the Session.
 * - Every POST form carries it in a hidden field named Csrf::FIELD_NAME.
 * - Controllers start every POST action with assertValid().
 * - rotate() after login (privilege change); logout destroys the session and the token with it.
 *
 * The HTML for the hidden field is produced by View, not here.
 */
final class Csrf
{
    /** Name of the hidden form field. */
    public const FIELD_NAME = '_csrf';

    private const SESSION_KEY = 'csrf_token';

    /** 32 bytes = 256 bits = 64 hex characters. */
    private const TOKEN_BYTES = 32;

    public function __construct(private readonly Session $session)
    {
    }

    /**
     * The current session's token, created on first use.
     */
    public function token(): string
    {
        $token = $this->session->get(self::SESSION_KEY);

        if (!is_string($token) || $token === '') {
            $token = $this->generate();
        }

        return $token;
    }

    /**
     * True only if a token exists in the session AND the submitted value matches it exactly.
     * Never creates a token: a session without one cannot have produced a valid form.
     */
    public function isValid(?string $submitted): bool
    {
        $expected = $this->session->get(self::SESSION_KEY);

        if (!is_string($expected) || $expected === '' || $submitted === null || $submitted === '') {
            return false;
        }

        // Constant-time comparison: no timing leak.
        return hash_equals($expected, $submitted);
    }

    /**
     * First line of every POST action.
     *
     * A failure usually means the page was open so long that the session expired,
     * so the user is sent back with a friendly message (via ErrorHandler) instead of a 403.
     * Nothing else of the action runs either way.
     */
    public function assertValid(?string $submitted): void
    {
        if (!$this->isValid($submitted)) {
            throw new BusinessRuleException('Your form has expired. Please try again.');
        }
    }

    /**
     * Replaces the token. Call after login, together with Session::regenerate().
     */
    public function rotate(): void
    {
        $this->generate();
    }

    private function generate(): string
    {
        $token = bin2hex(random_bytes(self::TOKEN_BYTES));
        $this->session->set(self::SESSION_KEY, $token);

        return $token;
    }
}