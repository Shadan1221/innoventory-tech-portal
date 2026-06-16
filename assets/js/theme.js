/**
 * Tech Portal – Theme Toggle
 * Toggles [data-theme="dark"] on <body>.
 * Preference is saved to localStorage so it survives page reloads.
 */
(function () {
    // Restore saved preference immediately (before paint) to avoid flash
    const saved = localStorage.getItem('theme');
    if (saved === 'dark') {
        document.documentElement.setAttribute('data-theme', 'dark');
    }

    document.addEventListener('DOMContentLoaded', function () {
        // Apply to body as well (some rules target body[data-theme])
        const saved = localStorage.getItem('theme');
        if (saved === 'dark') {
            document.body.setAttribute('data-theme', 'dark');
        }

        // Wire up every element with id="themeToggle" or class="theme-toggle-btn"
        const btns = document.querySelectorAll('#themeToggle, .theme-toggle-btn');
        btns.forEach(function (btn) {
            btn.addEventListener('click', function () {
                const isDark = document.body.getAttribute('data-theme') === 'dark';
                if (isDark) {
                    document.body.removeAttribute('data-theme');
                    document.documentElement.removeAttribute('data-theme');
                    localStorage.setItem('theme', 'light');
                } else {
                    document.body.setAttribute('data-theme', 'dark');
                    document.documentElement.setAttribute('data-theme', 'dark');
                    localStorage.setItem('theme', 'dark');
                }
            });
        });
    });
})();
