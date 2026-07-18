<?php
/**
 * InvoiceFlow - Public Site Navbar
 * File: InvoiceFlow/includes/public_nav.php
 * Shared by index.php, about.php, contact.php, faq.php, pricing/, guides/.
 */
$ifCurrentPath = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
?>
<nav class="if-navbar navbar navbar-expand-lg py-2">
  <div class="container">
    <a class="navbar-brand d-flex align-items-center" href="<?= APP_URL ?>/index.php">
      <img src="<?= APP_URL ?>/assets/img/logo.svg" alt="<?= e(APP_NAME) ?>" height="34">
    </a>
    <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#ifNav">
      <i class="bi bi-list fs-2"></i>
    </button>
    <div class="collapse navbar-collapse" id="ifNav">
      <ul class="navbar-nav mx-lg-auto gap-lg-1 mt-3 mt-lg-0">
        <li class="nav-item"><a class="nav-link" href="<?= APP_URL ?>/guest/create.php">Create New Invoice</a></li>
        <li class="nav-item"><a class="nav-link" href="<?= APP_URL ?>/index.php#recent-invoices">Recent Invoices</a></li>
        <li class="nav-item"><a class="nav-link <?= str_contains($ifCurrentPath, '/guides/') ? 'active' : '' ?>" href="<?= APP_URL ?>/guides/index.php">How-To Guides</a></li>
        <li class="nav-item"><a class="nav-link <?= str_contains($ifCurrentPath, '/about.php') ? 'active' : '' ?>" href="<?= APP_URL ?>/about.php">About Us</a></li>
        <li class="nav-item"><a class="nav-link <?= str_contains($ifCurrentPath, '/contact.php') ? 'active' : '' ?>" href="<?= APP_URL ?>/contact.php">Contact Us</a></li>
        <li class="nav-item"><a class="nav-link <?= str_contains($ifCurrentPath, '/faq.php') ? 'active' : '' ?>" href="<?= APP_URL ?>/faq.php">FAQ</a></li>
      </ul>
      <div class="d-flex align-items-center gap-3 mt-3 mt-lg-0">
        <a href="<?= APP_URL ?>/pricing/index.php" class="if-pricing-link">Pricing</a>
        <button type="button" class="btn if-btn-outline btn-sm px-3" data-bs-toggle="modal" data-bs-target="#loginModal">Login</button>
        <a href="<?= APP_URL ?>/pricing/index.php" class="btn if-btn-gradient btn-sm px-3">Sign Up</a>
      </div>
    </div>
  </div>
</nav>
<?php
$ifFlash = getFlash();
if ($ifFlash):
    $ifAlertType = in_array($ifFlash['type'], ['success','danger','warning','info']) ? $ifFlash['type'] : 'info';
?>
<div class="container pt-3">
  <div class="alert alert-<?= $ifAlertType ?> alert-dismissible fade show rounded-3 shadow-sm border-0" role="alert">
    <?= e($ifFlash['message']) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
  </div>
</div>
<?php endif; ?>
