<?php
/**
 * InvoiceFlow - User Management Index
 * File: InvoiceFlow/users/index.php
 */
require_once __DIR__ . '/../config/app.php';
requireLogin();
requireAdmin(); // Only admins can manage users

$db        = Database::getInstance();
$accountId = (int) $_SESSION['account_id'];

// Search / filter
$search = trim($_GET['search'] ?? '');
$role   = $_GET['role']   ?? '';
$status = $_GET['status'] ?? '';

$where  = ['u.account_id = :account_id'];
$params = [':account_id' => $accountId];

if ($search) {
    $where[]          = '(u.name LIKE :s OR u.email LIKE :s2)';
    $params[':s']     = "%$search%";
    $params[':s2']    = "%$search%";
}
if (in_array($role, ['admin','staff'])) {
    $where[]          = 'u.role = :role';
    $params[':role']  = $role;
}
if ($status === 'active')   { $where[] = 'u.is_active = 1'; }
if ($status === 'inactive') { $where[] = 'u.is_active = 0'; }

$whereStr = implode(' AND ', $where);

// Counts
$countBase = $db->prepare("SELECT COUNT(*) FROM users WHERE account_id = :aid");
$countBase->execute([':aid' => $accountId]);
$total = $countBase->fetchColumn();

$admins = $db->prepare("SELECT COUNT(*) FROM users WHERE account_id = :aid AND role='admin'");
$admins->execute([':aid' => $accountId]);
$admins = $admins->fetchColumn();

$staff = $db->prepare("SELECT COUNT(*) FROM users WHERE account_id = :aid AND role='staff'");
$staff->execute([':aid' => $accountId]);
$staff = $staff->fetchColumn();

$inactive = $db->prepare("SELECT COUNT(*) FROM users WHERE account_id = :aid AND is_active=0");
$inactive->execute([':aid' => $accountId]);
$inactive = $inactive->fetchColumn();

// Paginate
$perPage = 15;
$page    = max(1, (int)($_GET['page'] ?? 1));
$offset  = ($page - 1) * $perPage;

