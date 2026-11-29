<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Entities\Department;
use App\Entities\Employee;
use App\Exceptions\AuthorizationException;
use App\Exceptions\BusinessRuleException;
use App\Exceptions\DatabaseException;
use App\Exceptions\ValidationException;
use App\Repositories\DepartmentRepository;
use App\Repositories\EmployeeRepository;
use Throwable;

/**
 * The employee's OWN account and profile: first-login completion, viewing, editing Category B
 * fields, adding / replacing / removing the photo, changing the password.
 *
 * Rules enforced here: the main phone is not used by another employee (checked first, with the
 * UNIQUE phone_key index as the backstop for two saves at the same moment). The second phone may repeat.
 *
 * File + database row are kept in step: a new photo file is deleted again if the UPDATE fails,
 * and an old photo file is deleted only after the UPDATE succeeded.
 */
final class ProfileService
{
    private const EARLIEST_BIRTH_DATE = '1900-01-01';

    private const PHONE_TAKEN = 'This phone number is already used by another employee.';

    public function __construct(
        private readonly EmployeeRepository $employees,
        private readonly DepartmentRepository $departments,
        private readonly FileUploadService $uploads,
        private readonly AuthService $auth,
        private readonly Clock $clock,
    ) {
    }

    /**
     * @return list<Department>
     */
    public function departmentsOf(Employee $employee): array
    {
        return $this->departments->findForEmployee($employee->getId());
    }

    /** "2 MB", for the "upload too large" message. */
    public function photoSizeLabel(): string
    {
        return $this->uploads->maxSizeLabel();
    }

    /**
     * New password + Category B fields (+ optional photo), saved in ONE update;
     * then the session is renewed.
     *
     * @param array{
     *     newPassword: string, phone: string, phoneKey: string, secondPhone: string|null,
     *     personalEmail: string, nid: string|null, birthDate: string, address: string
     * } $data Output of ProfileValidator::validate()
     * @param array{error: int, tmpName: string, size: int}|null $photo Request::file('photo')
     *
     * @throws BusinessRuleException Already completed
     * @throws ValidationException   Same as the temporary password, phone taken, birth date, or photo problems
     */
    public function completeProfile(Employee $employee, array $data, ?array $photo): void
    {
        if ($employee->isProfileComplete()) {
            throw new BusinessRuleException('Your profile is already complete.');
        }

        $currentHash = $this->currentHash($employee);

        $errors = [];

        // The temporary password is only stored as a hash: compare by verifying against it.
        if (password_verify($data['newPassword'], $currentHash)) {
            $errors['new_password'] = 'Choose a password that is different from your temporary password.';
        }

        $errors += $this->profileErrors($employee, $data);

        if ($errors !== []) {
            throw new ValidationException($errors); // no file is written for a form that fails anyway
        }

        // Optional: stored only when one was chosen.
        $photoName = $this->uploads->hasFile($photo) ? $this->uploads->storePhoto($photo) : null;

        try {
            $saved = $this->employees->completeProfile(
                id:            $employee->getId(),
                passwordHash:  password_hash($data['newPassword'], PASSWORD_DEFAULT),
                phone:         $data['phone'],
                phoneKey:      $data['phoneKey'],
                secondPhone:   $data['secondPhone'],
                personalEmail: $data['personalEmail'],
                nid:           $data['nid'],
                address:       $data['address'],
                birthDate:     $data['birthDate'],
                photoPath:     $photoName,
            );
        } catch (Throwable $exception) {
            $this->uploads->deletePhoto($photoName);
            throw $this->phoneTakenOr($exception);
        }

        if ($saved === 0) {
            $this->uploads->deletePhoto($photoName);
            throw new BusinessRuleException('Your profile was already completed in another tab.');
        }

        // The password changed: new session id + CSRF token.
        $this->auth->renewSession();
    }

