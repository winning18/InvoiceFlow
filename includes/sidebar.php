<?php
/**
 * InvoiceFlow - Sidebar
 * File: InvoiceFlow/includes/sidebar.php
 */
$currentPage = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
?>
<!-- ===================== SIDEBAR ===================== -->
<nav id="sidebar" class="sidebar d-flex flex-column flex-shrink-0">

    <!-- Brand -->
    <div class="sidebar-brand d-flex align-items-center px-3 py-4 gap-2">
        <div class="d-flex align-items-center justify-content-center rounded-3 flex-shrink-0"
             style="width:38px;height:38px;background:rgba(255,255,255,0.2);">
            <i class="bi bi-receipt-cutoff text-white fs-5"></i>
        </div>
        <span class="fw-bold fs-5 text-white"><?= APP_NAME ?></span>
        <button class="btn btn-link ms-auto text-white p-0 d-lg-none"
                id="sidebarClose" aria-label="Close sidebar">
            <i class="bi bi-x-lg"></i>
        </button>
    </div>

    <hr class="sidebar-divider mx-3 my-0">

    <!-- Navigation -->
    <ul class="nav flex-column px-2 py-3 flex-grow-1 gap-1">

        <li class="sidebar-section-label px-2 mb-1">
            <span>Main</span>
        </li>

        <li class="nav-item">
            <a href="<?= APP_URL ?>/dashboard/index.php"
               class="nav-link <?= str_contains($currentPage, '/dashboard/') ? 'active' : '' ?>">
                <span class="nav-icon"><i class="bi bi-grid-1x2-fill"></i></span>
                <span class="nav-text">Dashboard</span>
            </a>
        </li>

        <li class="nav-item">
            <a href="<?= APP_URL ?>/invoices/index.php"
               class="nav-link <?= str_contains($currentPage, '/invoices/') ? 'active' : '' ?>">
                <span class="nav-icon"><i class="bi bi-file-earmark-text-fill"></i></span>
                <span class="nav-text">Invoices</span>
                <?php
                // Show overdue count badge
                $overdueStmt = Database::getInstance()->prepare(
                    "SELECT COUNT(*) FROM invoices WHERE account_id = :aid AND status = 'overdue'"
                );
                $overdueStmt->execute([':aid' => (int) $_SESSION['account_id']]);
                $overdueCount = (int) $overdueStmt->fetchColumn();
                if ($overdueCount > 0):
                ?>
                <span class="badge bg-danger ms-auto rounded-pill"><?= $overdueCount ?></span>
                <?php endif; ?>
            </a>
        </li>

        <li class="nav-item">
            <a href="<?= APP_URL ?>/customers/index.php"
               class="nav-link <?= str_contains($currentPage, '/customers/') ? 'active' : '' ?>">
                <span class="nav-icon"><i class="bi bi-people-fill"></i></span>
                <span class="nav-text">Customers</span>
            </a>
        </li>

        <li class="nav-item">
            <a href="<?= APP_URL ?>/products/index.php"
               class="nav-link <?= str_contains($currentPage, '/products/') ? 'active' : '' ?>">
                <span class="nav-icon"><i class="bi bi-box-seam-fill"></i></span>
                <span class="nav-text">Products</span>
            </a>
        </li>

        <?php if (empty($isSinglePlanAccount)): ?>
        <li class="sidebar-section-label px-2 mt-2 mb-1">
            <span>Analytics</span>
        </li>

        <li class="nav-item">
            <a href="<?= APP_URL ?>/reports/index.php"
               class="nav-link <?= str_contains($currentPage, '/reports/') ? 'active' : '' ?>">
                <span class="nav-icon"><i class="bi bi-bar-chart-fill"></i></span>
                <span class="nav-text">Reports</span>
            </a>
        </li>

        <li class="nav-item">
    <a href="<?= APP_URL ?>/payments/index.php"
       class="nav-link <?= str_contains($currentPage, '/payments/') ? 'active' : '' ?>">
        <span class="nav-icon"><i class="bi bi-cash-stack"></i></span>
        <span class="nav-text">Payments</span>
    </a>
</li>
        <?php endif; ?>


<li class="sidebar-section-label px-2 mt-2 mb-1">
    <span>System</span>
</li>
<li class="nav-item">
    <a href="<?= APP_URL ?>/settings/index.php"
       class="nav-link <?= str_contains($currentPage, '/settings/') ? 'active' : '' ?>">
        <span class="nav-icon"><i class="bi bi-gear-fill"></i></span>
        <span class="nav-text">Settings</span>
    </a>
</li>


<li class="nav-item">
    <a href="<?= APP_URL ?>/users/index.php"
       class="nav-link <?= str_contains($currentPage, '/users/') ? 'active' : '' ?>">
        <span class="nav-icon"><i class="bi bi-people-fill"></i></span>
        <span class="nav-text">Users</span>
    </a>
</li>


    </ul>

    <!-- Sidebar Footer -->
    <div class="sidebar-footer px-3 pb-3">
        <hr class="sidebar-divider mx-0 mb-3">
        <div class="d-flex align-items-center gap-2">
            <div class="rounded-circle bg-white d-flex align-items-center
                        justify-content-center fw-bold text-primary flex-shrink-0"
                 style="width:34px;height:34px;font-size:0.85rem;">
                <?= strtoupper(substr((string)($_SESSION['user_name'] ?? 'U'), 0, 1)) ?>
            </div>
            <div class="overflow-hidden flex-grow-1">
                <div class="text-white fw-semibold small text-truncate lh-sm">
                    <?= e((string)($_SESSION['user_name'] ?? 'User')) ?>
                </div>
                <div class="text-white-50 x-small text-truncate">
                    <?= ucfirst((string)($_SESSION['user_role'] ?? '')) ?>
                </div>
            </div>
            <a href="<?= APP_URL ?>/auth/logout.php"
               class="btn btn-sm btn-link text-white-50 p-0 flex-shrink-0"
               title="Sign Out">
                <i class="bi bi-box-arrow-right fs-6"></i>
            </a>
        </div>
    </div>

</nav>