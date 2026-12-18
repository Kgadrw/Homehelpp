<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/config.php';

requireRole('admin');

$admin_name = $_SESSION['user_name'];

// ── HANDLE ACTIONS ────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCSRF();

    $action = $_POST['action'] ?? '';

    if ($action === 'create_agent') {
        $name     = sanitize($_POST['name']     ?? '');
        $email    = sanitize($_POST['email']    ?? '');
        $phone    = sanitize($_POST['phone']    ?? '');
        $password = $_POST['password'] ?? '';
        $services = $_POST['services'] ?? [];

        if (!$name || !$email || !$phone || !$password) {
            flashSet('error', 'Please fill in all required fields.');
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flashSet('error', 'Please enter a valid email address.');
        } elseif (strlen($password) < 6) {
            flashSet('error', 'Password must be at least 6 characters.');
        } else {
            $chk = $conn->prepare("SELECT id FROM users WHERE email=?");
            $chk->bind_param('s', $email); $chk->execute();
            if ($chk->get_result()->num_rows > 0) {
                flashSet('error', "Email \"$email\" is already registered.");
            } else {
                $hash = password_hash($password, PASSWORD_BCRYPT);
                $stmt = $conn->prepare("INSERT INTO users (name, email, phone, password, role, status) VALUES (?,?,?,?,'agent','active')");
                $stmt->bind_param('ssss', $name, $email, $phone, $hash);
                $stmt->execute();
                $user_id = $conn->insert_id;

                $svc_ids = implode(',', array_map('intval', $services));
                $stmt2 = $conn->prepare("INSERT INTO agents (user_id, assigned_service_ids, whatsapp_number, is_active) VALUES (?,?,?,1)");
                $stmt2->bind_param('iss', $user_id, $svc_ids, $phone);
                $stmt2->execute();

                flashSet('success', "Team member \"$name\" created successfully.");
            }
        }

    } elseif ($action === 'update_agent') {
        $agent_user_id = (int)($_POST['agent_user_id'] ?? 0);
        $name          = sanitize($_POST['name']       ?? '');
        $phone         = sanitize($_POST['phone']      ?? '');
        $services      = $_POST['services'] ?? [];
        $is_active     = isset($_POST['is_active']) ? 1 : 0;

        if ($agent_user_id) {
            $svc_ids = implode(',', array_map('intval', $services));
            $s1 = $conn->prepare("UPDATE users SET name=?, phone=? WHERE id=?");
            $s1->bind_param('ssi', $name, $phone, $agent_user_id); $s1->execute();
            $s2 = $conn->prepare("UPDATE agents SET assigned_service_ids=?, whatsapp_number=?, is_active=? WHERE user_id=?");
            $s2->bind_param('ssii', $svc_ids, $phone, $is_active, $agent_user_id); $s2->execute();
            flashSet('success', 'Team member updated successfully.');
        }

    } elseif ($action === 'toggle_agent') {
        $agent_user_id = (int)($_POST['agent_user_id'] ?? 0);
        if ($agent_user_id) {
            $cur = $conn->prepare("SELECT is_active FROM agents WHERE user_id=?");
            $cur->bind_param('i', $agent_user_id); $cur->execute();
            $row = $cur->get_result()->fetch_assoc();
            $new = ($row['is_active'] ?? 1) ? 0 : 1;
            $stmt = $conn->prepare("UPDATE agents SET is_active=? WHERE user_id=?");
            $stmt->bind_param('ii', $new, $agent_user_id); $stmt->execute();
            $us = $new ? 'active' : 'blocked';
            $stmt2 = $conn->prepare("UPDATE users SET status=? WHERE id=?");
            $stmt2->bind_param('si', $us, $agent_user_id); $stmt2->execute();
            flashSet('success', 'Team member '.($new ? 'activated' : 'deactivated').' successfully.');
        }

    } elseif ($action === 'delete_agent') {
        $agent_user_id = (int)($_POST['agent_user_id'] ?? 0);
        if ($agent_user_id) {
            $chk = $conn->prepare("SELECT COUNT(*) FROM bookings WHERE agent_id=? AND status NOT IN ('completed','rejected','cancelled')");
            $chk->bind_param('i', $agent_user_id); $chk->execute();
            $active_bookings = $chk->get_result()->fetch_row()[0];
            if ($active_bookings > 0) {
                flashSet('error', "Cannot delete — team member has $active_bookings active booking(s). Deactivate them first.");
            } else {
                $da = $conn->prepare("DELETE FROM agents WHERE user_id=?");
                $da->bind_param('i', $agent_user_id); $da->execute();
                $du = $conn->prepare("DELETE FROM users WHERE id=? AND role='agent'");
                $du->bind_param('i', $agent_user_id); $du->execute();
                flashSet('success', 'Team member deleted successfully.');
            }
        }
    }

    redirect(BASE_URL . '/admin/team');
}

