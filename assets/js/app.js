/**
 * InvoiceFlow — Global JavaScript
 * File: invoiceflow/assets/js/app.js
 */

/**
 * Theme switcher — shared by every [data-theme-value] control on the
 * page (includes/navbar.php's account-menu switcher, users/profile.php's
 * Preferences card). Applies the change instantly client-side, then
 * persists it (DB + if_theme cookie) via users/theme.php so the next
 * server render — any page, any device — picks it up with no flash.
 * Server-side resolution lives in includes/functions.php's
 * resolveThemeClass()/currentThemePreference(); this is only the
 * write path plus the same-page instant feedback.
 */
window.IF_applyTheme = function (pref) {
    var html = document.documentElement;
    var dark = pref === 'dark' ||
        (pref === 'system' && window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);
    html.classList.toggle('dark', dark);
    html.setAttribute('data-bs-theme', dark ? 'dark' : 'light');
    html.setAttribute('data-theme-pref', pref);
    document.querySelectorAll('[data-theme-value]').forEach(function (btn) {
        btn.classList.toggle('active', btn.dataset.themeValue === pref);
    });
};

/**
 * Print light-lock, part 2. assets/css/style.css wraps all of its own
 * dark-mode CSS (including the html.dark token overrides) in
 * `@media not print`, so our own rules already fall back to light on
 * paper. But Bootstrap's CDN stylesheet has its own internal
 * [data-bs-theme="dark"] rules (card/table/form backgrounds etc.) that
 * we don't control and can't wrap in a media query — and
 * data-bs-theme is a plain HTML attribute, not something `@media`
 * can override. So: flip it to "light" for the brief window an actual
 * print is in flight, and restore it after. `beforeprint`/`afterprint`
 * fire for both the print dialog and Ctrl+P.
 */
(function () {
    'use strict';
    var savedBsTheme = null;
    window.addEventListener('beforeprint', function () {
        savedBsTheme = document.documentElement.getAttribute('data-bs-theme');
        document.documentElement.setAttribute('data-bs-theme', 'light');
    });
    window.addEventListener('afterprint', function () {
        if (savedBsTheme !== null) {
            document.documentElement.setAttribute('data-bs-theme', savedBsTheme);
        }
    });
})();

(function () {
    'use strict';

    // Sync every switcher's active state to how the server (or the
    // system-preference script in <head>) already resolved this load.
    window.IF_applyTheme(document.documentElement.getAttribute('data-theme-pref') || 'system');

    document.querySelectorAll('[data-theme-value]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var pref = btn.dataset.themeValue;
            window.IF_applyTheme(pref);

            var csrf = document.querySelector('meta[name="csrf-token"]');
            var appUrl = document.querySelector('meta[name="app-url"]');
            var base = appUrl ? appUrl.content.replace(/\/+$/, '') : '';
            var fd = new FormData();
            fd.append('csrf_token', csrf ? csrf.content : '');
            fd.append('theme', pref);
            fetch(base + '/users/theme.php', { method: 'POST', body: fd });
        });
    });

    /* ── Sidebar Toggle (Mobile) ────────────────────────── */
    const sidebar       = document.getElementById('sidebar');
    const sidebarToggle = document.getElementById('sidebarToggle');
    const sidebarClose  = document.getElementById('sidebarClose');

    if (sidebarToggle && sidebar) {
        sidebarToggle.addEventListener('click', () => sidebar.classList.toggle('show'));
    }
    if (sidebarClose && sidebar) {
        sidebarClose.addEventListener('click', () => sidebar.classList.remove('show'));
    }

    // Close sidebar when clicking outside on mobile
    document.addEventListener('click', function (e) {
        if (sidebar && sidebar.classList.contains('show')) {
            if (!sidebar.contains(e.target) && e.target !== sidebarToggle) {
                sidebar.classList.remove('show');
            }
        }
    });

    // Theme is now handled entirely server-side (includes/header.php) plus
    // includes/navbar.php's theme switcher — see users/theme.php. Stale
    // 'ifDarkMode' values from the old client-only toggle are no longer read.
    try { localStorage.removeItem('ifDarkMode'); } catch (e) {}
    try { localStorage.removeItem('theme'); } catch (e) {}
    try { localStorage.removeItem('invoiceflow-theme'); } catch (e) {}

    /* ── Auto-dismiss Flash Alerts (5 seconds) ──────────── */
    document.querySelectorAll('.alert-dismissible').forEach(alert => {
        setTimeout(() => {
            const instance = bootstrap.Alert.getOrCreateInstance(alert);
            if (instance) instance.close();
        }, 5000);
    });

})();