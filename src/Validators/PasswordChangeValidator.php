<?php

declare(strict_types=1);

namespace App\Validators;

/**
 * "Change password" form (admin now, employee in Step 23):
 *   current_password, new_password, new_password_confirmation
 *
 * Whether current_password is CORRECT is checked by the Service (it needs the stored hash).
 */
final class PasswordChangeValidator extends Validator
{
    /**
     * @param array<string, string|list<string>> $input
     * @return array{current_password: string, new_password: string}
     */
    protected function rules(array $input): array
    {
        // Passwords are never trimmed.
        $current      = $this->raw($input, 'current_password');
        $new          = $this->raw($input, 'new_password');
        $confirmation = $this->raw($input, 'new_password_confirmation');

        $this->required('current_password', $current, 'Current password');

        if ($this->newPassword('new_password', $new, 'New password') && $current !== '' && $new === $current) {
            $this->addError('new_password', 'The new password must be different from the current one.');
        }

        if ($this->required('new_password_confirmation', $confirmation, 'Password confirmation')
            && !$this->hasError('new_password')
            && $confirmation !== $new
        ) {
            $this->addError('new_password_confirmation', 'The two new passwords do not match.');
        }

        return ['current_password' => $current, 'new_password' => $new];
    }
}