<?php
/**
 * InvoiceFlow - My Profile (any logged-in user)
 * File: InvoiceFlow/users/profile.php
 */

require_once __DIR__ . '/../config/app.php';
requireLogin();

$db     = Database::getInstance();
$userId = (int)$_SESSION['user_id'];

// Load user
$user = $db->prepare("SELECT * FROM users WHERE id=:id");
$user->execute([':id'=>$userId]);
$me = $user->fetch();
if (!$me) {
    setFlash('danger','User not found.');
    redirect('/dashboard/index.php');
}

// Are we in forced first-login password change mode?
$forcePasswordChange = !empty($_SESSION['force_password_change']);

// Handle POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        setFlash('danger','Security token invalid.');
        redirect('/users/profile.php');
    }

    $action = $_POST['action'] ?? 'profile';

    // ── Avatar upload ─────────────────────────────────────
    if ($action === 'avatar') {
        if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
            $file    = $_FILES['avatar'];
            $allowed = ['image/png','image/jpeg','image/gif','image/webp'];
            $maxSize = 1 * 1024 * 1024; // 1MB

            if (!in_array($file['type'], $allowed, true)) {
                setFlash('danger','Invalid file type. Use PNG, JPG, GIF, or WebP.');
            } elseif ($file['size'] > $maxSize) {
                setFlash('danger','Avatar must be under 1MB.');
            } else {
                $ext      = pathinfo($file['name'], PATHINFO_EXTENSION);
                $filename = 'avatar_' . $userId . '_' . time() . '.' . $ext;
                $dir      = __DIR__ . '/../assets/uploads/avatars/';
                if (!is_dir($dir)) {
                    mkdir($dir, 0755, true);
                }

                if (move_uploaded_file($file['tmp_name'], $dir.$filename)) {
                    if (!empty($me['avatar']) && file_exists(__DIR__.'/../'.$me['avatar'])) {
                        @unlink(__DIR__.'/../'.$me['avatar']);
                    }
                    $avatarPath = 'assets/uploads/avatars/'.$filename;
                    $db->prepare("UPDATE users SET avatar=:a, updated_at=NOW() WHERE id=:id")
                       ->execute([':a'=>$avatarPath,':id'=>$userId]);
                    $_SESSION['user_avatar'] = $avatarPath;
                    setFlash('success','Avatar updated.');
                } else {
                    setFlash('danger','Upload failed. Check folder permissions.');
                }
            }
        }
        redirect('/users/profile.php');
    }

    // ── Change password ───────────────────────────────────
    if ($action === 'password') {
        $current = $_POST['current_password'] ?? '';
        $new     = $_POST['new_password']     ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        // Reload latest password hash
        $user = $db->prepare("SELECT password FROM users WHERE id=:id");
        $user->execute([':id'=>$userId]);
        $mePwd = $user->fetch();

        if (!$mePwd) {
            setFlash('danger','User not found.');
            redirect('/index.php');
        }

        // If NOT in forced-first-login mode, require current password check
        if (!$forcePasswordChange) {
            if (!password_verify($current, $mePwd['password'])) {
                setFlash('danger','Current password is incorrect.');
                redirect('/users/profile.php?change_password=1');
            }
        }

        if (strlen($new) < 8) {
            setFlash('danger','New password must be at least 8 characters.');
            redirect('/users/profile.php?change_password=1');
        }
        if ($new !== $confirm) {
            setFlash('danger','Passwords do not match.');
            redirect('/users/profile.php?change_password=1');
        }

        // Update password and clear must_change_password flag
        $db->prepare("
            UPDATE users
            SET password = :p,
                must_change_password = 0,
                updated_at = NOW()
            WHERE id = :id
        ")->execute([
            ':p'=>password_hash($new, PASSWORD_DEFAULT),
            ':id'=>$userId,
        ]);

        // Clear session enforcement flag so requireLogin() stops redirecting
        $_SESSION['force_password_change'] = false;

        setFlash('success','Password changed successfully.');
        redirect('/dashboard/index.php');
    }

    // ── Update profile ────────────────────────────────────
    $name  = trim($_POST['name']  ?? '');
    $email = trim($_POST['email'] ?? '');

    if (!$name || !$email) {
        setFlash('danger','Name and email are required.');
        redirect('/users/profile.php');
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        setFlash('danger','Invalid email.');
        redirect('/users/profile.php');
    }

    $exists = $db->prepare("SELECT id FROM users WHERE email=:e AND id!=:id AND account_id=:aid");
    $exists->execute([':e'=>$email,':id'=>$userId,':aid'=>(int)$_SESSION['account_id']]);
    if ($exists->fetch()) {
        setFlash('danger','That email is already in use.');
        redirect('/users/profile.php');
    }

    $db->prepare("UPDATE users SET name=:n, email=:e, updated_at=NOW() WHERE id=:id")
       ->execute([':n'=>$name,':e'=>$email,':id'=>$userId]);
    $_SESSION['user_name']  = $name;
    $_SESSION['user_email'] = $email;
    setFlash('success','Profile updated.');
    redirect('/users/profile.php');
}

