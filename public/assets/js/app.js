'use strict';

/**
 * Small progressive enhancements. Everything here is wired through data-* attributes,
 * because the CSP forbids inline scripts (no onclick="..." / onsubmit="...").
 *
 *   [data-password-toggle="<input id>"]  show/hide a password field (views/partials/password-input.php)
 *   form[data-confirm="<question>"]      ask before submitting (e.g. delete an employee)
 *
 * The server never relies on these: rules are enforced in the services.
 */
document.addEventListener('DOMContentLoaded', () => {
    initPasswordToggles();
    initConfirmations();
});

function initPasswordToggles() {
    document.querySelectorAll('[data-password-toggle]').forEach((button) => {
        const input = document.getElementById(button.dataset.passwordToggle);

        if (!input) {
            return;
        }

        const eye    = button.querySelector('.icon-eye');
        const eyeOff = button.querySelector('.icon-eye-off');

        const setVisible = (visible) => {
            input.type = visible ? 'text' : 'password';
            button.setAttribute('aria-pressed', visible ? 'true' : 'false');
            button.setAttribute('aria-label', visible ? 'Hide password' : 'Show password');
            eye?.classList.toggle('d-none', visible);
            eyeOff?.classList.toggle('d-none', !visible);
        };

        button.addEventListener('click', () => {
            setVisible(input.type === 'password');
            input.focus();
        });

        // Never submit (or let the browser remember) the field while it is shown as plain text.
        input.form?.addEventListener('submit', () => setVisible(false));
    });
}

function initConfirmations() {
    document.querySelectorAll('form[data-confirm]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (!window.confirm(form.dataset.confirm)) {
                event.preventDefault();
            }
        });
    });
}