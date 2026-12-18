<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/config.php';

requireRole('admin');

$admin_name = $_SESSION['user_name'];

// ── HANDLE ACTIONS ────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCSRF();

    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $name        = sanitize($_POST['name']        ?? '');
        $description = sanitize($_POST['description'] ?? '');
        $icon        = serviceLucideIcon(sanitize($_POST['icon'] ?? ''), $name);

        if (!$name) {
            flashSet('error', 'Service name is required.');
        } else {
            $chk = $conn->prepare("SELECT id FROM services WHERE name = ?");
            $chk->bind_param('s', $name); $chk->execute();
            if ($chk->get_result()->num_rows > 0) {
                flashSet('error', "A service named \"$name\" already exists.");
            } else {
                $max = $conn->query("SELECT IFNULL(MAX(sort_order),0)+1 AS n FROM services")->fetch_row()[0];
                $stmt = $conn->prepare("INSERT INTO services (name, description, icon, status, sort_order) VALUES (?,?,?,'active',?)");
                $stmt->bind_param('sssi', $name, $description, $icon, $max);
                $stmt->execute();
                flashSet('success', "Service \"$name\" created successfully.");
            }
        }

    } elseif ($action === 'edit') {
        $id          = (int)($_POST['service_id']   ?? 0);
        $name        = sanitize($_POST['name']        ?? '');
        $description = sanitize($_POST['description'] ?? '');
        $icon        = serviceLucideIcon(sanitize($_POST['icon'] ?? ''), $name);

        if (!$id || !$name) {
            flashSet('error', 'Service name is required.');
        } else {
            $stmt = $conn->prepare("UPDATE services SET name=?, description=?, icon=? WHERE id=?");
            $stmt->bind_param('sssi', $name, $description, $icon, $id);
            $stmt->execute();
            flashSet('success', "Service updated successfully.");
        }

    } elseif ($action === 'toggle') {
        $id = (int)($_POST['service_id'] ?? 0);
        if ($id) {
            $cur = $conn->prepare("SELECT status FROM services WHERE id=?");
            $cur->bind_param('i', $id); $cur->execute();
            $row = $cur->get_result()->fetch_assoc();
            $new = ($row['status'] === 'active') ? 'inactive' : 'active';
            $stmt = $conn->prepare("UPDATE services SET status=? WHERE id=?");
            $stmt->bind_param('si', $new, $id); $stmt->execute();
            flashSet('success', "Service ".($new==='active'?'activated':'deactivated')." successfully.");
        }

    } elseif ($action === 'delete') {
        $id = (int)($_POST['service_id'] ?? 0);
        if ($id) {
            $chk = $conn->prepare("SELECT COUNT(*) FROM bookings WHERE service_id=?");
            $chk->bind_param('i', $id); $chk->execute();
            $used = $chk->get_result()->fetch_row()[0];
            if ($used > 0) {
                flashSet('error', "Cannot delete — this service has $used booking(s). Deactivate it instead.");
            } else {
                $stmt = $conn->prepare("DELETE FROM services WHERE id=?");
                $stmt->bind_param('i', $id); $stmt->execute();
                flashSet('success', "Service deleted successfully.");
            }
        }

    } elseif ($action === 'reorder') {
        $ids = $_POST['order'] ?? [];
        foreach ($ids as $pos => $sid) {
            $sid = (int)$sid; $pos = (int)$pos + 1;
            $s = $conn->prepare("UPDATE services SET sort_order=? WHERE id=?");
            $s->bind_param('ii', $pos, $sid); $s->execute();
        }
        echo json_encode(['ok' => true]); exit;
    }

    redirect(BASE_URL . '/admin/services');
}