// ── Stats ─────────────────────────────────────────────
$stmtInv = $db->prepare("SELECT COUNT(*) FROM invoices WHERE user_id = ?");
$stmtInv->execute([$userId]);
$myInvoices = (int) $stmtInv->fetchColumn();

$stmtPay = $db->prepare("SELECT COUNT(*) FROM payments WHERE recorded_by = ?");
$stmtPay->execute([$userId]);
$myPayments = (int) $stmtPay->fetchColumn();

$pageTitle = 'My Profile';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
  <div>
    <h4 class="mb-0 fw-bold">My Profile</h4>
    <p class="text-muted small mb-0">
      Manage your account details and password
      <?php if ($forcePasswordChange): ?>
        <span class="text-danger fw-semibold ms-2">(Password change required)</span>
      <?php endif; ?>
    </p>
  </div>
</div>

<div class="row g-4">

  <!-- Left: Avatar + stats -->
  <div class="col-lg-3">
    <div class="card border-0 shadow-sm text-center p-4">

      <!-- Avatar -->
      <div class="position-relative d-inline-block mx-auto mb-3">
        <?php if (!empty($me['avatar']) && file_exists(__DIR__.'/../'.$me['avatar'])): ?>
        <img src="<?= APP_URL.'/'.$me['avatar'] ?>" alt="Avatar"
             class="rounded-circle" width="90" height="90"
             style="object-fit:cover;border:3px solid #e2e8f0;">
        <?php else: ?>
        <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center
                    justify-content-center fw-bold text-primary mx-auto"
             style="width:90px;height:90px;font-size:32px;border:3px solid #e2e8f0;">
          <?= strtoupper(substr($me['name'],0,1)) ?>
        </div>
        <?php endif; ?>
        <button class="btn btn-sm btn-white border shadow-sm position-absolute bottom-0 end-0
                        rounded-circle p-1" style="width:28px;height:28px;line-height:1;"
                data-bs-toggle="modal" data-bs-target="#avatarModal" title="Change avatar">
          <i class="bi bi-camera-fill" style="font-size:11px;"></i>
        </button>
      </div>

      <h6 class="fw-bold mb-0"><?= e($me['name']) ?></h6>
      <p class="text-muted small mb-2"><?= e($me['email']) ?></p>
      <span class="badge rounded-pill <?= $me['role']==='admin'
        ? 'bg-purple bg-opacity-10 text-purple' : 'bg-info bg-opacity-10 text-info' ?>">
        <?= ucfirst($me['role']) ?>
      </span>

      <hr class="my-3">

      <!-- Stats grid: 3 items -->
      <div class="row g-2 text-center">
        <div class="col-4">
          <div class="fw-bold"><?= number_format($myInvoices) ?></div>
          <div class="text-muted" style="font-size:11px;">Invoices</div>
        </div>
        <div class="col-4">
          <div class="fw-bold"><?= number_format($myPayments) ?></div>
          <div class="text-muted" style="font-size:11px;">Payments</div>
        </div>
        <div class="col-4">
          <div class="fw-bold"><?= $me['last_login'] ? date('M d', strtotime($me['last_login'])) : '—' ?></div>
          <div class="text-muted" style="font-size:11px;">Last Login</div>
        </div>
      </div>

      <hr class="my-3">
      <p class="text-muted" style="font-size:11px;">
        Member since <?= date('M Y', strtotime($me['created_at'])) ?>
      </p>

    </div>
  </div>

  <!-- Right: Forms -->
  <div class="col-lg-9">

    <!-- Profile info -->
    <div class="card border-0 shadow-sm mb-4">
      <div class="card-header bg-white border-0 pt-3 pb-0">
        <h6 class="fw-bold mb-0"><i class="bi bi-person me-2 text-primary"></i>Personal Information</h6>
      </div>
      <div class="card-body">
        <form method="POST">
          <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
          <input type="hidden" name="action" value="profile">
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label fw-semibold small">Full Name</label>
              <input type="text" name="name" class="form-control"
                     value="<?= e($me['name']) ?>" required>
            </div>
            <div class="col-md-6">
              <label class="form-label fw-semibold small">Email Address</label>
              <input type="email" name="email" class="form-control"
                     value="<?= e($me['email']) ?>" required>
            </div>
            <div class="col-md-6">
              <label class="form-label fw-semibold small">Role</label>
              <input type="text" class="form-control" value="<?= ucfirst($me['role']) ?>" disabled>
            </div>
            <div class="col-md-6">
              <label class="form-label fw-semibold small">Account Status</label>
              <input type="text" class="form-control"
                     value="<?= $me['is_active'] ? 'Active' : 'Inactive' ?>" disabled>
            </div>
          </div>
          <div class="mt-3">
            <button type="submit" class="btn btn-primary">
              <i class="bi bi-check-lg me-1"></i> Update Profile
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- Change password -->
    <div class="card border-0 shadow-sm">
      <div class="card-header bg-white border-0 pt-3 pb-0">
        <h6 class="fw-bold mb-0">
          <i class="bi bi-lock me-2 text-primary"></i>
          Change Password
          <?php if ($forcePasswordChange): ?>
            <span class="text-danger small ms-2">(Required)</span>
          <?php endif; ?>
        </h6>
      </div>
      <div class="card-body">
        <form method="POST">
          <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
          <input type="hidden" name="action" value="password">
          <div class="row g-3">
            <div class="col-md-4">
              <label class="form-label fw-semibold small">Current Password</label>
              <input type="password"
                     name="current_password"
                     class="form-control"
                     <?= $forcePasswordChange ? '' : 'required' ?>>
            </div>
            <div class="col-md-4">
              <label class="form-label fw-semibold small">New Password</label>
              <input type="password" name="new_password" class="form-control"
                     required minlength="8">
            </div>
            <div class="col-md-4">
              <label class="form-label fw-semibold small">Confirm Password</label>
              <input type="password" name="confirm_password" class="form-control"
                     required minlength="8">
            </div>
          </div>
          <div class="mt-3">
            <button type="submit" class="btn btn-primary">
              <i class="bi bi-shield-lock me-1"></i>
              <?= $forcePasswordChange ? 'Set New Password' : 'Change Password' ?>
            </button>
          </div>
        </form>
      </div>
    </div>

  </div>
