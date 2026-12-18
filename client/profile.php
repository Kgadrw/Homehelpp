<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/config.php';

// Allow both client and provider
if(!isLoggedIn() || !in_array($_SESSION['user_role'] ?? '', ['client','provider'])) { redirect(BASE_URL . '/login'); }

$user_id   = $_SESSION['user_id'];
$user_name = $_SESSION['user_name'];
$error     = '';
$success   = '';

// ── FETCH CURRENT USER DATA ───────────────────────────────────
$stmt = $conn->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
$stmt->bind_param('i', $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

// ── HANDLE PROFILE UPDATE ─────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    verifyCSRF();

    // ── UPDATE PROFILE INFO ───────────────────────────────────
    if ($_POST['action'] === 'update_profile') {
        $name  = sanitize($_POST['name']  ?? '');
        $phone = sanitize($_POST['phone'] ?? '');
        $email = sanitize($_POST['email'] ?? '');

        if (!$name || !$phone || !$email) {
            $error = 'Please fill in all required fields.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
        } else {
            // Check email not taken by another user
            $chk = $conn->prepare("SELECT id FROM users WHERE email = ? AND id != ? LIMIT 1");
            $chk->bind_param('si', $email, $user_id);
            $chk->execute();
            if ($chk->get_result()->num_rows > 0) {
                $error = 'This email is already used by another account.';
            } else {
                $upd = $conn->prepare("UPDATE users SET name=?, email=?, phone=? WHERE id=?");
                $upd->bind_param('sssi', $name, $email, $phone, $user_id);
                if ($upd->execute()) {
                    $_SESSION['user_name'] = $name;
                    $success = 'Profile updated successfully!';
                    $user['name']  = $name;
                    $user['email'] = $email;
                    $user['phone'] = $phone;
                } else {
                    $error = 'Something went wrong. Please try again.';
                }
            }
        }
    }

    // ── CHANGE PASSWORD ───────────────────────────────────────
    elseif ($_POST['action'] === 'change_password') {
        $current = $_POST['current_password'] ?? '';
        $new     = $_POST['new_password']     ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        if (!$current || !$new || !$confirm) {
            $error = 'Please fill in all password fields.';
        } elseif (!password_verify($current, $user['password'])) {
            $error = 'Current password is incorrect.';
        } elseif (strlen($new) < 8) {
            $error = 'New password must be at least 8 characters.';
        } elseif ($new !== $confirm) {
            $error = 'New passwords do not match.';
        } else {
            $hashed = password_hash($new, PASSWORD_BCRYPT);
            $upd = $conn->prepare("UPDATE users SET password=? WHERE id=?");
            $upd->bind_param('si', $hashed, $user_id);
            if ($upd->execute()) {
                $success = 'Password changed successfully!';
            } else {
                $error = 'Something went wrong. Please try again.';
            }
        }
    }

    // ── UPLOAD PHOTO ──────────────────────────────────────────
    elseif ($_POST['action'] === 'upload_photo') {
        if (!isset($_FILES['photo']) || $_FILES['photo']['error'] !== UPLOAD_ERR_OK) {
            $error = 'Please select a photo to upload.';
        } else {
            $file     = $_FILES['photo'];
            $allowed  = ['image/jpeg','image/png','image/webp','image/gif'];
            $max_size = 2 * 1024 * 1024; // 2MB

            if (!in_array($file['type'], $allowed)) {
                $error = 'Only JPG, PNG, WebP or GIF images are allowed.';
            } elseif ($file['size'] > $max_size) {
                $error = 'Image must be smaller than 2MB.';
            } else {
                $ext      = pathinfo($file['name'], PATHINFO_EXTENSION);
                $filename = 'user_' . $user_id . '_' . time() . '.' . $ext;
                $upload_dir = dirname(__DIR__) . '/uploads/avatars/';

                // Create dir if not exists
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0755, true);
                }

                $dest = $upload_dir . $filename;
                if (move_uploaded_file($file['tmp_name'], $dest)) {
                    // Delete old photo if exists
                    if (!empty($user['photo']) && file_exists($upload_dir . $user['photo'])) {
                        unlink($upload_dir . $user['photo']);
                    }
                    $upd = $conn->prepare("UPDATE users SET photo=? WHERE id=?");
                    $upd->bind_param('si', $filename, $user_id);
                    $upd->execute();
                    $user['photo'] = $filename;
                    $success = 'Profile photo updated!';
                } else {
                    $error = 'Failed to upload photo. Please try again.';
                }
            }
        }
    }
}

$avatar_url  = !empty($user['photo'])
    ? BASE_URL . '/uploads/avatars/' . $user['photo']
    : '';

