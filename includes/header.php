<?php
/**
 * InvoiceFlow - Master Header
 * File: InvoiceFlow/includes/header.php
 */
if (!isset($pageTitle)) $pageTitle = APP_NAME;
$subscriptionExpired = !empty($_SESSION['account_id']) && isSubscriptionExpired((int) $_SESSION['account_id']);
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> · <?= APP_NAME ?></title>

<!-- Dark mode: must run before CSS loads -->
<script>
(function() {
    // Read stored theme or default to light
    var stored = localStorage.getItem('theme');
    var theme  = (stored === 'dark' || stored === 'light') ? stored : 'light';
    document.documentElement.setAttribute('data-bs-theme', theme);
})();
</script>


    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <!-- Font Awesome 6 -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <!-- InvoiceFlow CSS -->
    <link href="<?= APP_URL ?>/assets/css/style.css" rel="stylesheet">

    <!-- SweetAlert2 -->
    <link href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.all.min.js"></script>

</head>

<body>

<div class="d-flex" id="appWrapper">

    <!-- Sidebar -->
    <?php require_once __DIR__ . '/sidebar.php'; ?>

    <!-- Main Content Wrapper -->
    <div class="main-wrapper flex-grow-1 d-flex flex-column">

        <!-- Navbar -->
        <?php require_once __DIR__ . '/navbar.php'; ?>

        <!-- Flash Message -->
        <?php
        $flash = getFlash();
        if ($flash):
            $alertType = in_array($flash['type'], ['success','danger','warning','info'])
                         ? $flash['type'] : 'info';
            $iconMap = [
                'success' => 'check-circle-fill',
                'danger'  => 'x-circle-fill',
                'warning' => 'exclamation-triangle-fill',
                'info'    => 'info-circle-fill',
            ];
        ?>
        <div class="px-3 px-lg-4 pt-3">
            <div class="alert alert-<?= $alertType ?> alert-dismissible fade show
                        rounded-3 shadow-sm border-0 d-flex align-items-center gap-2"
                 role="alert">
                <i class="bi bi-<?= $iconMap[$alertType] ?> flex-shrink-0"></i>
                <span><?= e($flash['message']) ?></span>
                <button type="button" class="btn-close ms-auto"
                        data-bs-dismiss="alert"></button>
            </div>
        </div>
        <?php endif; ?>

        <!-- Page Content -->
        <main class="content-area px-3 px-lg-4 py-4 flex-grow-1">

        <script>
  (function () {
    var storageKey = 'invoiceflow-theme';
    var root = document.documentElement; // <html>

    function applyTheme(theme) {
      if (!theme) {
        theme = 'light';
      }
      root.setAttribute('data-bs-theme', theme);
      try {
        localStorage.setItem(storageKey, theme);
      } catch (e) {}
    }

    // On load: read saved theme, fallback to light
    var savedTheme = null;
    try {
      savedTheme = localStorage.getItem(storageKey);
    } catch (e) {}

    if (!savedTheme) {
      // No saved preference -> default to light
      applyTheme('light');
    } else {
      applyTheme(savedTheme);
    }

    // Wire up toggle if present
    document.addEventListener('DOMContentLoaded', function () {
      var toggle = document.querySelector('[data-theme-toggle]');
      if (!toggle) return;

      // Optional: set initial icon/state on the toggle
      function syncToggle(theme) {
        // Example: add/remove classes, change icon, etc.
        // Adjust this part to match your navbar markup.
        toggle.dataset.currentTheme = theme;
      }

      syncToggle(root.getAttribute('data-bs-theme') || 'light');

      toggle.addEventListener('click', function () {
        var current = root.getAttribute('data-bs-theme') || 'light';
        var next = current === 'dark' ? 'light' : 'dark';
        applyTheme(next);
        syncToggle(next);
      });
    });
  })();
</script>

        </body>          