$agents = $conn->query("
    SELECT u.id AS user_id, u.name, u.email, u.phone, u.status, u.created_at,
           a.id AS agent_id, a.assigned_service_ids, a.whatsapp_number, a.is_active,
           (SELECT COUNT(*) FROM bookings b WHERE b.agent_id = u.id) AS total_bookings,
           (SELECT COUNT(*) FROM bookings b WHERE b.agent_id = u.id AND b.status='pending') AS pending_bookings,
           (SELECT COUNT(*) FROM bookings b WHERE b.agent_id = u.id AND b.status='completed') AS completed_bookings
    FROM users u
    LEFT JOIN agents a ON a.user_id = u.id
    WHERE u.role = 'agent'
    ORDER BY u.created_at DESC
")->fetch_all(MYSQLI_ASSOC);

$services = $conn->query("SELECT * FROM services WHERE status='active' ORDER BY sort_order ASC, id ASC")->fetch_all(MYSQLI_ASSOC);

$flash = flashGet();
$notif_count = unreadNotifCount();

$page_title   = 'Team';
$page_heading = 'Team';
$dash_role    = 'admin';
$dash_page    = 'settings';
$user_name    = $admin_name;
include __DIR__ . '/../includes/dash-head.php';
?>
</head>
<body>

<div class="modal-overlay" id="deleteModal">
  <div class="modal">
    <h3>Delete Team Member?</h3>
    <p id="deleteModalMsg">This will permanently delete this team member's account.</p>
    <div class="modal-actions">
      <button class="btn btn-outline" onclick="closeModal()">Cancel</button>
      <button class="btn btn-danger" onclick="confirmDelete()"><i data-lucide="trash-2"></i> Delete</button>
    </div>
  </div>
</div>

<form method="POST" id="toggleForm" style="display:none">
  <input type="hidden" name="csrf_token"    value="<?= generateCSRFToken() ?>"/>
  <input type="hidden" name="action"        value="toggle_agent"/>
  <input type="hidden" name="agent_user_id" id="toggleUserId" value=""/>
</form>
<form method="POST" id="deleteForm" style="display:none">
  <input type="hidden" name="csrf_token"    value="<?= generateCSRFToken() ?>"/>
  <input type="hidden" name="action"        value="delete_agent"/>
  <input type="hidden" name="agent_user_id" id="deleteUserId" value=""/>
</form>

<?php include __DIR__ . '/../includes/dash-sidebar.php'; ?>

<?php if($flash): ?>
  <div class="flash flash-<?= e($flash['type']) ?>">
    <i data-lucide="<?= $flash['type']==='success' ? 'check-circle-2' : 'alert-triangle' ?>"></i>
    <span><?= e($flash['message']) ?></span>
  </div>
<?php endif; ?>

<div class="st-page tm-page">
  <a class="st-back" href="<?= e(BASE_URL . '/settings') ?>"><i data-lucide="chevron-left"></i> Settings</a>

  <header class="st-hero st-hero-row">
    <div>
      <h1 class="st-title">Team</h1>
    </div>
    <button type="button" class="btn btn-navy" onclick="resetForm()"><i data-lucide="user-plus"></i> Add</button>
  </header>

  <div class="tm-layout">
    <div>
      <p class="st-section-label"><?= count($agents) ?> member<?= count($agents)!==1?'s':'' ?></p>
      <div class="st-group" id="teamList">
        <?php if (empty($agents)): ?>
          <div class="st-empty">
            <i data-lucide="user-cog"></i>
            <h4>No team members yet</h4>
            <p>Add someone to start reviewing bookings.</p>
          </div>
        <?php else: ?>
          <?php foreach ($agents as $ag):
            $is_active   = (int)($ag['is_active'] ?? 1);
            $svc_ids_arr = array_map('intval', array_filter(explode(',', $ag['assigned_service_ids'] ?? '')));
            $svc_names = [];
            foreach ($services as $svc) {
              if (in_array((int)$svc['id'], $svc_ids_arr, true)) $svc_names[] = $svc['name'];
            }
            $svc_preview = $svc_names ? implode(' · ', array_slice($svc_names, 0, 2)) . (count($svc_names) > 2 ? '…' : '') : 'No services';
          ?>
            <div class="tm-row<?= $is_active ? '' : ' is-inactive' ?>">
              <div class="tm-av"><?= e(strtoupper(substr($ag['name'], 0, 1))) ?></div>
              <div class="tm-body">
                <strong><?= e($ag['name']) ?></strong>
                <span><?= e($ag['email']) ?></span>
                <em><?= e($svc_preview) ?> · <?= (int)$ag['total_bookings'] ?> bookings</em>
              </div>
              <span class="tm-status <?= $is_active ? 'on' : 'off' ?>"><?= $is_active ? 'Active' : 'Off' ?></span>
              <div class="tm-actions">
                <button type="button" class="tm-act" title="Edit"
                  onclick="loadEdit(
                    <?= (int)$ag['user_id'] ?>,
                    '<?= e(addslashes($ag['name'])) ?>',
                    '<?= e(addslashes($ag['email'])) ?>',
                    '<?= e(addslashes($ag['whatsapp_number'] ?: $ag['phone'] ?: '')) ?>',
                    [<?= implode(',', $svc_ids_arr) ?>],
                    <?= $is_active ?>
                  )"><i data-lucide="pencil"></i></button>
                <button type="button" class="tm-act" title="<?= $is_active ? 'Deactivate' : 'Activate' ?>"
                  onclick="toggleAgent(<?= (int)$ag['user_id'] ?>)">
                  <i data-lucide="<?= $is_active ? 'pause' : 'play' ?>"></i>
                </button>
                <button type="button" class="tm-act danger" title="Delete"
                  onclick="askDelete(<?= (int)$ag['user_id'] ?>, '<?= e(addslashes($ag['name'])) ?>')">
                  <i data-lucide="trash-2"></i>
                </button>
              </div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>

    <aside class="st-card tm-form-card" id="formCard">
      <h2 class="tm-form-title" id="formCardTitle">New Member</h2>
      <p class="tm-form-sub" id="formCardSub">Create a login for the staff dashboard.</p>
      <form method="POST" id="agentForm">
        <input type="hidden" name="csrf_token"    value="<?= generateCSRFToken() ?>"/>
        <input type="hidden" name="action"        id="formAction" value="create_agent"/>
        <input type="hidden" name="agent_user_id" id="formUserId" value=""/>

        <div class="st-form-group">
          <label for="agentName">Full name</label>
          <input type="text" id="agentName" name="name" placeholder="e.g. Jean Habimana" required/>
        </div>

        <div class="st-form-group" id="emailGroup">
          <label for="agentEmail">Email</label>
          <input type="email" id="agentEmail" name="email" placeholder="team@homehelp.rw"/>
        </div>

        <div class="st-form-group">
          <label for="agentPhone">WhatsApp / Phone</label>
          <input type="tel" id="agentPhone" name="phone" placeholder="+250 7XX XXX XXX"/>
        </div>

        <div class="st-form-group" id="passwordGroup">
          <label for="agentPassword">Password</label>
          <input type="password" id="agentPassword" name="password" placeholder="Min. 6 characters"/>
          <span class="st-hint">Used in Team Login on the homepage</span>
        </div>

        <div class="st-form-group">
          <label>Services</label>
          <?php if (empty($services)): ?>
            <p class="st-hint">No active services. Add services first.</p>
          <?php else: ?>
            <div class="tm-svc-grid" id="servicesGrid">
              <?php foreach ($services as $svc):
                $chk_icon = serviceLucideIcon($svc['icon'] ?? '', $svc['name'] ?? '');
              ?>
                <label class="tm-svc-check" id="svcItem<?= $svc['id'] ?>">
                  <input type="checkbox" name="services[]"
                    value="<?= $svc['id'] ?>"
                    id="svcChk<?= $svc['id'] ?>"
                    onchange="updateCheckStyle(<?= $svc['id'] ?>)"/>
                  <i data-lucide="<?= e($chk_icon) ?>"></i>
                  <span><?= e($svc['name']) ?></span>
                </label>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>

        <div class="st-form-group tm-active-row" id="activeGroup" hidden>
          <label for="isActive">Active</label>
          <label class="tm-switch">
            <input type="checkbox" name="is_active" id="isActive" value="1" checked/>
            <span></span>
          </label>
        </div>

        <div class="st-form-actions">
          <button type="submit" class="btn btn-navy" id="submitBtn"><i data-lucide="user-plus"></i> <span>Create</span></button>
          <button type="button" class="btn btn-outline" onclick="resetForm()">Reset</button>
        </div>
      </form>
    </aside>
  </div>