// ── ACCOUNT STATS ─────────────────────────────────────────────
$total_bookings    = $conn->query("SELECT COUNT(*) FROM bookings WHERE client_id={$user_id}")->fetch_row()[0];
$approved_bookings = $conn->query("SELECT COUNT(*) FROM bookings WHERE client_id={$user_id} AND status='approved'")->fetch_row()[0];
$pending_bookings  = $conn->query("SELECT COUNT(*) FROM bookings WHERE client_id={$user_id} AND status='pending'")->fetch_row()[0];

$is_provider = (($user['role'] ?? '') === 'provider');
$home_href   = BASE_URL . ($is_provider ? '/provider-dashboard' : '/dashboard');

// Determine active panel (Settings-style hub)
$active_tab = $_GET['tab'] ?? 'hub';
if (!in_array($active_tab, ['hub', 'info', 'password', 'photo'], true)) $active_tab = 'hub';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $posted = $_POST['action'] ?? '';
    if ($posted === 'change_password') $active_tab = 'password';
    elseif ($posted === 'upload_photo') $active_tab = 'photo';
    elseif ($posted === 'update_profile') $active_tab = 'info';
}

$page_title = 'My Profile';
include __DIR__ . '/../includes/dash-head.php';
?>
</head>
<body>
<?php
$dash_role    = $is_provider ? 'provider' : 'client';
$dash_page    = 'profile';
$page_heading = 'My Profile';
$user_name    = $_SESSION['user_name'];
include __DIR__ . '/../includes/dash-sidebar.php';

$role_label = $is_provider ? 'Job Seeker' : 'Client';
$initial    = strtoupper(substr(trim($user['name']), 0, 1));
$profile_base = BASE_URL . '/profile';
?>

