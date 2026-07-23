<?php
/**
 * InvoiceFlow - Top Navbar
 * File: InvoiceFlow/includes/navbar.php
 */
if (!isset($pageTitle)) $pageTitle = APP_NAME;
?>
<nav class="topbar d-flex align-items-center px-3 px-lg-4 gap-3">

    <!-- Mobile sidebar toggle -->
    <button class="btn btn-link text-muted p-0 d-lg-none me-1"
            id="sidebarToggle" aria-label="Toggle sidebar">
        <i class="bi bi-list fs-3"></i>
    </button>

    <!-- Page title -->
    <div class="me-auto">
        <h6 class="fw-semibold mb-0 text-dark"><?= e($pageTitle) ?></h6>
        <p class="text-muted mb-0 x-small"><?= date('l, F j Y') ?></p>
    </div>

    <!-- Quick Actions -->
    <?php if (!empty($subscriptionExpired)): ?>
    <a href="<?= APP_URL ?>/settings/index.php"
       class="btn btn-sm btn-outline-danger rounded-3 d-none d-md-inline-flex align-items-center gap-1"
       title="Your subscription has expired — renew to create new invoices">
        <i class="bi bi-exclamation-triangle"></i>
        <span>Renew to Create</span>
    </a>
    <?php elseif (!empty($invoiceLimitReached)): ?>
    <a href="<?= APP_URL ?>/settings/index.php#tabSubscription"
       class="btn btn-sm btn-outline-warning rounded-3 d-none d-md-inline-flex align-items-center gap-1"
       title="You've reached your plan's invoice limit — upgrade to create more">
        <i class="bi bi-arrow-up-circle"></i>
        <span>Upgrade to Create</span>
    </a>
    <?php else: ?>
    <a href="<?= APP_URL ?>/invoices/create.php"
       class="btn btn-sm btn-primary rounded-3 d-none d-md-inline-flex align-items-center gap-1">
        <i class="bi bi-plus-lg"></i>
        <span>New Invoice</span>
    </a>
    <?php endif; ?>

    <!-- Notifications -->
    <div class="dropdown">
        <button class="btn btn-sm btn-light rounded-3 border position-relative"
                data-bs-toggle="dropdown" aria-expanded="false">
            <i class="bi bi-bell-fill"></i>
            <?php
            $overdueStmt = Database::getInstance()->prepare(
                "SELECT COUNT(*) FROM invoices WHERE account_id = :aid AND status = 'overdue'"
            );
            $overdueStmt->execute([':aid' => (int) $_SESSION['account_id']]);
            $overdueCount = (int) $overdueStmt->fetchColumn();
            if ($overdueCount > 0):
            ?>
            <span class="position-absolute top-0 start-100 translate-middle
                         badge rounded-pill bg-danger" style="font-size:0.6rem;">
                <?= $overdueCount ?>
            </span>
            <?php endif; ?>
        </button>
        <ul class="dropdown-menu dropdown-menu-end shadow border-0 rounded-3 mt-1"
            style="min-width:280px;">
            <li>
                <h6 class="dropdown-header fw-semibold text-muted small">Notifications</h6>
            </li>
            <?php if ($overdueCount > 0): ?>
            <li>
                <a href="<?= APP_URL ?>/invoices/index.php?status=overdue"
                   class="dropdown-item py-2 d-flex align-items-center gap-2">
                    <span class="rounded-circle bg-danger-subtle p-2 flex-shrink-0">
                        <i class="bi bi-exclamation-triangle-fill text-danger small"></i>
                    </span>
                    <div>
                        <div class="small fw-semibold">
                            <?= $overdueCount ?> overdue invoice<?= $overdueCount > 1 ? 's' : '' ?>
                        </div>
                        <div class="x-small text-muted">Require immediate attention</div>
                    </div>
                </a>
            </li>
            <?php else: ?>
            <li>
                <span class="dropdown-item text-muted small py-3 text-center">
                    <i class="bi bi-check-circle text-success me-1"></i>
                    All caught up!
                </span>
            </li>
            <?php endif; ?>
            <li><hr class="dropdown-divider my-1"></li>
            <li>
                <a href="<?= APP_URL ?>/invoices/index.php"
                   class="dropdown-item small text-center text-primary py-2">
                    View all invoices
                </a>
            </li>
        </ul>
    </div>

    <!-- User Menu -->
    <div class="dropdown">
        <button class="btn btn-sm btn-light rounded-3 border d-flex align-items-center gap-2"
                data-bs-toggle="dropdown" aria-expanded="false">
            <div class="rounded-circle bg-primary d-flex align-items-center
                        justify-content-center text-white fw-bold flex-shrink-0"
                 style="width:26px;height:26px;font-size:0.75rem;">
                <?= strtoupper(substr((string)($_SESSION['user_name'] ?? 'U'), 0, 1)) ?>
            </div>
            <span class="d-none d-md-inline small fw-medium">
                <?= e(explode(' ', (string)($_SESSION['user_name'] ?? 'User'))[0]) ?>
            </span>
            <i class="bi bi-chevron-down x-small text-muted"></i>
        </button>
        <ul class="dropdown-menu dropdown-menu-end shadow border-0 rounded-3 mt-1">
            <li>
                <div class="px-3 py-2 border-bottom">
                    <div class="small fw-semibold">
                        <?= e((string)($_SESSION['user_name'] ?? '')) ?>
                    </div>
                    <div class="x-small text-muted">
                        <?= e((string)($_SESSION['user_email'] ?? '')) ?>
                    </div>
                </div>
            </li>
            <li>
                <a class="dropdown-item small py-2" href="<?= APP_URL ?>/users/profile.php">
                    <i class="bi bi-person-circle me-2"></i> My Profile
                </a>
            </li>
            <li><hr class="dropdown-divider my-1"></li>
            <li>
                <div class="px-3 py-2">
                    <div class="x-small text-muted fw-semibold mb-2">Theme</div>
                    <div class="btn-group btn-group-sm w-100" role="group" aria-label="Theme" id="themeSwitcher">
                        <button type="button" class="btn btn-outline-secondary" data-theme-value="light" title="Light">
                            <i class="bi bi-sun-fill"></i>
                        </button>
                        <button type="button" class="btn btn-outline-secondary" data-theme-value="dark" title="Dark">
                            <i class="bi bi-moon-stars-fill"></i>
                        </button>
                        <button type="button" class="btn btn-outline-secondary" data-theme-value="system" title="Follow system">
                            <i class="bi bi-circle-half"></i>
                        </button>
                    </div>
                </div>
            </li>
            <li><hr class="dropdown-divider my-1"></li>
            <li>
                <a href="<?= APP_URL ?>/auth/logout.php"
                   class="dropdown-item small text-danger py-2">
                    <i class="bi bi-box-arrow-right me-2"></i> Sign Out
                </a>
            </li>
        </ul>
    </div>