</div>

<!-- Avatar Upload Modal -->
<div class="modal fade" id="avatarModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered modal-sm">
    <div class="modal-content border-0 shadow">
      <div class="modal-header border-0 pb-0">
        <h6 class="modal-title fw-bold">Change Avatar</h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <form method="POST" enctype="multipart/form-data">
        <div class="modal-body">
          <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
          <input type="hidden" name="action" value="avatar">
          <input type="file" name="avatar" class="form-control" accept="image/*"
                 id="avatarInput" required>
          <div class="form-text">PNG, JPG, WebP. Max 1MB.</div>
          <div class="mt-2 d-none text-center" id="avatarPreviewWrap">
            <img id="avatarPreviewImg" src="" alt="Preview"
                 class="rounded-circle mt-2" width="70" height="70"
                 style="object-fit:cover;border:2px solid #e2e8f0;">
          </div>
        </div>
        <div class="modal-footer border-0 pt-0">
          <button type="button" class="btn btn-light border btn-sm" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary btn-sm">Upload</button>
        </div>
      </form>
    </div>
  </div>
</div>

<style>
.text-purple { color: #7c3aed !important; }
.bg-purple   { background-color: #7c3aed !important; }
</style>

<script>
document.getElementById('avatarInput')?.addEventListener('change', function(){
  const file = this.files[0];
  if (!file) return;
  const wrap = document.getElementById('avatarPreviewWrap');
  const img  = document.getElementById('avatarPreviewImg');
  const reader = new FileReader();
  reader.onload = e => { img.src = e.target.result; wrap.classList.remove('d-none'); };
  reader.readAsDataURL(file);
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>