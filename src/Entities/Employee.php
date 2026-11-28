<?php

declare(strict_types=1);

namespace App\Entities;

use App\Core\Clock;
use App\Enums\EmployeeStatus;
use DateTimeImmutable;

/**
 * One row of the `employees` table, as a typed, read-only object.
 *
 * Two identifiers - do not mix them up:
 *   getId()          internal number (primary key, foreign keys, URLs)   e.g. 7
 *   getEmployeeId()  human-readable code shown to people                 e.g. "XIT-007"
 *
 * Category A fields (set by the admin) are never null.
 * Category B fields (filled in by the employee at first login) are null until then.
 *
 * Deliberately has NO password hash (same rule as Admin): entities may reach views.
 */
final class Employee
{
    private function __construct(
        private readonly int $id,
        // Category A
        private readonly string $employeeId,
        private readonly string $name,
        private readonly string $designation,
        private readonly string $xitEmail,
        private readonly DateTimeImmutable $joiningDate,
        private readonly EmployeeStatus $status,
        private readonly int $shiftDurationMinutes,
        // Category B
        private readonly ?string $phone,
        private readonly ?string $secondPhone,
        private readonly ?string $personalEmail,
        private readonly ?string $nid,
        private readonly ?string $photoPath,
        private readonly ?string $address,
        private readonly ?DateTimeImmutable $birthDate,
        // Lifecycle
        private readonly ?DateTimeImmutable $profileCompletedAt,
        private readonly ?DateTimeImmutable $deletedAt,
        private readonly DateTimeImmutable $createdAt,
        private readonly DateTimeImmutable $updatedAt,
    ) {
    }

    /**
     * Builds an Employee from a database row. Any `password` column in the row is ignored.
     *
     * @param array<string, mixed> $row
     */
    public static function fromArray(array $row, Clock $clock): self
    {
        return new self(
            id:                   (int) $row['id'],
            employeeId:           (string) $row['employee_id'],
            name:                 (string) $row['name'],
            designation:          (string) $row['designation'],
            xitEmail:             (string) $row['xit_email'],
            joiningDate:          $clock->fromDbDate((string) $row['joining_date']),
            status:               EmployeeStatus::from((string) $row['status']),
            shiftDurationMinutes: (int) $row['shift_duration_minutes'],
            phone:                self::nullableString($row['phone']),
            secondPhone:          self::nullableString($row['second_phone']),
            personalEmail:        self::nullableString($row['personal_email']),
            nid:                  self::nullableString($row['nid']),
            photoPath:            self::nullableString($row['photo_path']),
            address:              self::nullableString($row['address']),
            birthDate:            $row['birth_date'] === null ? null : $clock->fromDbDate((string) $row['birth_date']),
            profileCompletedAt:   self::nullableDateTime($row['profile_completed_at'], $clock),
            deletedAt:            self::nullableDateTime($row['deleted_at'], $clock),
            createdAt:            $clock->fromDbDateTime((string) $row['created_at']),
            updatedAt:            $clock->fromDbDateTime((string) $row['updated_at']),
        );
    }

    // ------------------------------------------------------------------ state questions

    public function isActive(): bool
    {
        return $this->status === EmployeeStatus::Active;
    }

    public function isDeleted(): bool
    {
        return $this->deletedAt !== null;
    }

    public function isProfileComplete(): bool
    {
        return $this->profileCompletedAt !== null;
    }

    // ------------------------------------------------------------------ getters

    public function getId(): int
    {
        return $this->id;
    }

    public function getEmployeeId(): string
    {
        return $this->employeeId;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getDesignation(): string
    {
        return $this->designation;
    }

    public function getXitEmail(): string
    {
        return $this->xitEmail;
    }

    public function getJoiningDate(): DateTimeImmutable
    {
        return $this->joiningDate;
    }

    public function getStatus(): EmployeeStatus
    {
        return $this->status;
    }

    public function getShiftDurationMinutes(): int
    {
        return $this->shiftDurationMinutes;
    }

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    public function getSecondPhone(): ?string
    {
        return $this->secondPhone;
    }

    public function getPersonalEmail(): ?string
    {
        return $this->personalEmail;
    }

    public function getNid(): ?string
    {
        return $this->nid;
    }

    public function getPhotoPath(): ?string
    {
        return $this->photoPath;
    }

    public function getAddress(): ?string
    {
        return $this->address;
    }

    public function getBirthDate(): ?DateTimeImmutable
    {
        return $this->birthDate;
    }

    public function getProfileCompletedAt(): ?DateTimeImmutable
    {
        return $this->profileCompletedAt;
    }

    public function getDeletedAt(): ?DateTimeImmutable
    {
        return $this->deletedAt;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    // ------------------------------------------------------------------ hydration helpers

    private static function nullableString(mixed $value): ?string
    {
        return $value === null ? null : (string) $value;
    }

    private static function nullableDateTime(mixed $value, Clock $clock): ?DateTimeImmutable
    {
        return $value === null ? null : $clock->fromDbDateTime((string) $value);
    }
}