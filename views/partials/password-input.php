<?php

declare(strict_types=1);

/**
 * A password field with a show/hide (eye) button INSIDE the field. Use it for EVERY password field.
 *
 *   <?= $view->partial('password-input', [
 *       'id'           => 'password',
 *       'name'         => 'password',
 *       'label'        => 'Password',
 *       'errors'       => $errors,
 *       'autocomplete' => 'current-password',   // or 'new-password'
 *   ]) ?>
 *
 * The value is never pre-filled. Styling: .password-field / .password-toggle in assets/css/app.css.
 * Behaviour: assets/js/app.js. Icons: Feather icons (MIT licence).
 *
 * @var App\Core\View          $view
 * @var string                 $id
 * @var string                 $name
 * @var string                 $label
 * @var array<string, string>  $errors
 * @var string                 $autocomplete
 */

$invalid = isset($errors[$name]);
?>
<label for="<?= $view->e($id) ?>" class="form-label"><?= $view->e($label) ?></label>
<div class="password-field">
    <input type="password" id="<?= $view->e($id) ?>" name="<?= $view->e($name) ?>"
           class="form-control<?= $invalid ? ' is-invalid' : '' ?>"
           autocomplete="<?= $view->e($autocomplete) ?>">
    <button type="button" class="password-toggle"
            data-password-toggle="<?= $view->e($id) ?>"
            aria-label="Show password" aria-pressed="false">
        <svg class="icon-eye" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"
             stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
            <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
            <circle cx="12" cy="12" r="3"/>
        </svg>
        <svg class="icon-eye-off d-none" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"
             stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
            <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/>
            <line x1="1" y1="1" x2="23" y2="23"/>
        </svg>
    </button>
</div>
<?= $view->fieldError($errors, $name) ?>