    /**
     * Category B fields; the photo is replaced only when a new one was chosen.
     *
     * @param array{
     *     phone: string, phoneKey: string, secondPhone: string|null, personalEmail: string,
     *     nid: string|null, birthDate: string, address: string
     * } $data Output of ProfileValidator::validateForEdit()
     * @param array{error: int, tmpName: string, size: int}|null $photo
     *
     * @throws ValidationException   Phone taken, birth date or photo problems
     * @throws BusinessRuleException The account was deleted meanwhile
     */
    public function updateProfile(Employee $employee, array $data, ?array $photo): void
    {
        $errors = $this->profileErrors($employee, $data);

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $newPhoto = $this->uploads->hasFile($photo) ? $this->uploads->storePhoto($photo) : null;

        try {
            $saved = $this->employees->updateProfile(
                id:            $employee->getId(),
                phone:         $data['phone'],
                phoneKey:      $data['phoneKey'],
                secondPhone:   $data['secondPhone'],
                personalEmail: $data['personalEmail'],
                nid:           $data['nid'],
                address:       $data['address'],
                birthDate:     $data['birthDate'],
                photoPath:     $newPhoto ?? $employee->getPhotoPath(),
            );
        } catch (Throwable $exception) {
            $this->uploads->deletePhoto($newPhoto);
            throw $this->phoneTakenOr($exception);
        }

        if ($saved === 0) {
            $this->uploads->deletePhoto($newPhoto);
            throw new BusinessRuleException('Your profile could not be saved.');
        }

        if ($newPhoto !== null) {
            $this->uploads->deletePhoto($employee->getPhotoPath()); // the old one, only after success
        }
    }

    /**
     * Clears photo_path first, then deletes the file (only after the row no longer points to it).
     *
     * @throws BusinessRuleException No photo, or the account was deleted meanwhile
     */
    public function removePhoto(Employee $employee): void
    {
        $current = $employee->getPhotoPath();

        if ($current === null) {
            throw new BusinessRuleException('You have no photo to remove.');
        }

        if ($this->employees->updatePhotoPath($employee->getId(), null) === 0) {
            throw new BusinessRuleException('Your photo could not be removed.');
        }

        $this->uploads->deletePhoto($current);
    }

    /**
     * Same rules as the admin's password change (AdminAccountService):
     * verify the current password, store the new hash, renew the session.
     * Format rules (length, match, different from current) were already checked by PasswordChangeValidator.
     *
     * @throws ValidationException   The current password is wrong
     * @throws BusinessRuleException The account was deleted meanwhile
     */
    public function changePassword(
        Employee $employee,
        #[\SensitiveParameter] string $currentPassword,
        #[\SensitiveParameter] string $newPassword,
    ): void {
        if (!password_verify($currentPassword, $this->currentHash($employee))) {
            throw new ValidationException(['current_password' => 'The current password is incorrect.']);
        }

        $saved = $this->employees->updatePassword($employee->getId(), password_hash($newPassword, PASSWORD_DEFAULT));

        if ($saved === 0) {
            throw new BusinessRuleException('Your password could not be changed.');
        }

        // New session id + CSRF token: a copied session cookie stops working here.
        $this->auth->renewSession();
    }

    // ------------------------------------------------------------------ helpers

    private function currentHash(Employee $employee): string
    {
        return $this->employees->findPasswordHash($employee->getId())
            ?? throw new AuthorizationException("Employee {$employee->getId()} has no row.");
    }

    /**
     * Rules shared by completion and editing: main phone free, birth date sensible.
     *
     * @param array{phoneKey: string, birthDate: string} $data
     * @return array<string, string> field => message
     */
    private function profileErrors(Employee $employee, array $data): array
    {
        $errors = [];

        if ($this->employees->existsByPhoneKey($data['phoneKey'], $employee->getId())) {
            $errors['phone'] = self::PHONE_TAKEN;
        }

        $birthDateError = $this->birthDateError($data['birthDate']);

        if ($birthDateError !== null) {
            $errors['birth_date'] = $birthDateError;
        }

        return $errors;
    }

    /**
     * Another employee saved the same main phone a moment ago: the UNIQUE phone_key index caught it.
     * (phone_key is the only unique column these profile UPDATEs write.) Anything else is rethrown as is.
     */
    private function phoneTakenOr(Throwable $exception): Throwable
    {
        if ($exception instanceof DatabaseException && $exception->isDuplicateKey()) {
            return new ValidationException(['phone' => self::PHONE_TAKEN]);
        }

        return $exception;
    }

    /** YYYY-MM-DD strings compare correctly as text. */
    private function birthDateError(string $birthDate): ?string
    {
        if ($birthDate >= $this->clock->todayForDb()) {
            return 'Birth date must be in the past.';
        }

        if ($birthDate < self::EARLIEST_BIRTH_DATE) {
            return 'Please enter your real birth date.';
        }

        return null;
    }
}