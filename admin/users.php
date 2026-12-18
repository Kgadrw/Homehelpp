<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/config.php';

requireRole('admin');

$admin_name = $_SESSION['user_name'];
$admin_id   = $_SESSION['user_id'];

// ── HANDLE ACTIONS ────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCSRF();

    $action  = $_POST['action']  ?? '';
    $user_id = (int)($_POST['user_id'] ?? 0);

    // Prevent admin from modifying themselves
    if ($user_id === $admin_id) {
        flashSet('error', 'You cannot modify your own account from here.');
        redirect(BASE_URL . '/admin/users');
    }

    if ($user_id) {
        if ($action === 'block') {
            $stmt = $conn->prepare("UPDATE users SET status='blocked' WHERE id=?");
            $stmt->bind_param('i', $user_id); $stmt->execute();
            flashSet('success', 'User blocked successfully.');

        } elseif ($action === 'unblock') {
            $stmt = $conn->prepare("UPDATE users SET status='active' WHERE id=?");
            $stmt->bind_param('i', $user_id); $stmt->execute();
            flashSet('success', 'User unblocked successfully.');

        } elseif ($action === 'change_role') {
            $new_role = $_POST['new_role'] ?? '';
            $allowed_roles = ['client','provider','agent','admin'];
            if (in_array($new_role, $allowed_roles)) {
                $stmt = $conn->prepare("UPDATE users SET role=? WHERE id=?");
                $stmt->bind_param('si', $new_role, $user_id); $stmt->execute();
                $role_label = $new_role === 'agent' ? 'Team' : ucfirst($new_role);
                flashSet('success', 'User role updated to ' . $role_label . '.');
            }

        } elseif ($action === 'delete') {
            // Soft delete — block first, prevent accidental permanent delete
            $stmt = $conn->prepare("DELETE FROM users WHERE id=? AND role != 'admin'");
            $stmt->bind_param('i', $user_id); $stmt->execute();
            if ($stmt->affected_rows > 0) {
                flashSet('success', 'User deleted successfully.');
            } else {
                flashSet('error', 'Cannot delete admin accounts.');
            }
        }
    }
    redirect(BASE_URL . '/admin/users');
}

// ── FILTERS ───────────────────────────────────────────────────
$filter_role   = $_GET['role']   ?? 'all';
$filter_status = $_GET['status'] ?? 'all';
$search        = sanitize($_GET['search'] ?? '');

$allowed_roles   = ['all','client','provider','agent','admin'];
$allowed_statuses= ['all','active','blocked'];
if (!in_array($filter_role,   $allowed_roles))    $filter_role   = 'all';
if (!in_array($filter_status, $allowed_statuses)) $filter_status = 'all';

// ── FETCH USERS ───────────────────────────────────────────────
$where  = "WHERE 1=1";
$params = []; $types = '';

if ($filter_role !== 'all')   { $where .= " AND role=?";   $params[] = $filter_role;   $types .= 's'; }
if ($filter_status !== 'all') { $where .= " AND status=?"; $params[] = $filter_status; $types .= 's'; }
if ($search) {
    $like    = "%$search%";
    $where  .= " AND (name LIKE ? OR email LIKE ? OR phone LIKE ?)";
    $params[] = $like; $params[] = $like; $params[] = $like;
    $types  .= 'sss';
}

$stmt = $conn->prepare("SELECT * FROM users $where ORDER BY created_at DESC");
if ($params) $stmt->bind_param($types, ...$params);
$stmt->execute();
$users = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Booking count per user
$booking_counts = [];
$bc = $conn->query("SELECT client_id, COUNT(*) as cnt FROM bookings GROUP BY client_id");
foreach ($bc->fetch_all(MYSQLI_ASSOC) as $r) $booking_counts[$r['client_id']] = $r['cnt'];

$flash = flashGet();
$notif_count = unreadNotifCount();

// Helper: display label for a role (DB value stays 'agent', UI shows 'Team')
function roleLabel($role) {
    return $role === 'agent' ? 'Team' : ucfirst($role);
}

// ── SHELL ─────────────────────────────────────────────────────
$page_title   = 'Users';
$page_heading = 'Users';
$dash_role    = 'admin';
$dash_page    = 'users';
$user_name    = $admin_name;
include __DIR__ . '/../includes/dash-head.php';
?>
</head>
<body>

