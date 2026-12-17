<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/config.php';

requireLogin();

$role = $_SESSION['user_role'] ?? '';
if (!in_array($role, ['admin', 'agent', 'client', 'provider'], true)) {
    redirect(BASE_URL . '/login');
}

$user_id   = (int)$_SESSION['user_id'];
$user_name = $_SESSION['user_name'] ?? 'User';
$error     = '';
$success   = '';
$active_tab = sanitize($_GET['tab'] ?? 'hub');
if (!in_array($active_tab, ['hub', 'account', 'password'], true)) {
    $active_tab = 'hub';
}

$stmt = $conn->prepare("SELECT id, name, email, phone, password, role, status, created_at FROM users WHERE id = ? LIMIT 1");
$stmt->bind_param('i', $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

if (!$user) {
    redirect(BASE_URL . '/logout');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCSRF();
    $action = $_POST['action'] ?? '';

    if ($action === 'update_account') {
        $active_tab = 'account';
        $name  = sanitize($_POST['name']  ?? '');
        $phone = sanitize($_POST['phone'] ?? '');
        $email = sanitize($_POST['email'] ?? '');

        if (!$name || !$phone || !$email) {
            $error = 'Please fill in all required fields.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
        } else {
            $chk = $conn->prepare("SELECT id FROM users WHERE email = ? AND id != ? LIMIT 1");
            $chk->bind_param('si', $email, $user_id);
            $chk->execute();
            if ($chk->get_result()->num_rows > 0) {
                $error = 'This email is already used by another account.';
            } else {
                $upd = $conn->prepare("UPDATE users SET name = ?, email = ?, phone = ? WHERE id = ?");
                $upd->bind_param('sssi', $name, $email, $phone, $user_id);
                if ($upd->execute()) {
                    $_SESSION['user_name'] = $name;
                    $user_name = $name;
                    $user['name']  = $name;
                    $user['email'] = $email;
                    $user['phone'] = $phone;
                    $success = 'Account details updated successfully.';
                } else {
                    $error = 'Could not update account. Please try again.';
                }
            }
        }
    } elseif ($action === 'change_password') {
        $active_tab = 'password';
        $current = $_POST['current_password'] ?? '';
        $new     = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        if (!$current || !$new || !$confirm) {
            $error = 'Please fill in all password fields.';
        } elseif (!password_verify($current, $user['password'])) {
            $error = 'Current password is incorrect.';
        } elseif (strlen($new) < 8) {
            $error = 'New password must be at least 8 characters.';
        } elseif ($new !== $confirm) {
            $error = 'New passwords do not match.';
        } elseif (password_verify($new, $user['password'])) {
            $error = 'New password must be different from your current password.';
        } else {
            $hashed = password_hash($new, PASSWORD_BCRYPT);
            $upd = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
            $upd->bind_param('si', $hashed, $user_id);
            if ($upd->execute()) {
                $user['password'] = $hashed;
                $success = 'Password reset successfully. Use your new password next time you sign in.';
            } else {
                $error = 'Could not reset password. Please try again.';
            }
        }
    }
}

$role_labels = [
    'admin'    => 'Admin',
    'agent'    => 'Team Member',
    'client'   => 'Client',
    'provider' => 'Job Seeker',
];
$dash_homes = [
    'admin'    => '/admin',
    'agent'    => '/agent',
    'client'   => '/dashboard',
    'provider' => '/provider-dashboard',
];

$team_count = 0;
$svc_count  = 0;
if ($role === 'admin') {
    $team_count = (int)$conn->query("SELECT COUNT(*) FROM users WHERE role='agent'")->fetch_row()[0];
    $svc_count  = (int)$conn->query("SELECT COUNT(*) FROM services")->fetch_row()[0];
}

$page_title   = 'Settings';
$page_heading = 'Settings';
$dash_role    = $role;
$dash_page    = 'settings';
include __DIR__ . '/includes/dash-head.php';
?>
</head>
<body>
<?php include __DIR__ . '/includes/dash-sidebar.php'; ?>

<div class="st-page">
  <?php if ($error): ?>
    <div class="flash flash-error"><i data-lucide="alert-triangle"></i><span><?= e($error) ?></span></div>
  <?php endif; ?>
  <?php if ($success): ?>
    <div class="flash flash-success"><i data-lucide="check-circle-2"></i><span><?= e($success) ?></span></div>
  <?php endif; ?>

  <?php if ($active_tab === 'hub'): ?>
    <header class="st-hero">
      <h1 class="st-title">Settings</h1>
    </header>

    <div class="st-profile">
      <div class="st-av"><?= e(strtoupper(substr($user['name'], 0, 1))) ?></div>
      <div class="st-profile-text">
        <strong><?= e($user['name']) ?></strong>
        <span><?= e($role_labels[$role] ?? ucfirst($role)) ?></span>
        <em><?= e($user['email']) ?></em>
      </div>
    </div>

    <p class="st-section-label">Account</p>
    <div class="st-group">
      <a class="st-row" href="<?= e(BASE_URL . '/settings?tab=account') ?>">
        <span class="st-row-icon blue"><i data-lucide="user-cog"></i></span>
        <div class="st-row-body">
          <strong>Account</strong>
          <span>Name, email and phone</span>
        </div>
        <i data-lucide="chevron-right" class="st-chevron"></i>
      </a>
      <a class="st-row" href="<?= e(BASE_URL . '/settings?tab=password') ?>">
        <span class="st-row-icon gray"><i data-lucide="key-round"></i></span>
        <div class="st-row-body">
          <strong>Password</strong>
          <span>Change your sign-in password</span>
        </div>
        <i data-lucide="chevron-right" class="st-chevron"></i>
      </a>
    </div>

    <?php if ($role === 'admin'): ?>
      <p class="st-section-label">Business</p>
      <div class="st-group">
        <a class="st-row" href="<?= e(BASE_URL . '/admin/team') ?>">
          <span class="st-row-icon indigo"><i data-lucide="shield"></i></span>
          <div class="st-row-body">
            <strong>Team</strong>
            <span>Members who review bookings</span>
          </div>
          <em class="st-row-value"><?= (int)$team_count ?></em>
          <i data-lucide="chevron-right" class="st-chevron"></i>
        </a>
        <a class="st-row" href="<?= e(BASE_URL . '/admin/services') ?>">
          <span class="st-row-icon green"><i data-lucide="layers"></i></span>
          <div class="st-row-body">
            <strong>Services</strong>
            <span>What clients can book</span>
          </div>
          <em class="st-row-value"><?= (int)$svc_count ?></em>
          <i data-lucide="chevron-right" class="st-chevron"></i>
        </a>
      </div>
    <?php endif; ?>

  <?php else: ?>
    <a class="st-back" href="<?= e(BASE_URL . '/settings') ?>"><i data-lucide="chevron-left"></i> Settings</a>
    <header class="st-hero st-hero-sub">
      <h1 class="st-title"><?= $active_tab === 'password' ? 'Password' : 'Account' ?></h1>
    </header>

    <?php if ($active_tab === 'account'): ?>
      <div class="st-card">
        <form method="POST">
          <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>"/>
          <input type="hidden" name="action" value="update_account"/>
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
            <button type="submit" class="btn btn-navy"><i data-lucide="check"></i> Save</button>
            <a href="<?= e(BASE_URL . '/settings') ?>" class="btn btn-outline">Cancel</a>
          </div>
        </form>
      </div>
    <?php else: ?>
      <div class="st-card">
        <ul class="st-hint-list">
          <li>At least 8 characters</li>
          <li>Must be different from your current password</li>
        </ul>
        <form method="POST" autocomplete="off">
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
              <input class="has-eye" type="password" id="new_password" name="new_password" minlength="8" required/>
              <button type="button" class="st-eye" onclick="toggleEye('new_password', this)" aria-label="Show password"><i data-lucide="eye"></i></button>
            </div>
          </div>
          <div class="st-form-group">
            <label for="confirm_password">Confirm new password</label>
            <div class="st-input-wrap">
              <input class="has-eye" type="password" id="confirm_password" name="confirm_password" minlength="8" required/>
              <button type="button" class="st-eye" onclick="toggleEye('confirm_password', this)" aria-label="Show password"><i data-lucide="eye"></i></button>
            </div>
          </div>
          <div class="st-form-actions">
            <button type="submit" class="btn btn-navy"><i data-lucide="refresh-cw"></i> Reset password</button>
          </div>
        </form>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</div>

<script>
function toggleEye(id, btn){
  var input = document.getElementById(id);
  var show = input.type === 'password';
  input.type = show ? 'text' : 'password';
  btn.innerHTML = show ? '<i data-lucide="eye-off"></i>' : '<i data-lucide="eye"></i>';
  if (window.lucide) lucide.createIcons();
}
</script>
<?php include __DIR__ . '/includes/dash-end.php'; ?>