<div class="st-page">
  <?php if($error): ?>
    <div class="flash flash-error"><i data-lucide="triangle-alert"></i><span><?= e($error) ?></span></div>
  <?php endif; ?>
  <?php if($success): ?>
    <div class="flash flash-success"><i data-lucide="circle-check"></i><span><?= e($success) ?></span></div>
  <?php endif; ?>

  <?php if ($active_tab === 'hub'): ?>
    <header class="st-hero">
      <h1 class="st-title">Profile</h1>
    </header>

    <div class="st-profile">
      <a class="st-av-btn" href="<?= e($profile_base . '?tab=photo') ?>" title="Change photo" aria-label="Change photo">
        <span class="st-av">
          <?php if ($avatar_url): ?>
            <img src="<?= e($avatar_url) ?>" alt="<?= e($user['name']) ?>"/>
          <?php else: ?>
            <?= e($initial) ?>
          <?php endif; ?>
        </span>
        <span class="st-av-cam"><i data-lucide="camera"></i></span>
      </a>
      <div class="st-profile-text">
        <strong><?= e($user['name']) ?></strong>
        <span><?= e($role_label) ?></span>
        <em><?= e($user['email']) ?></em>
      </div>
    </div>

    <?php if (!$is_provider): ?>
      <p class="st-section-label">Activity</p>
      <div class="st-group">
        <div class="st-row">
          <span class="st-row-icon blue"><i data-lucide="layers"></i></span>
          <div class="st-row-body"><strong>Total bookings</strong></div>
          <em class="st-row-value"><?= (int)$total_bookings ?></em>
        </div>
        <div class="st-row">
          <span class="st-row-icon green"><i data-lucide="circle-check"></i></span>
          <div class="st-row-body"><strong>Approved</strong></div>
          <em class="st-row-value"><?= (int)$approved_bookings ?></em>
        </div>
        <div class="st-row">
          <span class="st-row-icon gray"><i data-lucide="clock"></i></span>
          <div class="st-row-body"><strong>Pending</strong></div>
          <em class="st-row-value"><?= (int)$pending_bookings ?></em>
        </div>
      </div>
    <?php endif; ?>

    <p class="st-section-label">Account</p>
    <div class="st-group">
      <a class="st-row" href="<?= e($profile_base . '?tab=info') ?>">
        <span class="st-row-icon blue"><i data-lucide="user-cog"></i></span>
        <div class="st-row-body">
          <strong>Personal Info</strong>
          <span>Name, email and phone</span>
        </div>
        <i data-lucide="chevron-right" class="st-chevron"></i>
      </a>
      <a class="st-row" href="<?= e($profile_base . '?tab=password') ?>">
        <span class="st-row-icon gray"><i data-lucide="key-round"></i></span>
        <div class="st-row-body">
          <strong>Password</strong>
          <span>Change your sign-in password</span>
        </div>
        <i data-lucide="chevron-right" class="st-chevron"></i>
      </a>
      <a class="st-row" href="<?= e($profile_base . '?tab=photo') ?>">
        <span class="st-row-icon indigo"><i data-lucide="camera"></i></span>
        <div class="st-row-body">
          <strong>Profile Photo</strong>
          <span><?= $avatar_url ? 'Photo uploaded' : 'Add a photo' ?></span>
        </div>
        <i data-lucide="chevron-right" class="st-chevron"></i>
      </a>
    </div>

    <p class="st-section-label">Member since</p>
    <div class="st-group">
      <div class="st-row">
        <span class="st-row-icon green"><i data-lucide="calendar"></i></span>
        <div class="st-row-body">
          <strong><?= e(date('F Y', strtotime($user['created_at']))) ?></strong>
          <span>Joined Home Help</span>
        </div>
      </div>
    </div>

  <?php else: ?>
    <a class="st-back" href="<?= e($profile_base) ?>"><i data-lucide="chevron-left"></i> Profile</a>
    <header class="st-hero st-hero-sub">
      <h1 class="st-title">
        <?= $active_tab === 'password' ? 'Password' : ($active_tab === 'photo' ? 'Photo' : 'Personal Info') ?>
      </h1>
    </header>

    <?php if ($active_tab === 'info'): ?>
      <div class="st-card">
        <form method="POST" id="profileForm">
          <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>"/>
          <input type="hidden" name="action" value="update_profile"/>
          <div class="st-form-group">
            <label for="name">Full name</label>
            <input type="text" id="name" name="name" value="<?= e($user['name']) ?>" required/>
          </div>
          <div class="st-form-group">
            <label for="email">Email</label>
            <input type="email" id="email" name="email" value="<?= e($user['email']) ?>" required/>
          </div>
          <div class="st-form-group">
            <label for="phone">Phone / WhatsApp</label>
            <input type="tel" id="phone" name="phone" value="<?= e($user['phone'] ?? '') ?>" required/>
          </div>
          <div class="st-form-actions">
            <button type="submit" class="btn btn-navy" id="saveProfileBtn"><i data-lucide="check"></i> <span id="saveProfileText">Save</span></button>
            <a href="<?= e($profile_base) ?>" class="btn btn-outline">Cancel</a>
          </div>
        </form>
      </div>

    <?php elseif ($active_tab === 'password'): ?>
      <div class="st-card">
        <ul class="st-hint-list">
          <li>At least 8 characters</li>
          <li>Must be different from your current password</li>
        </ul>
        <form method="POST" id="passwordForm" autocomplete="off">
          <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>"/>
          <input type="hidden" name="action" value="change_password"/>
          <div class="st-form-group">
            <label for="current_password">Current password</label>
            <div class="st-input-wrap">
              <input class="has-eye" type="password" id="current_password" name="current_password" required/>
              <button type="button" class="st-eye" onclick="toggleEye('current_password', this)" aria-label="Show password"><i data-lucide="eye"></i></button>
            </div>
          </div>
          <div class="st-form-group">
            <label for="new_password">New password</label>
            <div class="st-input-wrap">
              <input class="has-eye" type="password" id="new_password" name="new_password" minlength="8" required oninput="checkStrength(this.value)"/>
              <button type="button" class="st-eye" onclick="toggleEye('new_password', this)" aria-label="Show password"><i data-lucide="eye"></i></button>
            </div>
            <div class="pf-strength" aria-hidden="true">
              <i id="s1"></i><i id="s2"></i><i id="s3"></i><i id="s4"></i>
            </div>
            <span class="pf-strength-text" id="strengthText"></span>
          </div>
          <div class="st-form-group">
            <label for="confirm_password">Confirm new password</label>
            <div class="st-input-wrap">
              <input class="has-eye" type="password" id="confirm_password" name="confirm_password" minlength="8" required/>
              <button type="button" class="st-eye" onclick="toggleEye('confirm_password', this)" aria-label="Show password"><i data-lucide="eye"></i></button>
            </div>
          </div>
          <div class="st-form-actions">
            <button type="submit" class="btn btn-navy" id="savePassBtn"><i data-lucide="refresh-cw"></i> <span id="savePassText">Update password</span></button>
          </div>
        </form>
      </div>

    <?php else: ?>
      <div class="st-card">
        <div class="st-group" style="margin-bottom:14px;box-shadow:none">
          <div class="st-row" style="border-top:0;padding:0 0 12px">
            <span class="st-av" style="width:48px;height:48px;font-size:1.1rem">
              <?php if ($avatar_url): ?>
                <img src="<?= e($avatar_url) ?>" alt="Current photo"/>
              <?php else: ?>
                <?= e($initial) ?>
              <?php endif; ?>
            </span>
            <div class="st-row-body">
              <strong>Current photo</strong>
              <span><?= $avatar_url ? 'Custom photo uploaded' : 'Using initials — add a photo' ?></span>
            </div>
          </div>
        </div>

        <form method="POST" enctype="multipart/form-data" id="photoForm">
          <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>"/>
          <input type="hidden" name="action" value="upload_photo"/>
          <div class="pf-upload" id="uploadArea">
            <input type="file" name="photo" accept="image/*" id="photoInput" onchange="previewPhoto(this)"/>
            <span class="st-row-icon blue" style="margin:0 auto"><i data-lucide="upload"></i></span>
            <strong>Tap to upload</strong>
            <span>JPG, PNG or WebP · max 2MB</span>
          </div>
          <div class="pf-preview" id="photoPreview">
            <img id="previewImg" src="" alt="Preview"/>
            <p id="previewName"></p>
          </div>
          <div class="st-form-actions" style="margin-top:14px">
            <button type="submit" class="btn btn-navy" id="savePhotoBtn" style="display:none">
              <i data-lucide="upload"></i> <span id="savePhotoText">Upload photo</span>
            </button>
            <a href="<?= e($profile_base) ?>" class="btn btn-outline">Cancel</a>
          </div>
        </form>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</div>