</nav>

<script>
document.addEventListener('DOMContentLoaded', function () {

    // Sidebar
    const sidebar   = document.getElementById('sidebar');
    const toggleBtn = document.getElementById('sidebarToggle');
    const closeBtn  = document.getElementById('sidebarClose');

    let backdrop = document.getElementById('sidebarBackdrop');
    if (!backdrop) {
        backdrop = document.createElement('div');
        backdrop.id = 'sidebarBackdrop';
        backdrop.style.cssText =
            'display:none;position:fixed;inset:0;background:rgba(0,0,0,0.45);z-index:1039;';
        document.body.appendChild(backdrop);
    }

    function openSidebar() {
        if (!sidebar) return;
        sidebar.classList.add('sidebar-open');
        backdrop.style.display = 'block';
        document.body.style.overflow = 'hidden';
    }

    function closeSidebar() {
        if (!sidebar) return;
        sidebar.classList.remove('sidebar-open');
        backdrop.style.display = 'none';
        document.body.style.overflow = '';
    }

    if (toggleBtn) toggleBtn.addEventListener('click', openSidebar);
    if (closeBtn)  closeBtn.addEventListener('click', closeSidebar);
    backdrop.addEventListener('click', closeSidebar);

    sidebar?.querySelectorAll('.nav-link').forEach(function (link) {
        link.addEventListener('click', function () {
            if (window.innerWidth < 992) closeSidebar();
        });
    });

    // Theme switcher: click handling + persistence is generic and shared
    // with users/profile.php's copy of this control — see
    // window.IF_applyTheme in assets/js/app.js.

});
</script>