$stmt = $db->prepare("
    SELECT u.*,
           (SELECT COUNT(*) FROM invoices WHERE user_id = u.id) AS invoice_count
    FROM users u
    WHERE $whereStr
    ORDER BY u.created_at DESC
    LIMIT :limit OFFSET :offset
");
foreach ($params as $k => $v) $stmt->bindValue($k, $v);
$stmt->bindValue(':limit',  $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset,  PDO::PARAM_INT);
$stmt->execute();
$users = $stmt->fetchAll();

$countStmt = $db->prepare("SELECT COUNT(*) FROM users u WHERE $whereStr");
foreach ($params as $k => $v) $countStmt->bindValue($k, $v);
$countStmt->execute();
$totalFiltered = $countStmt->fetchColumn();
$totalPages    = max(1, ceil($totalFiltered / $perPage));

// Ensure CSRF token is generated once and stored in session
if (empty($_SESSION['csrf_token'])) {
    csrfToken();
}
$csrfToken = $_SESSION['csrf_token'];

$pageTitle = 'User Management';
require_once __DIR__ . '/../includes/header.php';

$seatLimitReached = !$isSinglePlanAccount && isStaffSeatLimitReached($accountId);
?>

<div class="d-flex justify-content-between align-items-center mb-4">
  <div>
    <h4 class="mb-0 fw-bold">User Management</h4>
    <p class="text-muted small mb-0">Manage team members and their access levels</p>
  </div>
  <?php if ($isSinglePlanAccount): ?>
  <a href="<?= APP_URL ?>/settings/index.php#tabSubscription" class="btn btn-outline-warning rounded-3"
     title="Your plan includes 1 user seat — upgrade to Business to add team members">
    <i class="bi bi-arrow-up-circle me-1"></i> Upgrade to Add Users
  </a>
  <?php elseif ($seatLimitReached): ?>
  <a href="<?= APP_URL ?>/settings/index.php#tabSubscription" class="btn btn-outline-warning rounded-3"
     title="You've reached your plan's staff seat limit — upgrade for more seats">
    <i class="bi bi-arrow-up-circle me-1"></i> Upgrade for More Seats
  </a>
  <?php else: ?>
  <button class="btn btn-primary rounded-3" data-bs-toggle="modal" data-bs-target="#addUserModal">
    <i class="bi bi-person-plus me-1"></i> Add User
  </button>
  <?php endif; ?>
</div>

<!-- Stats -->
<div class="row g-3 mb-4">
  <?php foreach ([
    ['label'=>'Total Users',    'value'=>$total,    'icon'=>'people-fill',      'color'=>'primary'],
    ['label'=>'Admins',         'value'=>$admins,   'icon'=>'shield-fill-check','color'=>'purple'],
    ['label'=>'Staff',          'value'=>$staff,    'icon'=>'person-fill',      'color'=>'info'],
    ['label'=>'Inactive',       'value'=>$inactive, 'icon'=>'person-fill-slash','color'=>'danger'],
  ] as $s): ?>
  <div class="col-6 col-md-3">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-body d-flex align-items-center gap-3">
        <div class="rounded-3 p-2 bg-<?= $s['color'] ?> bg-opacity-10">
          <i class="bi bi-<?= $s['icon'] ?> text-<?= $s['color'] ?> fs-5"></i>
        </div>
        <div>
          <div class="fw-bold fs-5 lh-1"><?= $s['value'] ?></div>
          <div class="text-muted small"><?= $s['label'] ?></div>
        </div>
      </div>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<!-- Filters -->
<div class="card border-0 shadow-sm mb-3">
  <div class="card-body py-2">
    <form method="GET" class="row g-2 align-items-center">
      <div class="col-12 col-md-5">
        <div class="input-group input-group-sm">
          <span class="input-group-text bg-white border-end-0">
            <i class="bi bi-search text-muted"></i>
          </span>
          <input type="text" name="search" class="form-control border-start-0"
                 placeholder="Search name or email…" value="<?= e($search) ?>">
        </div>
      </div>
      <div class="col-6 col-md-2">
        <select name="role" class="form-select form-select-sm">
          <option value="">All Roles</option>
          <option value="admin" <?= $role==='admin'  ?'selected':'' ?>>Admin</option>
          <option value="staff" <?= $role==='staff'  ?'selected':'' ?>>Staff</option>
        </select>
      </div>
      <div class="col-6 col-md-2">
        <select name="status" class="form-select form-select-sm">
          <option value="">All Status</option>
          <option value="active"   <?= $status==='active'  ?'selected':'' ?>>Active</option>
          <option value="inactive" <?= $status==='inactive'?'selected':'' ?>>Inactive</option>
        </select>
      </div>
      <div class="col-auto d-flex gap-2">
        <button class="btn btn-primary btn-sm rounded-3">Filter</button>
        <?php if ($search||$role||$status): ?>
        <a href="index.php" class="btn btn-light btn-sm rounded-3 border">Clear</a>
        <?php endif; ?>
      </div>
    </form>
  </div>
</div>

<!-- Table -->
<div class="card border-0 shadow-sm">
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th class="ps-3">User</th>
            <th>Role</th>
            <th>Status</th>
            <th>Invoices</th>
            <th>Last Login</th>
            <th>Joined</th>
            <th class="text-end pe-3">Actions</th>
          </tr>
        </thead>
        <tbody>
        <?php if (empty($users)): ?>
          <tr>
            <td colspan="7" class="text-center py-5 text-muted">
              <i class="bi bi-people fs-2 d-block mb-2 opacity-25"></i>
              No users found
            </td>
          </tr>
        <?php endif; ?>
        <?php foreach ($users as $u): ?>
        <?php $isSelf = ($u['id'] === (int)$_SESSION['user_id']); ?>
        <tr class="<?= !$u['is_active'] ? 'opacity-50' : '' ?>">
          <td class="ps-3">
            <div class="d-flex align-items-center gap-2">
              <?php if (!empty($u['avatar']) && file_exists(__DIR__.'/../'.$u['avatar'])): ?>
              <img src="<?= APP_URL.'/'.$u['avatar'] ?>" alt="Avatar"
                   class="rounded-circle" width="36" height="36"
                   style="object-fit:cover;">
              <?php else: ?>
              <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center
                          justify-content-center fw-bold text-primary"
                   style="width:36px;height:36px;font-size:14px;flex-shrink:0;">
                <?= strtoupper(substr($u['name'],0,1)) ?>
              </div>
              <?php endif; ?>
              <div>
                <div class="fw-semibold small">
                  <?= e($u['name']) ?>
                  <?php if ($isSelf): ?>
                  <span class="badge bg-secondary ms-1" style="font-size:9px;">You</span>
                  <?php endif; ?>
                </div>
                <div class="text-muted" style="font-size:12px;"><?= e($u['email']) ?></div>
              </div>
            </div>
          </td>
          <td>
            <span class="badge rounded-pill <?= $u['role']==='admin'
              ? 'bg-purple bg-opacity-10 text-purple border border-purple'
              : 'bg-info bg-opacity-10 text-info border border-info' ?>"
              style="font-size:11px;">
              <?= $u['role']==='admin'
                ? '<i class="bi bi-shield-fill-check me-1"></i>Admin'
                : '<i class="bi bi-person-fill me-1"></i>Staff' ?>
            </span>
          </td>
          <td>
            <span class="badge rounded-pill <?= $u['is_active']
              ? 'bg-success bg-opacity-10 text-success border border-success'
              : 'bg-danger bg-opacity-10 text-danger border border-danger' ?>"
              style="font-size:11px;">
              <?= $u['is_active'] ? '● Active' : '○ Inactive' ?>
            </span>
          </td>
          <td>
            <span class="fw-semibold"><?= number_format($u['invoice_count']) ?></span>
          </td>
          <td class="text-muted small">
            <?= $u['last_login'] ? date('M d, Y', strtotime($u['last_login'])) : '—' ?>
          </td>
          <td class="text-muted small">
            <?= date('M d, Y', strtotime($u['created_at'])) ?>
          </td>
          <td class="text-end pe-3">
            <div class="d-flex gap-1 justify-content-end">
              <button class="btn btn-sm btn-light border rounded-3"
                      onclick="editUser(<?= htmlspecialchars(json_encode($u), ENT_QUOTES) ?>)"
                      title="Edit">
                <i class="bi bi-pencil"></i>
              </button>
              <?php if (!$isSelf): ?>
              <button class="btn btn-sm btn-light border rounded-3"
                      onclick="toggleStatus(<?= $u['id'] ?>, <?= $u['is_active'] ?>, '<?= e($u['name']) ?>')"
                      title="<?= $u['is_active'] ? 'Deactivate' : 'Activate' ?>">
                <i class="bi bi-<?= $u['is_active'] ? 'person-fill-slash' : 'person-check-fill' ?>"></i>
              </button>
              <button class="btn btn-sm btn-light border rounded-3 text-danger"
                      onclick="deleteUser(<?= $u['id'] ?>, '<?= e($u['name']) ?>')"
                      title="Delete">
                <i class="bi bi-trash3"></i>
              </button>
              <?php endif; ?>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <!-- Pagination -->
    <?php if ($totalPages > 1): ?>
    <div class="d-flex justify-content-between align-items-center px-3 py-2 border-top">
      <small class="text-muted">
        Showing <?= $offset+1 ?>–<?= min($offset+$perPage,$totalFiltered) ?> of <?= $totalFiltered ?> users
      </small>
      <nav>
        <ul class="pagination pagination-sm mb-0">
          <?php for ($p=1; $p<=$totalPages; $p++): ?>
          <li class="page-item <?= $p===$page?'active':'' ?>">
            <a class="page-link" href="?page=<?= $p ?>&search=<?= urlencode($search) ?>&role=<?= urlencode($role) ?>&status=<?= urlencode($status) ?>">
              <?= $p ?>
            </a>
          </li>
          <?php endfor; ?>
        </ul>
      </nav>
    </div>
    <?php endif; ?>
  </div>
</div>

<!-- Add User Modal -->
<div class="modal fade" id="addUserModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow">
      <div class="modal-header border-0 pb-0">
        <h5 class="modal-title fw-bold">
          <i class="bi bi-person-plus me-2 text-primary"></i>Add New User
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <form id="addUserForm">
        <div class="modal-body">
          <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
          <input type="hidden" name="action" value="create">
          <div class="row g-3">
            <div class="col-12">
              <label class="form-label fw-semibold small">Full Name <span class="text-danger">*</span></label>
              <input type="text" name="name" class="form-control" required>
            </div>
            <div class="col-12">
              <label class="form-label fw-semibold small">Email Address <span class="text-danger">*</span></label>
              <input type="email"
                     name="email"
                     class="form-control"
                     required
                     autocomplete="off">
            </div>
            <div class="col-md-6">
              <label class="form-label fw-semibold small">Role <span class="text-danger">*</span></label>
              <select name="role" class="form-select" required>
                <option value="staff">Staff</option>
                <option value="admin">Admin</option>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label fw-semibold small">Status</label>
              <select name="is_active" class="form-select">
                <option value="1">Active</option>
                <option value="0">Inactive</option>
              </select>
            </div>
            <div class="col-12">
              <label class="form-label fw-semibold small">Password</label>
              <div class="input-group">
                <input type="password"
                       name="password"
                       id="addPassword"
                       class="form-control"
                       minlength="8"
                       placeholder="Leave blank to auto-generate"
                       autocomplete="new-password"
                       data-pw="input" data-pw-group="addUser">
                <button type="button" class="btn btn-outline-secondary" onclick="togglePwd('addPassword')">
                  <i class="bi bi-eye" id="addPasswordIcon"></i>
                </button>
              </div>
              <div data-pw="meter" data-pw-group="addUser"></div>
              <div class="form-text">
                Leave blank to generate a secure password automatically.
              </div>
            </div>
            <div class="col-12">
              <div class="form-check mt-1">
                <input class="form-check-input" type="checkbox" id="addMustChange" name="must_change_password" checked>
                <label class="form-check-label small fw-semibold" for="addMustChange">
                  Require password change on first login
                </label>
              </div>
            </div>
          </div>
        </div>
        <div class="modal-footer border-0 pt-0">
          <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary">
            <i class="bi bi-check-lg me-1"></i> Create User
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Edit User Modal -->
<div class="modal fade" id="editUserModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow">
      <div class="modal-header border-0 pb-0">
        <h5 class="modal-title fw-bold">
          <i class="bi bi-pencil me-2 text-primary"></i>Edit User
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <form id="editUserForm">
        <div class="modal-body">
          <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
          <input type="hidden" name="action" value="update">
          <input type="hidden" name="user_id" id="editUserId">
          <div class="row g-3">
            <div class="col-12">
              <label class="form-label fw-semibold small">Full Name <span class="text-danger">*</span></label>
              <input type="text" name="name" id="editName" class="form-control" required>
            </div>
            <div class="col-12">
              <label class="form-label fw-semibold small">Email Address <span class="text-danger">*</span></label>
              <input type="email" name="email" id="editEmail" class="form-control" required>
            </div>
            <div class="col-md-6">
              <label class="form-label fw-semibold small">Role</label>
              <select name="role" id="editRole" class="form-select">
                <option value="staff">Staff</option>
                <option value="admin">Admin</option>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label fw-semibold small">Status</label>
              <select name="is_active" id="editActive" class="form-select">
                <option value="1">Active</option>
                <option value="0">Inactive</option>
              </select>
            </div>
            <div class="col-12">
              <label class="form-label fw-semibold small">New Password</label>
              <div class="input-group">
                <input type="password"
                       name="password"
                       id="editPassword"
                       class="form-control"
                       minlength="8"
                       placeholder="Leave blank to keep current"
                       autocomplete="new-password"
                       data-pw="input" data-pw-group="editUser">
                <button type="button" class="btn btn-outline-secondary" onclick="togglePwd('editPassword')">
                  <i class="bi bi-eye" id="editPasswordIcon"></i>
                </button>
              </div>
              <div data-pw="meter" data-pw-group="editUser"></div>
            </div>
          </div>
        </div>
        <div class="modal-footer border-0 pt-0">
          <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary">
            <i class="bi bi-check-lg me-1"></i> Save Changes
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<style>
.text-purple { color: #7c3aed !important; }
.border-purple { border-color: #7c3aed !important; }
.bg-purple { background-color: rgba(124, 58, 237, var(--bs-bg-opacity, 1)) !important; }
</style>

<script src="<?= APP_URL ?>/assets/js/password-strength.js"></script>
<script>
const CSRF = '<?= $csrfToken ?>';
const BASE = '<?= APP_URL ?>/users/actions.php';

// togglePwd() is provided globally by assets/js/password-strength.js

// Add User
document.getElementById('addUserForm').addEventListener('submit', function(e) {
  e.preventDefault();
  const btn = this.querySelector('[type=submit]');
  btn.disabled = true;
  fetch(BASE, { method:'POST', body: new FormData(this) })
    .then(r => r.json())
    .then(d => {
      btn.disabled = false;
      if (d.success) {
        bootstrap.Modal.getInstance(document.getElementById('addUserModal')).hide();
        Swal.fire({
          icon:'success', title:'User Created!', text:d.message,
          timer:1500, showConfirmButton:false, position:'top-end', toast:true
        }).then(() => location.reload());
      } else {
        Swal.fire({ icon:'error', title:'Error', text:d.message, confirmButtonColor:'#3730A3' });
      }
    }).catch(() => { btn.disabled = false; });
});

// Edit User
function editUser(u) {
  document.getElementById('editUserId').value   = u.id;
  document.getElementById('editName').value     = u.name;
  document.getElementById('editEmail').value    = u.email;
  document.getElementById('editRole').value     = u.role;
  document.getElementById('editActive').value   = u.is_active;
  const editPwField = document.getElementById('editPassword');
  editPwField.value = '';
  editPwField.dispatchEvent(new Event('input'));
  new bootstrap.Modal(document.getElementById('editUserModal')).show();
}

document.getElementById('editUserForm').addEventListener('submit', function(e) {
  e.preventDefault();
  const btn = this.querySelector('[type=submit]');
  btn.disabled = true;
  fetch(BASE, { method:'POST', body: new FormData(this) })
    .then(r => r.json())
    .then(d => {
      btn.disabled = false;
      if (d.success) {
        bootstrap.Modal.getInstance(document.getElementById('editUserModal')).hide();
        Swal.fire({
          icon:'success', title:'Updated!', text:d.message,
          timer:1500, showConfirmButton:false, position:'top-end', toast:true
        }).then(() => location.reload());
      } else {
        Swal.fire({ icon:'error', title:'Error', text:d.message, confirmButtonColor:'#3730A3' });
      }
    }).catch(() => { btn.disabled = false; });
});

// Toggle Status
function toggleStatus(id, current, name) {
  const action = current ? 'Deactivate' : 'Activate';
  Swal.fire({
    icon: 'question', title: action + ' ' + name + '?',
    text: current ? 'This user will no longer be able to log in.'
                  : 'This user will regain access to InvoiceFlow.',
    showCancelButton: true, confirmButtonColor: '#3730A3',
    confirmButtonText: 'Yes, ' + action, reverseButtons: true,
  }).then(r => {
    if (!r.isConfirmed) return;
    const fd = new FormData();
    fd.append('csrf_token', CSRF);
    fd.append('action', 'toggle_status');
    fd.append('user_id', id);
    fetch(BASE, { method:'POST', body:fd })
      .then(r => r.json())
      .then(d => {
        if (d.success) location.reload();
        else Swal.fire({ icon:'error', title:'Error', text:d.message });
      });
  });
}

// Delete User
function deleteUser(id, name) {
  Swal.fire({
    icon: 'warning', title: 'Delete ' + name + '?',
    text: 'This cannot be undone. Their invoices will remain but will be unlinked.',
    showCancelButton: true, confirmButtonColor: '#dc2626',
    confirmButtonText: 'Yes, delete', reverseButtons: true,
  }).then(r => {
    if (!r.isConfirmed) return;
    const fd = new FormData();
    fd.append('csrf_token', CSRF);
    fd.append('action', 'delete');
    fd.append('user_id', id);
    fetch(BASE, { method:'POST', body:fd })
      .then(r => r.json())
      .then(d => {
        if (d.success) location.reload();
        else Swal.fire({ icon:'error', title:'Error', text:d.message });
      });
  });
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>