$services = $conn->query("
    SELECT s.*,
           COUNT(b.id) AS booking_count
    FROM services s
    LEFT JOIN bookings b ON b.service_id = s.id
    GROUP BY s.id
    ORDER BY s.sort_order ASC, s.id ASC
")->fetch_all(MYSQLI_ASSOC);

$flash = flashGet();
$notif_count = unreadNotifCount();

$lucide_options = serviceIconOptions();
$default_icon   = 'sparkles';

$page_title   = 'Services';
$page_heading = 'Services';
$dash_role    = 'admin';
$dash_page    = 'settings';
$user_name    = $admin_name;
include __DIR__ . '/../includes/dash-head.php';
?>
</head>
<body>

<div class="modal-overlay" id="deleteModal">
  <div class="modal">
    <h3>Delete Service?</h3>
    <p id="deleteModalMsg">This will permanently delete this service. This cannot be undone.</p>
    <div class="modal-actions">
      <button class="btn btn-outline" onclick="closeModal()">Cancel</button>
      <button class="btn btn-danger" onclick="confirmDelete()"><i data-lucide="trash-2"></i> Delete</button>
    </div>
  </div>
</div>

<form method="POST" id="toggleForm" style="display:none">
  <input type="hidden" name="csrf_token"  value="<?= generateCSRFToken() ?>"/>
  <input type="hidden" name="action"      value="toggle"/>
  <input type="hidden" name="service_id"  id="toggleId" value=""/>
</form>
<form method="POST" id="deleteForm" style="display:none">
  <input type="hidden" name="csrf_token"  value="<?= generateCSRFToken() ?>"/>
  <input type="hidden" name="action"      value="delete"/>
  <input type="hidden" name="service_id"  id="deleteId" value=""/>
</form>

<?php include __DIR__ . '/../includes/dash-sidebar.php'; ?>

<?php if($flash): ?>
  <div class="flash flash-<?= e($flash['type']) ?>">
    <i data-lucide="<?= $flash['type']==='success' ? 'check-circle-2' : 'alert-triangle' ?>"></i>
    <span><?= e($flash['message']) ?></span>
  </div>
<?php endif; ?>

<div class="st-page sv-page">
  <a class="st-back" href="<?= e(BASE_URL . '/settings') ?>"><i data-lucide="chevron-left"></i> Settings</a>

  <header class="st-hero st-hero-row">
    <div>
      <h1 class="st-title">Services</h1>
    </div>
    <button type="button" class="btn btn-navy" onclick="resetForm()"><i data-lucide="plus"></i> Add</button>
  </header>

  <div class="tm-layout">
    <div>
      <p class="st-section-label"><?= count($services) ?> service<?= count($services)!==1?'s':'' ?> · drag to reorder</p>
      <div class="st-group" id="servicesList">
        <?php if (empty($services)): ?>
          <div class="st-empty">
            <i data-lucide="layers"></i>
            <h4>No services yet</h4>
            <p>Add your first service with the form.</p>
          </div>
        <?php else: ?>
          <?php foreach ($services as $svc):
            $svc_icon = serviceLucideIcon($svc['icon'] ?? '', $svc['name'] ?? '');
            $is_active = $svc['status'] === 'active';
          ?>
            <div class="sv-row<?= $is_active ? '' : ' is-inactive' ?>" data-id="<?= (int)$svc['id'] ?>" draggable="true">
              <span class="sv-drag" title="Drag to reorder"><i data-lucide="grip-vertical"></i></span>
              <span class="sv-ico"><i data-lucide="<?= e($svc_icon) ?>"></i></span>
              <div class="tm-body">
                <strong><?= e($svc['name']) ?></strong>
                <span><?= e($svc['description'] ?: 'No description') ?></span>
                <em><?= (int)$svc['booking_count'] ?> booking<?= (int)$svc['booking_count']!==1?'s':'' ?></em>
              </div>
              <span class="tm-status <?= $is_active ? 'on' : 'off' ?>"><?= $is_active ? 'Active' : 'Off' ?></span>
              <div class="tm-actions">
                <button type="button" class="tm-act" title="Edit"
                  onclick="loadEdit(<?= (int)$svc['id'] ?>, '<?= e(addslashes($svc['name'])) ?>', '<?= e(addslashes($svc['description']??'')) ?>', '<?= e($svc_icon) ?>')">
                  <i data-lucide="pencil"></i>
                </button>
                <button type="button" class="tm-act" title="<?= $is_active ? 'Disable' : 'Enable' ?>"
                  onclick="toggleService(<?= (int)$svc['id'] ?>)">
                  <i data-lucide="<?= $is_active ? 'pause' : 'play' ?>"></i>
                </button>
                <?php if ((int)$svc['booking_count'] === 0): ?>
                  <button type="button" class="tm-act danger" title="Delete"
                    onclick="askDelete(<?= (int)$svc['id'] ?>, '<?= e(addslashes($svc['name'])) ?>')">
                    <i data-lucide="trash-2"></i>
                  </button>
                <?php endif; ?>
              </div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>

    <aside class="st-card tm-form-card" id="formCard">
      <h2 class="tm-form-title" id="formCardTitle">New Service</h2>
      <p class="tm-form-sub">Shown to clients on the booking form.</p>
      <form method="POST" id="serviceForm">
        <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>"/>
        <input type="hidden" name="action"     id="formAction" value="create"/>
        <input type="hidden" name="service_id" id="formServiceId" value=""/>

        <div class="st-form-group">
          <label>Icon</label>
          <div class="sv-icon-preview" id="iconPreview"><i data-lucide="<?= e($default_icon) ?>"></i></div>
          <input type="hidden" name="icon" id="iconInput" value="<?= e($default_icon) ?>"/>
          <div class="sv-icon-picker" id="iconPicker">
            <?php foreach ($lucide_options as $key => $label): ?>
              <button type="button" class="sv-icon-opt <?= $key === $default_icon ? 'selected' : '' ?>"
                data-icon="<?= e($key) ?>" title="<?= e($label) ?>"
                onclick="selectIcon('<?= e($key) ?>', this)">
                <i data-lucide="<?= e($key) ?>"></i>
              </button>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="st-form-group">
          <label for="svcName">Name</label>
          <input type="text" id="svcName" name="name" placeholder="e.g. Nanny" required/>
        </div>

        <div class="st-form-group">
          <label for="svcDesc">Description</label>
          <textarea id="svcDesc" name="description" rows="3" placeholder="Brief description shown to clients..."></textarea>
        </div>

        <div class="st-form-actions">
          <button type="submit" class="btn btn-navy" id="submitBtn"><i data-lucide="plus"></i> <span>Create</span></button>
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
function selectIcon(name, btn){
  if(!name) return;
  document.getElementById('iconInput').value = name;
  document.getElementById('iconPreview').innerHTML = '<i data-lucide="' + name + '"></i>';
  document.querySelectorAll('.sv-icon-opt').forEach(function(b){ b.classList.remove('selected'); });
  if(btn) btn.classList.add('selected');
  else {
    var match = document.querySelector('.sv-icon-opt[data-icon="' + name + '"]');
    if(match) match.classList.add('selected');
  }
  if (window.lucide) lucide.createIcons();
}
function loadEdit(id, name, desc, icon){
  document.getElementById('formAction').value    = 'edit';
  document.getElementById('formServiceId').value = id;
  document.getElementById('svcName').value        = name;
  document.getElementById('svcDesc').value        = desc;
  selectIcon(icon || '<?= e($default_icon) ?>', null);
  document.getElementById('formCardTitle').textContent = 'Edit Service';
  setSubmitLabel('check', 'Save');
  document.getElementById('formCard').scrollIntoView({behavior:'smooth', block:'nearest'});
}
function resetForm(){
  document.getElementById('formAction').value    = 'create';
  document.getElementById('formServiceId').value = '';
  document.getElementById('serviceForm').reset();
  selectIcon('<?= e($default_icon) ?>', document.querySelector('.sv-icon-opt[data-icon="<?= e($default_icon) ?>"]'));
  document.getElementById('formCardTitle').textContent = 'New Service';
  setSubmitLabel('plus', 'Create');
}
function toggleService(id){
  document.getElementById('toggleId').value = id;
  document.getElementById('toggleForm').submit();
}
var _delId = 0;
function askDelete(id, name){
  _delId = id;
  document.getElementById('deleteModalMsg').textContent =
    'Delete service "' + name + '"? This cannot be undone.';
  document.getElementById('deleteModal').classList.add('open');
  document.body.style.overflow='hidden';
}
function closeModal(){
  document.getElementById('deleteModal').classList.remove('open');
  document.body.style.overflow='';
}
function confirmDelete(){
  document.getElementById('deleteId').value = _delId;
  document.getElementById('deleteForm').submit();
}
document.getElementById('deleteModal').addEventListener('click',function(e){if(e.target===this)closeModal();});

var list = document.getElementById('servicesList');
if(list){
  var dragging = null;
  list.addEventListener('dragstart',function(e){
    dragging = e.target.closest('.sv-row');
    if(!dragging) return;
    setTimeout(function(){ if(dragging) dragging.style.opacity='0.4'; },0);
  });
  list.addEventListener('dragend',function(){
    if(dragging) dragging.style.opacity='';
    dragging = null;
    saveOrder();
  });
  list.addEventListener('dragover',function(e){
    e.preventDefault();
    var over = e.target.closest('.sv-row');
    if(over && over !== dragging){
      var rect = over.getBoundingClientRect();
      var mid  = rect.top + rect.height/2;
      if(e.clientY < mid) list.insertBefore(dragging, over);
      else list.insertBefore(dragging, over.nextSibling);
    }
  });
  function saveOrder(){
    var ids = Array.from(list.querySelectorAll('.sv-row')).map(function(c){ return c.dataset.id; });
    if(!ids.length) return;
    fetch('', {
      method:'POST',
      headers:{'Content-Type':'application/x-www-form-urlencoded'},
      body:'action=reorder&csrf_token=<?= generateCSRFToken() ?>&'+ids.map(function(id){return 'order[]='+id;}).join('&')
    });
  }
}
</script>
<?php include __DIR__ . '/../includes/dash-end.php'; ?>