</div>

<script>
function setSubmitLabel(iconName, text){
  var b = document.getElementById('submitBtn');
  b.innerHTML = '<i data-lucide="' + iconName + '"></i> <span>' + text + '</span>';
  if (window.lucide) lucide.createIcons();
}
function updateCheckStyle(id){
  var chk = document.getElementById('svcChk'+id);
  var item = document.getElementById('svcItem'+id);
  if(chk && item) item.classList.toggle('checked', chk.checked);
}
function loadEdit(userId, name, email, phone, serviceIds, isActive){
  document.getElementById('formAction').value  = 'update_agent';
  document.getElementById('formUserId').value  = userId;
  document.getElementById('agentName').value   = name;
  document.getElementById('agentPhone').value  = phone;
  document.getElementById('emailGroup').hidden = true;
  document.getElementById('passwordGroup').hidden = true;
  document.getElementById('activeGroup').hidden = false;
  document.getElementById('isActive').checked = (isActive == 1);
  document.querySelectorAll('[id^="svcChk"]').forEach(function(c){
    c.checked = serviceIds.includes(parseInt(c.value));
    var item = document.getElementById('svcItem'+c.value);
    if(item) item.classList.toggle('checked', c.checked);
  });
  document.getElementById('formCardTitle').textContent = 'Edit Member';
  document.getElementById('formCardSub').textContent = email;
  setSubmitLabel('check', 'Save');
  document.getElementById('formCard').scrollIntoView({behavior:'smooth',block:'nearest'});
}
function resetForm(){
  document.getElementById('formAction').value = 'create_agent';
  document.getElementById('formUserId').value = '';
  document.getElementById('agentForm').reset();
  document.getElementById('emailGroup').hidden = false;
  document.getElementById('passwordGroup').hidden = false;
  document.getElementById('activeGroup').hidden = true;
  document.querySelectorAll('.tm-svc-check').forEach(function(i){i.classList.remove('checked')});
  document.getElementById('formCardTitle').textContent = 'New Member';
  document.getElementById('formCardSub').textContent = 'Create a login for the staff dashboard.';
  setSubmitLabel('user-plus', 'Create');
}
function toggleAgent(userId){
  document.getElementById('toggleUserId').value = userId;
  document.getElementById('toggleForm').submit();
}
var _delUserId = 0;
function askDelete(userId, name){
  _delUserId = userId;
  document.getElementById('deleteModalMsg').textContent =
    'Delete team member "' + name + '"? Their account and profile will be permanently removed.';
  document.getElementById('deleteModal').classList.add('open');
  document.body.style.overflow='hidden';
}
function closeModal(){
  document.getElementById('deleteModal').classList.remove('open');
  document.body.style.overflow='';
}
function confirmDelete(){
  document.getElementById('deleteUserId').value = _delUserId;
  document.getElementById('deleteForm').submit();
}
document.getElementById('deleteModal').addEventListener('click',function(e){if(e.target===this)closeModal();});
</script>
<?php include __DIR__ . '/../includes/dash-end.php'; ?>
