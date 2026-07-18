<?php
/**
 * InvoiceFlow - Public Site Footer + Login Overlay
 * File: InvoiceFlow/includes/public_footer.php
 * Shared by index.php, about.php, contact.php, faq.php, pricing/, guides/.
 * Requires csrfToken()/e()/APP_URL/APP_NAME to already be available.
 */
$rememberedEmail = '';
if (!empty($_COOKIE['remember_email'])) {
    $rememberedEmail = htmlspecialchars(strip_tags($_COOKIE['remember_email']), ENT_QUOTES, 'UTF-8');
}
?>
<footer class="if-footer">
  <div class="container">
    <div class="row g-4">
      <div class="col-md-4">
        <img src="<?= APP_URL ?>/assets/img/logo.svg" alt="<?= e(APP_NAME) ?>" height="28" style="filter:brightness(0) invert(1);">
        <p class="mt-3" style="opacity:.6;">Fast, easy and reliable invoicing for freelancers and growing businesses.</p>
      </div>
      <div class="col-6 col-md-2">
        <div class="fw-semibold text-white mb-2">Product</div>
        <div class="d-flex flex-column gap-2">
          <a href="<?= APP_URL ?>/guest/create.php">Create Invoice</a>
          <a href="<?= APP_URL ?>/pricing/index.php">Pricing</a>
          <a href="<?= APP_URL ?>/guides/index.php">How-To Guides</a>
        </div>
      </div>
      <div class="col-6 col-md-2">
        <div class="fw-semibold text-white mb-2">Company</div>
        <div class="d-flex flex-column gap-2">
          <a href="<?= APP_URL ?>/about.php">About Us</a>
          <a href="<?= APP_URL ?>/contact.php">Contact Us</a>
          <a href="<?= APP_URL ?>/faq.php">FAQ</a>
        </div>
      </div>
      <div class="col-md-4">
        <div class="fw-semibold text-white mb-2">Get in Touch</div>
        <div class="d-flex flex-column gap-2">
          <a href="mailto:<?= e(COMPANY_EMAIL) ?>"><i class="bi bi-envelope me-1"></i> <?= e(COMPANY_EMAIL) ?></a>
          <a href="tel:<?= e(preg_replace('/[^0-9+]/', '', COMPANY_PHONE)) ?>"><i class="bi bi-telephone me-1"></i> <?= e(COMPANY_PHONE) ?></a>
        </div>
        <div class="d-flex gap-3 fs-5 mt-3">
          <a href="<?= e(COMPANY_INSTAGRAM) ?>" target="_blank" rel="noopener" title="Instagram"><i class="bi bi-instagram"></i></a>
          <a href="<?= e(COMPANY_FACEBOOK) ?>" target="_blank" rel="noopener" title="Facebook"><i class="bi bi-facebook"></i></a>
          <a href="<?= e(COMPANY_LINKEDIN) ?>" target="_blank" rel="noopener" title="LinkedIn"><i class="bi bi-linkedin"></i></a>
          <a href="<?= e(COMPANY_TWITTER) ?>" target="_blank" rel="noopener" title="Twitter / X"><i class="bi bi-twitter-x"></i></a>
        </div>
      </div>
    </div>
    <hr class="my-4" style="border-color:rgba(255,255,255,0.1);">
    <div class="text-center" style="opacity:.5;">&copy; <?= date('Y') ?> <?= e(APP_NAME) ?>. All rights reserved.</div>
  </div>
</footer>

<!-- ═══════════════════════ LOGIN OVERLAY MODAL ═══════════════════════ -->
<div class="modal fade if-login-modal" id="loginModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered" style="max-width:400px;">
    <div class="modal-content">
      <div class="if-login-banner">
        <i class="bi bi-receipt-cutoff fs-3 mb-2 d-block"></i>
        <div class="fw-bold fs-5">Welcome back</div>
        <div style="font-size:0.8rem;opacity:.75;">Sign in to your <?= e(APP_NAME) ?> account</div>
      </div>
      <div class="modal-body">
        <form method="POST" action="<?= APP_URL ?>/auth/login_process.php">
          <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
          <div class="mb-3">
            <label class="form-label small fw-semibold">Email address</label>
            <input type="email" name="email" class="form-control" placeholder="you@company.com" value="<?= $rememberedEmail ?>" required>
          </div>
          <div class="mb-3">
            <label class="form-label small fw-semibold">Password</label>
            <div class="input-group">
              <input type="password" name="password" id="loginPassword" class="form-control" placeholder="••••••••" required>
              <button type="button" class="btn btn-outline-secondary" onclick="togglePwd('loginPassword')" tabindex="-1">
                <i class="bi bi-eye" id="loginPasswordIcon"></i>
              </button>
            </div>
          </div>
          <div class="d-flex justify-content-between align-items-center mb-3">
            <div class="form-check mb-0">
              <input class="form-check-input" type="checkbox" name="remember_me" id="rememberMeCheck" <?= $rememberedEmail !== '' ? 'checked' : '' ?>>
              <label class="form-check-label small" for="rememberMeCheck">Remember me for 30 days</label>
            </div>
            <a href="<?= APP_URL ?>/auth/forgot_password.php" class="small">Forgot password?</a>
          </div>
          <button type="submit" class="btn if-btn-gradient w-100 py-2 mb-3">Sign In</button>
        </form>
        <div class="d-flex align-items-center gap-2 my-3">
          <hr class="flex-grow-1"><span class="text-muted small">or continue with</span><hr class="flex-grow-1">
        </div>
        <div class="d-flex flex-column gap-2">
          <button type="button" class="if-oauth-btn" disabled title="Google sign-in coming soon">
            <i class="bi bi-google"></i> Continue with Google
          </button>
          <button type="button" class="if-oauth-btn" disabled title="Microsoft sign-in coming soon">
            <i class="bi bi-microsoft"></i> Continue with Microsoft
          </button>
        </div>
        <p class="text-center text-muted small mt-3 mb-0">
          Don't have an account? <a href="<?= APP_URL ?>/pricing/index.php">Sign up</a>
        </p>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.all.min.js"></script>
<script src="<?= APP_URL ?>/assets/js/password-strength.js"></script>
