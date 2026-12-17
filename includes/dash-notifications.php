<?php
/**
 * iOS-style notifications list.
 * Expects:
 *   $notifications = array of rows (id, type, message, is_read, created_at)
 *   $notif_count   = unread count (optional, for badge)
 */
$notifications = $notifications ?? [];
$notif_count   = (int)($notif_count ?? 0);
$nt_empty_copy = $nt_empty_copy ?? 'Updates will show up here.';
?>
<section id="notifications" aria-label="Notifications">
  <div class="nt-head">
    <h2>Notifications</h2>
    <?php if ($notif_count > 0): ?>
      <span class="nt-count"><?= $notif_count ?></span>
    <?php endif; ?>
  </div>
  <div class="nt-group">
    <?php if (empty($notifications)): ?>
      <div class="nt-empty">
        <i data-lucide="bell"></i>
        <h4>No notifications</h4>
        <p><?= e($nt_empty_copy) ?></p>
      </div>
    <?php else: ?>
      <?php foreach ($notifications as $n):
        $type = strtolower((string)($n['type'] ?? ''));
        $ico = 'bell'; $tone = 'gray';
        if (str_contains($type, 'approved') || str_contains($type, 'completed')) { $ico = 'circle-check'; $tone = 'green'; }
        elseif (str_contains($type, 'reject') || str_contains($type, 'cancel')) { $ico = 'circle-x'; $tone = 'red'; }
        elseif (str_contains($type, 'review') || str_contains($type, 'pending')) { $ico = 'clock'; $tone = 'amber'; }
        elseif (str_contains($type, 'booking') || str_contains($type, 'submitted')) { $ico = 'calendar-check'; $tone = ''; }
        elseif (str_contains($type, 'application')) { $ico = 'file-text'; $tone = 'violet'; }
        $ts = strtotime($n['created_at'] ?? 'now');
        $day = date('Y-m-d', $ts);
        if ($day === date('Y-m-d')) $when = 'Today · ' . date('H:i', $ts);
        elseif ($day === date('Y-m-d', strtotime('-1 day'))) $when = 'Yesterday · ' . date('H:i', $ts);
        elseif (date('Y', $ts) === date('Y')) $when = date('j M · H:i', $ts);
        else $when = date('j M Y · H:i', $ts);
      ?>
        <div class="nt-row<?= empty($n['is_read']) ? ' is-unread' : '' ?>">
          <span class="nt-ico<?= $tone ? ' ' . $tone : '' ?>"><i data-lucide="<?= e($ico) ?>"></i></span>
          <div class="nt-body">
            <div class="nt-msg"><?= e($n['message'] ?? '') ?></div>
            <div class="nt-time"><?= e($when) ?></div>
          </div>
          <?php if (empty($n['is_read'])): ?><span class="nt-dot" aria-label="Unread"></span><?php endif; ?>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>
</section>
