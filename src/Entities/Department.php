<?php

declare(strict_types=1);

namespace App\Entities;

/**
 * One row of the `departments` table (Development, Sales, Digital Marketing, Data, Graphics).
 */
final class Department
{
    private function __construct(
        private readonly int $id,
        private readonly string $name,
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromArray(array $row): self
    {
        return new self(
            id:   (int) $row['id'],
            name: (string) $row['name'],
        );
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }
}