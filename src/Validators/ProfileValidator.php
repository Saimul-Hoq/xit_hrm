<?php

declare(strict_types=1);

namespace App\Validators;

/**
 * The employee's own profile form, in two modes:
 *
 *   validate()          first-login completion: new password (twice) + Category B fields
 *   validateForEdit()   later edits: Category B fields only (no password here)
 *
 * In BOTH modes the photo and the NID are optional. The photo itself is checked by
 * FileUploadService. "Different from the temporary password", "birth date in the past" and
 * "main phone not used by another employee" are checked by ProfileService.
 */
final class ProfileValidator extends Validator
{
    /** Digits with an optional leading +, spaces or hyphens between: "+880 1711-123456". */
    public const PHONE_PATTERN = '/^\+?[0-9][0-9 -]{5,18}[0-9]$/';

    /** Bangladeshi NID: 10 (smart card), 13 or 17 (old) digits. */
    public const NID_PATTERN = '/^(?:\d{10}|\d{13}|\d{17})$/';

    private bool $forEdit = false;

    /**
     * The form in which a phone number is compared for uniqueness (stored in employees.phone_key):
     * digits only, international prefix 00 dropped, Bangladeshi 880 turned into the local 0.
     *   "01711-123456", "+880 1711 123456", "008801711123456"  →  "01711123456"
     *
     * The SQL that filled phone_key for existing rows uses the same rule: change both together.
     */
    public static function phoneKey(string $phone): string
    {
        $digits = (string) preg_replace('/\D+/', '', $phone);

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }

        if (str_starts_with($digits, '880')) {
            $digits = '0' . substr($digits, 3);
        }

        return $digits;
    }

    /**
     * @param array<string, string|list<string>> $input
     * @return array{
     *     phone: string, phoneKey: string, secondPhone: string|null, personalEmail: string,
     *     nid: string|null, birthDate: string, address: string
     * }
     */
    public function validateForEdit(array $input): array
    {
        $this->forEdit = true;

        try {
            return $this->validate($input);
        } finally {
            $this->forEdit = false;
        }
    }

    /**
     * @param array<string, string|list<string>> $input
     * @return array<string, mixed> Completion mode adds 'newPassword'
     */
    protected function rules(array $input): array
    {
        $clean = [];

        if (!$this->forEdit) {
            $newPassword  = $this->raw($input, 'new_password');
            $confirmation = $this->raw($input, 'new_password_confirmation');

            $this->newPassword('new_password', $newPassword, 'New password');

            if (
                $this->required('new_password_confirmation', $confirmation, 'Password confirmation')
                && !$this->hasError('new_password')
                && !hash_equals($newPassword, $confirmation)
            ) {
                $this->addError('new_password_confirmation', 'The two passwords do not match.');
            }

            $clean['newPassword'] = $newPassword;
        }

        $phone         = $this->phoneText($input, 'phone');
        $secondPhone   = $this->phoneText($input, 'second_phone');
        $personalEmail = mb_strtolower($this->text($input, 'personal_email'));
        $nid           = (string) preg_replace('/[\s-]+/', '', $this->text($input, 'nid'));
        $birthDate     = $this->text($input, 'birth_date');
        $address       = $this->text($input, 'address');

        if ($this->required('phone', $phone, 'Phone')) {
            $this->phone('phone', $phone, 'Phone');
        }

        $this->phone('second_phone', $secondPhone, 'Second phone'); // optional: '' passes

        $this->required('personal_email', $personalEmail, 'Personal email');
        $this->email('personal_email', $personalEmail, 'Personal email');
        $this->maxLength('personal_email', $personalEmail, 255, 'Personal email');

        // Optional: only checked when something was typed.
        if ($nid !== '' && preg_match(self::NID_PATTERN, $nid) !== 1) {
            $this->addError('nid', 'NID must be 10, 13 or 17 digits.');
        }

        $this->required('birth_date', $birthDate, 'Birth date');
        $this->date('birth_date', $birthDate, 'Birth date');

        $this->required('address', $address, 'Address');
        $this->maxLength('address', $address, 255, 'Address');

        return $clean + [
            'phone'         => $phone,
            'phoneKey'      => self::phoneKey($phone),
            'secondPhone'   => $secondPhone === '' ? null : $secondPhone,
            'personalEmail' => $personalEmail,
            'nid'           => $nid === '' ? null : $nid,
            'birthDate'     => $birthDate,
            'address'       => $address,
        ];
    }

    /**
     * Trimmed, with runs of spaces collapsed to one ("+880  1711" → "+880 1711").
     *
     * @param array<string, string|list<string>> $input
     */
    private function phoneText(array $input, string $field): string
    {
        return (string) preg_replace('/\s+/', ' ', $this->text($input, $field));
    }

    private function phone(string $field, string $value, string $label): void
    {
        if ($this->hasError($field) || $value === '') {
            return;
        }

        if (mb_strlen($value) > 20 || preg_match(self::PHONE_PATTERN, $value) !== 1) {
            $this->addError($field, "{$label} must be a phone number: digits, an optional leading +, spaces or hyphens (7–20 characters).");
        }
    }
}