<script>
function toggleEye(id, btn){
  var input = document.getElementById(id);
  if (!input) return;
  var show = input.type === 'password';
  input.type = show ? 'text' : 'password';
  btn.innerHTML = show ? '<i data-lucide="eye-off"></i>' : '<i data-lucide="eye"></i>';
  if (window.lucide) lucide.createIcons();
}
function checkStrength(v){
  var segs = [1,2,3,4].map(function(n){ return document.getElementById('s'+n); });
  var txt = document.getElementById('strengthText');
  if (!segs[0] || !txt) return;
  segs.forEach(function(s){ s.className = ''; });
  if (!v) { txt.textContent = ''; return; }
  var sc = 0;
  if (v.length >= 8) sc++;
  if (/[A-Z]/.test(v)) sc++;
  if (/[0-9]/.test(v)) sc++;
  if (/[^A-Za-z0-9]/.test(v)) sc++;
  var cls = ['', 'on-weak', 'on-weak', 'on-fair', 'on-good'];
  var lbl = ['', 'Too short', 'Fair', 'Good', 'Strong'];
  for (var i = 0; i < sc; i++) segs[i].className = cls[sc];
  txt.textContent = sc ? ('Strength: ' + lbl[sc]) : '';
}
function previewPhoto(input){
  if (!input.files || !input.files[0]) return;
  var file = input.files[0];
  var reader = new FileReader();
  reader.onload = function(e){
    document.getElementById('previewImg').src = e.target.result;
    document.getElementById('previewName').textContent = file.name + ' (' + Math.round(file.size/1024) + 'KB)';
    document.getElementById('photoPreview').classList.add('is-on');
    var btn = document.getElementById('savePhotoBtn');
    if (btn) btn.style.display = 'inline-flex';
  };
  reader.readAsDataURL(file);
}
(function(){
  var uploadArea = document.getElementById('uploadArea');
  if (!uploadArea) return;
  uploadArea.addEventListener('dragover', function(e){ e.preventDefault(); uploadArea.classList.add('is-drag'); });
  uploadArea.addEventListener('dragleave', function(){ uploadArea.classList.remove('is-drag'); });
  uploadArea.addEventListener('drop', function(e){
    e.preventDefault(); uploadArea.classList.remove('is-drag');
    var files = e.dataTransfer.files;
    if (files.length) {
      document.getElementById('photoInput').files = files;
      previewPhoto(document.getElementById('photoInput'));
    }
  });
})();
['profileForm','passwordForm','photoForm'].forEach(function(id){
  var form = document.getElementById(id);
  if (!form) return;
  form.addEventListener('submit', function(){
    if (id === 'profileForm') {
      var b = document.getElementById('saveProfileBtn');
      if (b) { b.style.opacity = '.7'; document.getElementById('saveProfileText').textContent = 'Saving…'; }
    } else if (id === 'passwordForm') {
      var b2 = document.getElementById('savePassBtn');
      if (b2) { b2.style.opacity = '.7'; document.getElementById('savePassText').textContent = 'Updating…'; }
    } else {
      var b3 = document.getElementById('savePhotoBtn');
      if (b3) { b3.style.opacity = '.7'; document.getElementById('savePhotoText').textContent = 'Uploading…'; }
    }
  });
});
</script>
<?php include __DIR__ . '/../includes/dash-end.php'; ?>
