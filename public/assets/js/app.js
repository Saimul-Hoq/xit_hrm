/*
 * XIT HRM - small UI behaviours shared by every page.
 * Loaded as an external file: the Content-Security-Policy forbids inline scripts.
 */
'use strict';

document.addEventListener('DOMContentLoaded', () => {
    // ------------------------------------------------------------------
    // Show / hide password
    //   <button type="button" data-password-toggle="inputId"> ... </button>
    // ------------------------------------------------------------------
    document.querySelectorAll('[data-password-toggle]').forEach((button) => {
        const input = document.getElementById(button.dataset.passwordToggle);

        if (!input) {
            return;
        }

        button.addEventListener('click', () => {
            const show = input.type === 'password';

            input.type = show ? 'text' : 'password';
            button.setAttribute('aria-pressed', String(show));
            button.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
            button.querySelector('.icon-eye')?.classList.toggle('d-none', show);
            button.querySelector('.icon-eye-off')?.classList.toggle('d-none', !show);
            input.focus();
        });

        // Never submit (or let the browser remember) a password as visible text.
        input.form?.addEventListener('submit', () => {
            input.type = 'password';
        });
    });
});