<!-- DELETE CONFIRM MODAL -->
<div class="modal-overlay" id="deleteModal">
  <div class="modal">
    <h3>Delete User?</h3>
    <p id="deleteModalMsg">This will permanently delete the user and all their data. This action cannot be undone.</p>
    <div class="modal-actions">
      <button class="btn btn-outline" onclick="closeDeleteModal()">Cancel</button>
      <button class="btn btn-danger" onclick="confirmDelete()"><i data-lucide="trash-2"></i> Delete</button>
    </div>
  </div>
</div>

<!-- Hidden forms -->
<form method="POST" id="actionForm" style="display:none">
  <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>"/>
  <input type="hidden" name="action"   id="formAction"  value=""/>
  <input type="hidden" name="user_id"  id="formUserId"  value=""/>
  <input type="hidden" name="new_role" id="formNewRole" value=""/>
</form>

<?php include __DIR__ . '/../includes/dash-sidebar.php'; ?>

<?php if($flash): ?>
  <div class="flash flash-<?= e($flash['type']) ?>">
    <i data-lucide="<?= $flash['type']==='success' ? 'check-circle-2' : 'alert-triangle' ?>"></i>
    <span><?= e($flash['message']) ?></span>
  </div>
<?php endif; ?>

<div class="bk-page">
  <header class="bk-hero">
    <h1 class="bk-title">Users</h1>
  </header>

  <div class="filter-bar bk-filters">
    <div class="filter-left">
      <select class="filter-select" onchange="applyFilter('role', this.value)">
        <option value="all"      <?= $filter_role==='all'      ? 'selected':'' ?>>All Roles</option>
        <option value="client"   <?= $filter_role==='client'   ? 'selected':'' ?>>Clients</option>
        <option value="provider" <?= $filter_role==='provider' ? 'selected':'' ?>>Job Seekers</option>
        <option value="agent"    <?= $filter_role==='agent'    ? 'selected':'' ?>>Team</option>
        <option value="admin"    <?= $filter_role==='admin'    ? 'selected':'' ?>>Admins</option>
      </select>
      <select class="filter-select" onchange="applyFilter('status', this.value)">
        <option value="all"     <?= $filter_status==='all'     ? 'selected':'' ?>>All Status</option>
        <option value="active"  <?= $filter_status==='active'  ? 'selected':'' ?>>Active</option>
        <option value="blocked" <?= $filter_status==='blocked' ? 'selected':'' ?>>Blocked</option>
      </select>
    </div>
    <form method="GET" class="search-wrap">
      <i data-lucide="search"></i>
      <input type="hidden" name="role"   value="<?= e($filter_role) ?>"/>
      <input type="hidden" name="status" value="<?= e($filter_status) ?>"/>
      <input type="text" name="search" placeholder="Search" value="<?= e($search) ?>" autocomplete="off"/>
    </form>
  </div>

  <section class="bk-list" aria-label="Users table">
    <header class="bk-list-head">
      <h2>Accounts</h2>
      <span><?= count($users) ?> shown</span>
    </header>

    <?php if(empty($users)): ?>
      <div class="bk-empty">
        <i data-lucide="users"></i>
        <h4>No users</h4>
        <p>Nothing matches<?= $search ? ' “' . e($search) . '”' : ' this filter' ?>.</p>
      </div>
    <?php else: ?>
      <div class="bk-table-wrap">
        <table class="bk-table bk-table-users">
          <thead>
            <tr>
              <th class="bk-col-client">User</th>
              <th class="bk-col-service">Role</th>
              <th class="bk-col-place">Phone</th>
              <th class="bk-col-date">Joined</th>
              <th class="bk-col-status">Status</th>
              <th class="bk-col-actions"></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach($users as $u):
              $is_me = ((int)$u['id'] === (int)$admin_id);
              $created_ts = strtotime($u['created_at']);
              $day_key = date('Y-m-d', $created_ts);
              if ($day_key === date('Y-m-d')) $date_label = date('H:i', $created_ts);
              elseif ($day_key === date('Y-m-d', strtotime('-1 day'))) $date_label = 'Yesterday';
              elseif (date('Y', $created_ts) === date('Y')) $date_label = date('j M', $created_ts);
              else $date_label = date('j M Y', $created_ts);
              $initials = strtoupper(substr(trim($u['name']), 0, 1));
              $name_parts = preg_split('/\s+/', trim($u['name']));
              if (count($name_parts) > 1) {
                $initials = strtoupper(substr($name_parts[0], 0, 1) . substr(end($name_parts), 0, 1));
              }
              $status_class = $u['status']==='active' ? 's-approved' : 's-rejected';
              $status_label = $u['status']==='active' ? 'Active' : 'Blocked';
            ?>
              <tr class="bk-tr<?= $u['status']==='blocked' ? ' is-unread' : '' ?>">
                <td class="bk-col-client">
                  <div class="bk-client">
                    <span class="bk-av av-<?= e($u['role']) ?>"><?= e($initials) ?></span>
                    <span class="bk-client-text">
                      <strong><?= e($u['name']) ?><?php if($is_me): ?> <span class="you-badge">You</span><?php endif; ?></strong>
                      <span><?= e($u['email']) ?></span>
                    </span>
                  </div>
                </td>
                <td class="bk-col-service">
                  <?php if($is_me): ?>
                    <span class="role-badge rb-<?= e($u['role']) ?>"><?= roleLabel($u['role']) ?></span>
                  <?php else: ?>
                    <select class="mini-select" id="roleSelect<?= (int)$u['id'] ?>" onchange="changeRole(<?= (int)$u['id'] ?>)">
                      <?php foreach(['client','provider','agent','admin'] as $r): ?>
                        <option value="<?= $r ?>" <?= $u['role']===$r ? 'selected':'' ?>><?= roleLabel($r) ?></option>
                      <?php endforeach; ?>
                    </select>
                  <?php endif; ?>
                </td>
                <td class="bk-col-place"><span class="bk-place"><?= e($u['phone'] ?? '—') ?></span></td>
                <td class="bk-col-date"><time datetime="<?= e(date('c', $created_ts)) ?>"><?= e($date_label) ?></time></td>
                <td class="bk-col-status">
                  <span class="bk-status-chip <?= e($status_class) ?>"><?= e($status_label) ?></span>
                </td>
                <td class="bk-col-actions">
                  <?php if($is_me): ?>
                    <span class="bk-place">—</span>
                  <?php else: ?>
                    <div class="bk-actions">
                      <?php if($u['status']==='active'): ?>
                        <button type="button" class="bk-icon-btn no" title="Block" onclick="quickAction('block',<?= (int)$u['id'] ?>)"><i data-lucide="ban"></i></button>
                      <?php else: ?>
                        <button type="button" class="bk-icon-btn ok" title="Unblock" onclick="quickAction('unblock',<?= (int)$u['id'] ?>)"><i data-lucide="check"></i></button>
                      <?php endif; ?>
                      <?php if($u['role'] !== 'admin'): ?>
                        <button type="button" class="bk-icon-btn no" title="Delete" onclick="askDelete(<?= (int)$u['id'] ?>, '<?= e(addslashes($u['name'])) ?>')"><i data-lucide="trash-2"></i></button>
                      <?php endif; ?>
                    </div>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
