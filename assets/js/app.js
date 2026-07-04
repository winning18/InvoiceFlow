/**
 * InvoiceFlow — Global JavaScript
 * File: invoiceflow/assets/js/app.js
 */
(function () {
    'use strict';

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

    /* ── Dark Mode Toggle ───────────────────────────────── */
    const darkToggle = document.getElementById('darkModeToggle');
    const darkIcon   = document.getElementById('darkModeIcon');
    const htmlEl     = document.documentElement;

    // Apply saved preference on every page load
    if (localStorage.getItem('ifDarkMode') === 'true') {
        htmlEl.setAttribute('data-bs-theme', 'dark');
        if (darkIcon) {
            darkIcon.classList.replace('bi-moon-fill', 'bi-sun-fill');
        }
    }

    if (darkToggle) {
        darkToggle.addEventListener('click', () => {
            const isDark = htmlEl.getAttribute('data-bs-theme') === 'dark';
            htmlEl.setAttribute('data-bs-theme', isDark ? 'light' : 'dark');
            localStorage.setItem('ifDarkMode', String(!isDark));
            if (darkIcon) {
                darkIcon.classList.toggle('bi-moon-fill',  !isDark);
                darkIcon.classList.toggle('bi-sun-fill',    isDark);
            }
        });
    }

    /* ── Auto-dismiss Flash Alerts (5 seconds) ──────────── */
    document.querySelectorAll('.alert-dismissible').forEach(alert => {
        setTimeout(() => {
            const instance = bootstrap.Alert.getOrCreateInstance(alert);
            if (instance) instance.close();
        }, 5000);
    });

})();