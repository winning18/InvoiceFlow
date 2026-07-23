<?php
/**
 * InvoiceFlow - Master Header
 * File: InvoiceFlow/includes/header.php
 */
if (!isset($pageTitle)) $pageTitle = APP_NAME;
$subscriptionExpired  = !empty($_SESSION['account_id']) && isSubscriptionExpired((int) $_SESSION['account_id']);
$invoiceLimitReached  = !empty($_SESSION['account_id']) && !$subscriptionExpired && isInvoiceLimitReached((int) $_SESSION['account_id']);
$isSinglePlanAccount  = !empty($_SESSION['account_id']) && isSinglePlanAccount((int) $_SESSION['account_id']);

// Theme: resolved server-side from the if_theme cookie (see
// includes/functions.php). 'dark' renders class="dark" immediately —
// no flash. 'system' can't be resolved server-side (PHP has no reliable
// signal for the OS preference), so it renders with no class and the
// inline script below — which runs synchronously before any CSS loads —
// settles it before first paint instead.
$themeClass = resolveThemeClass();
$themePref  = currentThemePreference();
$bsTheme    = $themeClass === 'dark' ? 'dark' : ($themePref === 'light' ? 'light' : null);
?>
<!DOCTYPE html>
<html lang="en" class="<?= e($themeClass) ?>" data-theme-pref="<?= e($themePref) ?>"<?= $bsTheme ? ' data-bs-theme="' . $bsTheme . '"' : '' ?>>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= csrfToken() ?>">
    <meta name="app-url" content="<?= e(APP_URL) ?>">
    <title><?= e($pageTitle) ?> · <?= APP_NAME ?></title>

<!-- Theme: only reachable when the server couldn't decide (system
     preference). Must run before any stylesheet so there is no flash. -->
<?php if ($themePref === 'system'): ?>
<script>
(function () {
    var root = document.documentElement;
    var dark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
    root.classList.toggle('dark', dark);
    root.setAttribute('data-bs-theme', dark ? 'dark' : 'light');
})();
</script>
<?php endif; ?>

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
    <link href="<?= rtrim(APP_URL, '/') ?>/assets/css/style.css?v=<?= @filemtime(__DIR__ . '/../assets/css/style.css') ?: 1 ?>" rel="stylesheet">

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