</div>

<script>
function applyFilter(key, val){
  var url = new URL(window.location.href);
  url.searchParams.set(key, val);
  window.location.href = url.toString();
}

function quickAction(action, id){
  document.getElementById('formAction').value  = action;
  document.getElementById('formUserId').value  = id;
  document.getElementById('formNewRole').value = '';
  document.getElementById('actionForm').submit();
}

function changeRole(id){
  var role = document.getElementById('roleSelect'+id).value;
  document.getElementById('formAction').value  = 'change_role';
  document.getElementById('formUserId').value  = id;
  document.getElementById('formNewRole').value = role;
  document.getElementById('actionForm').submit();
}

var _deleteId = 0;
function askDelete(id, name){
  _deleteId = id;
  document.getElementById('deleteModalMsg').textContent =
    'Delete "' + name + '"? This will permanently remove their account and all data.';
  document.getElementById('deleteModal').classList.add('open');
  document.body.style.overflow = 'hidden';
}
function closeDeleteModal(){
  document.getElementById('deleteModal').classList.remove('open');
  document.body.style.overflow = '';
}
function confirmDelete(){
  document.getElementById('formAction').value  = 'delete';
  document.getElementById('formUserId').value  = _deleteId;
  document.getElementById('formNewRole').value = '';
  document.getElementById('actionForm').submit();
}
document.getElementById('deleteModal').addEventListener('click',function(e){if(e.target===this)closeDeleteModal();});
</script>
<?php include __DIR__ . '/../includes/dash-end.php'; ?>
