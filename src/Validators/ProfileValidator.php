<?php

declare(strict_types=1);

namespace App\Validators;

/**
 * First-login profile completion: new password (twice) + Category B fields. Format only.
 * "Different from the temporary password" and "birth date in the past" need the database / Clock,
 * so ProfileService checks those.
 *
 * Step 23 adds the photo; the profile edit form (Step 23) reuses the field rules.
 */
final class ProfileValidator extends Validator
{
    /** Digits with an optional leading +, spaces or hyphens between: "+880 1711-123456". */
    public const PHONE_PATTERN = '/^\+?[0-9][0-9 -]{5,18}[0-9]$/';

    /** Bangladeshi NID: 10 (smart card), 13 or 17 (old) digits. */
    public const NID_PATTERN = '/^(?:\d{10}|\d{13}|\d{17})$/';

    /**
     * @param array<string, string|list<string>> $input
     * @return array{
     *     newPassword: string, phone: string, secondPhone: string|null, personalEmail: string,
     *     nid: string, birthDate: string, address: string
     * }
     */
    protected function rules(array $input): array
    {
        // ---- password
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

        // ---- personal details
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

        if ($this->required('nid', $nid, 'NID') && preg_match(self::NID_PATTERN, $nid) !== 1) {
            $this->addError('nid', 'NID must be 10, 13 or 17 digits.');
        }

        $this->required('birth_date', $birthDate, 'Birth date');
        $this->date('birth_date', $birthDate, 'Birth date');

        $this->required('address', $address, 'Address');
        $this->maxLength('address', $address, 255, 'Address');

        return [
            'newPassword'   => $newPassword,
            'phone'         => $phone,
            'secondPhone'   => $secondPhone === '' ? null : $secondPhone,
            'personalEmail' => $personalEmail,
            'nid'           => $nid,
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