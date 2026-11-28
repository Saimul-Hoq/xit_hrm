<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * An employee's status. The string value matches the database ENUM('active','inactive').
 *
 * Inactive employees cannot log in, are hidden from the landing page,
 * and are the only ones that may be (soft-)deleted.
 */
enum EmployeeStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';

    /**
     * Text for screens ("Active" / "Inactive").
     */
    public function label(): string
    {
        return match ($this) {
            self::Active   => 'Active',
            self::Inactive => 'Inactive',
        };
    }
}