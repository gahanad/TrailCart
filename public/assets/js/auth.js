'use strict';

document.addEventListener('DOMContentLoaded', () => {
    const toggleButtons = document.querySelectorAll('[data-toggle-password]');

    toggleButtons.forEach((button) => {
        button.addEventListener('click', () => {
            const targetId = button.getAttribute('data-toggle-password');
            if (!targetId) {
                return;
            }

            const input = document.getElementById(targetId);
            if (!(input instanceof HTMLInputElement)) {
                return;
            }

            const isCurrentlyHidden = input.type === 'password';
            input.type = isCurrentlyHidden ? 'text' : 'password';
            button.setAttribute('aria-pressed', isCurrentlyHidden ? 'true' : 'false');
            button.setAttribute(
                'aria-label',
                isCurrentlyHidden ? 'Hide password' : 'Show password'
            );

            const showIcon = button.querySelector('[data-icon-show]');
            const hideIcon = button.querySelector('[data-icon-hide]');

            if (showIcon && hideIcon) {
                showIcon.classList.toggle('hidden', isCurrentlyHidden);
                hideIcon.classList.toggle('hidden', !isCurrentlyHidden);
            }
        });
    });
});
