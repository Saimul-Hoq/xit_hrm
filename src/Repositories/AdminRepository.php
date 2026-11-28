<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Clock;
use App\Core\Database;
use App\Entities\Admin;

/**
 * All SQL for the `admins` table. Prepared statements only.
 *
 * The password hash is never part of the Admin entity: only findCredentialsByEmail()
 * and findPasswordHash() return it, separately, to the services that verify passwords.
 */
final class AdminRepository
{
    /** Every column EXCEPT password. */
    private const COLUMNS = 'id, name, email, phone, created_at, updated_at';

    public function __construct(
        private readonly Database $database,
        private readonly Clock $clock,
    ) {
    }

    /**
     * Used on every admin request to re-check that the logged-in admin still exists.
     */
    public function findById(int $id): ?Admin
    {
        $row = $this->database->fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM admins WHERE id = ?',
            [$id]
        );

        return $row === null ? null : Admin::fromArray($row, $this->clock);
    }

    /**
     * For login only. The email match is case-insensitive (utf8mb4_unicode_ci collation).
     *
     * @return array{admin: Admin, passwordHash: string}|null
     */
    public function findCredentialsByEmail(string $email): ?array
    {
        $row = $this->database->fetchOne(
            'SELECT ' . self::COLUMNS . ', password FROM admins WHERE email = ? LIMIT 1',
            [$email]
        );

        if ($row === null) {
            return null;
        }

        return [
            'admin'        => Admin::fromArray($row, $this->clock),
            'passwordHash' => (string) $row['password'],
        ];
    }

    /**
     * The stored hash of one admin, for verifying the current password before a change.
     */
    public function findPasswordHash(int $id): ?string
    {
        $row = $this->database->fetchOne('SELECT password FROM admins WHERE id = ?', [$id]);

        return $row === null ? null : (string) $row['password'];
    }

    /**
     * Stores a new password hash (login rehash, password change).
     * updated_at comes from PHP's Clock, never from SQL NOW().
     */
    public function updatePassword(int $id, string $passwordHash): void
    {
        $this->database->execute(
            'UPDATE admins SET password = ?, updated_at = ? WHERE id = ?',
            [$passwordHash, $this->clock->nowForDb(), $id]
        );
    }
}