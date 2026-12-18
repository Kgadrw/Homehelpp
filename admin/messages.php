<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/config.php';

requireRole('admin');

$admin_name = $_SESSION['user_name'];
$admin_id   = (int)($_SESSION['user_id'] ?? 0);

// Ensure contact_messages supports outbound chat replies
function hh_ensure_contact_chat_schema(mysqli $conn): void {
    static $done = false;
    if ($done) return;
    $done = true;
    $cols = [];
    $res = $conn->query("SHOW COLUMNS FROM contact_messages");
    if ($res) {
        while ($row = $res->fetch_assoc()) $cols[strtolower($row['Field'])] = true;
    }
    if (empty($cols['direction'])) {
        @$conn->query("ALTER TABLE contact_messages ADD COLUMN direction ENUM('in','out') NOT NULL DEFAULT 'in' AFTER message");
    }
    if (empty($cols['admin_id'])) {
        @$conn->query("ALTER TABLE contact_messages ADD COLUMN admin_id INT NULL DEFAULT NULL AFTER direction");
    }
}

if ($conn instanceof mysqli) {
    hh_ensure_contact_chat_schema($conn);
}

// ── POST ACTIONS ─────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['msg_action'])) {
    verifyCSRF();
    $msg_id = (int)($_POST['msg_id'] ?? 0);
    $action = $_POST['msg_action'] ?? '';
    $thread = strtolower(trim((string)($_POST['thread'] ?? '')));
    $redir  = BASE_URL . '/admin/messages';
    if ($thread !== '') $redir .= '?thread=' . rawurlencode($thread);

    if ($action === 'read_all') {
        $conn->query("UPDATE contact_messages SET is_read=1 WHERE direction='in' OR direction IS NULL OR direction=''");
        flashSet('success', 'All messages marked as read.');
    } elseif ($action === 'reply') {
        $to_email = trim((string)($_POST['to_email'] ?? ''));
        $to_name  = trim((string)($_POST['to_name'] ?? ''));
        $topic    = trim((string)($_POST['topic'] ?? 'General'));
        $body     = trim((string)($_POST['reply_body'] ?? ''));
        $thread   = strtolower(trim((string)($_POST['thread'] ?? $to_email)));

        if (!filter_var($to_email, FILTER_VALIDATE_EMAIL)) {
            flashSet('error', 'Invalid recipient email.');
        } elseif (strlen($body) < 1) {
            flashSet('error', 'Write a reply before sending.');
        } else {
            require_once __DIR__ . '/../includes/mailer.php';
            $name_parts = preg_split('/\s+/', $to_name !== '' ? $to_name : 'there', 2);
            $first = $name_parts[0] ?? 'there';
            $last  = $name_parts[1] ?? '';
            $subject = 'Re: ' . ($topic !== '' ? $topic : 'Your HomeHelp message');

            $safe_body = nl2br(htmlspecialchars($body, ENT_QUOTES, 'UTF-8'));
            $safe_name = htmlspecialchars($to_name !== '' ? $to_name : $first, ENT_QUOTES, 'UTF-8');
            $html = '<!DOCTYPE html><html><body style="margin:0;padding:0;background:#f2f2f7;font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,sans-serif;">'
                . '<div style="max-width:560px;margin:24px auto;background:#fff;border-radius:16px;overflow:hidden;">'
                . '<div style="padding:22px 24px;background:#007aff;color:#fff;font-size:17px;font-weight:700;">Home Help Rwanda</div>'
                . '<div style="padding:24px;color:#1c1c1e;font-size:15px;line-height:1.55;">'
                . '<p style="margin:0 0 14px;">Hi ' . $safe_name . ',</p>'
                . '<div style="margin:0 0 18px;">' . $safe_body . '</div>'
                . '<p style="margin:0;color:#8e8e93;font-size:13px;">— ' . htmlspecialchars($admin_name, ENT_QUOTES, 'UTF-8') . '<br>Home Help Rwanda</p>'
                . '</div></div></body></html>';

            $sent = sendBookingEmail($to_email, $subject, $html);

            // Record in chat even if SMTP fails (so the admin sees the attempt); mark topic clearly
            $direction = 'out';
            $is_read = 1;
            $ip = $_SERVER['REMOTE_ADDR'] ?? null;
            $store_topic = $topic !== '' ? $topic : 'Reply';
            $stmt = $conn->prepare("
                INSERT INTO contact_messages (first_name, last_name, email, topic, message, direction, admin_id, ip_address, is_read)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            if ($stmt) {
                $stmt->bind_param('ssssssisi', $first, $last, $to_email, $store_topic, $body, $direction, $admin_id, $ip, $is_read);
                $stmt->execute();
            }

            // Mark inbound from this email as read
            $mark = $conn->prepare("UPDATE contact_messages SET is_read=1 WHERE email=? AND (direction='in' OR direction IS NULL OR direction='')");
            if ($mark) {
                $mark->bind_param('s', $to_email);
                $mark->execute();
            }

            if ($sent) {
                flashSet('success', 'Reply sent by email.');
            } else {
                flashSet('error', 'Reply saved in chat, but email failed to send. Check SMTP settings.');
            }
            $redir = BASE_URL . '/admin/messages?thread=' . rawurlencode($thread !== '' ? $thread : strtolower($to_email));
        }
    } elseif ($msg_id) {
        if ($action === 'read') {
            $s = $conn->prepare("UPDATE contact_messages SET is_read=1 WHERE id=?");
            $s->bind_param('i', $msg_id);
            $s->execute();
        } elseif ($action === 'delete') {
            $s = $conn->prepare("DELETE FROM contact_messages WHERE id=?");
            $s->bind_param('i', $msg_id);
            $s->execute();
            flashSet('success', 'Message deleted.');
        }
    }
    redirect($redir);
}

$unread_messages = 0;
$contact_messages = [];
$table_check = $conn->query("SHOW TABLES LIKE 'contact_messages'");
if ($table_check && $table_check->num_rows > 0) {
    $stmt = $conn->query("SELECT COUNT(*) FROM contact_messages WHERE is_read=0 AND (direction='in' OR direction IS NULL OR direction='')");
    $unread_messages = (int)$stmt->fetch_row()[0];

    $stmt = $conn->query("
        SELECT * FROM contact_messages
        ORDER BY created_at DESC
        LIMIT 400
    ");
    $contact_messages = $stmt->fetch_all(MYSQLI_ASSOC);
}

$chat_threads = [];
foreach ($contact_messages as $msg) {
    $key = strtolower(trim($msg['email'] ?? ''));
    if ($key === '') $key = 'msg-' . (int)$msg['id'];
    $direction = ($msg['direction'] ?? 'in') === 'out' ? 'out' : 'in';
    if (!isset($chat_threads[$key])) {
        // Prefer inbound contact name for the thread header
        $chat_threads[$key] = [
            'key' => $key,
            'email' => $msg['email'],
            'name' => trim(($msg['first_name'] ?? '') . ' ' . ($msg['last_name'] ?? '')),
            'initials' => strtoupper(substr($msg['first_name'] ?? '?', 0, 1) . substr($msg['last_name'] ?? '', 0, 1)),
            'topic' => $msg['topic'] ?: 'General',
            'unread' => 0,
            'messages' => [],
        ];
    }
    if ($direction === 'in' && !$msg['is_read']) $chat_threads[$key]['unread']++;
    if ($direction === 'in' && !empty($msg['first_name'])) {
        $chat_threads[$key]['name'] = trim(($msg['first_name'] ?? '') . ' ' . ($msg['last_name'] ?? ''));
        $chat_threads[$key]['initials'] = strtoupper(substr($msg['first_name'], 0, 1) . substr($msg['last_name'] ?? '', 0, 1));
        if (!empty($msg['topic'])) $chat_threads[$key]['topic'] = $msg['topic'];
    }
    $msg['_direction'] = $direction;
    $chat_threads[$key]['messages'][] = $msg;
}
$chat_threads = array_values($chat_threads);

$active_thread = isset($_GET['thread']) ? strtolower(trim((string)$_GET['thread'])) : '';
$active_index = 0;
if ($active_thread !== '') {
    foreach ($chat_threads as $i => $t) {
        if ($t['key'] === $active_thread) { $active_index = $i; break; }
    }
}

$flash = flashGet();
$notif_count = unreadNotifCount();
$badge_messages = $unread_messages;

$page_title   = 'Messages';
$page_heading = 'Messages';
$dash_role    = 'admin';
$dash_page    = 'messages';
$user_name    = $admin_name;
$content_class = 'content content-chat';
include __DIR__ . '/../includes/dash-head.php';
?>
</head>
<body>
<?php include __DIR__ . '/../includes/dash-sidebar.php'; ?>

<form method="POST" id="msgActionForm" style="display:none">
  <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>"/>
  <input type="hidden" name="msg_action" id="msgActionInput" value=""/>
  <input type="hidden" name="msg_id" id="msgIdInput" value=""/>
  <input type="hidden" name="thread" id="msgThreadInput" value=""/>
</form>

<?php if ($flash): ?>
  <div class="flash flash-<?= e($flash['type']) ?>">
    <i data-lucide="<?= $flash['type']==='success' ? 'check-circle-2' : 'alert-triangle' ?>"></i>
    <span><?= e($flash['message']) ?></span>
  </div>
<?php endif; ?>

<section class="chat-panel chat-page" id="messages-section">
  <?php if (empty($chat_threads)): ?>
    <header class="page-head">
      <div>
        <h1>Messages</h1>
      </div>
    </header>
    <div class="inbox-empty">
      <i data-lucide="message-circle"></i>
      <h4>No conversations yet</h4>
      <p>Messages from the homepage contact form will appear here as chats.</p>
    </div>
  <?php else: ?>
    <div class="chat-shell chat-shell-page">
      <aside class="chat-list chat-list-sidebar" id="chatList" role="list">
        <div class="chat-list-tools">
          <div class="chat-list-filters" role="tablist" aria-label="Message filters">
            <button type="button" class="chat-filter is-active" data-filter="all" role="tab" aria-selected="true">All</button>
            <button type="button" class="chat-filter" data-filter="unread" role="tab" aria-selected="false">
              Unread<?php if ($unread_messages > 0): ?> <span class="chat-filter-count"><?= (int)$unread_messages ?></span><?php endif; ?>
            </button>
          </div>
          <div class="chat-list-more" id="chatListMore">
            <button type="button" class="chat-more-btn" id="chatMoreBtn" aria-label="More options" aria-haspopup="menu" aria-expanded="false">
              <i data-lucide="ellipsis"></i>
            </button>
            <div class="chat-more-menu" id="chatMoreMenu" role="menu" hidden>
              <?php if ($unread_messages > 0): ?>
                <form method="POST" role="none">
                  <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>"/>
                  <input type="hidden" name="msg_action" value="read_all"/>
                  <input type="hidden" name="msg_id" value="0"/>
                  <button type="submit" class="chat-more-item" role="menuitem">
                    <i data-lucide="check-check"></i> Mark all as read
                  </button>
                </form>
              <?php else: ?>
                <button type="button" class="chat-more-item is-disabled" role="menuitem" disabled>
                  <i data-lucide="check-check"></i> Mark all as read
                </button>
              <?php endif; ?>
            </div>
          </div>
        </div>
        <div class="chat-list-group" id="chatListScroll">
        <?php foreach ($chat_threads as $i => $thread):
          $last = $thread['messages'][0];
          $lastDir = ($last['_direction'] ?? 'in');
          $rawPreview = $last['message'];
          $preview = ($lastDir === 'out' ? 'You: ' : '') . (strlen($rawPreview) > 52 ? substr($rawPreview, 0, 52) . '…' : $rawPreview);
          $when = strtotime($last['created_at']);
          $time_label = date('Y-m-d') === date('Y-m-d', $when) ? date('H:i', $when) : date('d M', $when);
        ?>
          <button type="button"
            class="chat-list-item<?= $i === $active_index ? ' is-active' : '' ?><?= $thread['unread'] ? ' is-unread' : '' ?>"
            data-chat-index="<?= $i ?>"
            data-chat-key="<?= e($thread['key']) ?>"
            data-unread="<?= $thread['unread'] > 0 ? '1' : '0' ?>"
            role="listitem">
            <div class="chat-av"><?= e($thread['initials'] ?: '?') ?></div>
            <div class="chat-list-meta">
              <div class="chat-list-top">
                <span class="chat-list-name"><?= e($thread['name'] ?: 'Unknown') ?></span>
                <span class="chat-list-time"><?= e($time_label) ?></span>
              </div>
              <div class="chat-list-preview"><?= e($preview) ?></div>
            </div>
            <?php if ($thread['unread'] > 0): ?>
              <span class="chat-unread-dot" aria-label="<?= (int)$thread['unread'] ?> unread"></span>
            <?php endif; ?>
            <i data-lucide="chevron-right" class="chat-list-chevron" aria-hidden="true"></i>
          </button>
        <?php endforeach; ?>
        <p class="chat-list-empty-filter" id="chatListEmptyFilter" hidden>No unread conversations</p>
        </div>
      </aside>

      <div class="chat-thread" id="chatThread">
        <header class="chat-thread-head">
          <div class="chat-av" id="chatHeadAv">—</div>
          <div class="chat-thread-who">
            <strong id="chatHeadName">—</strong>
            <a id="chatHeadEmail" href="#">—</a>
          </div>
        </header>
        <div class="chat-bubbles" id="chatBubbles"></div>
        <form class="chat-composer" id="chatComposer" method="POST" autocomplete="off">
          <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>"/>
          <input type="hidden" name="msg_action" value="reply"/>
          <input type="hidden" name="thread" id="composerThread" value=""/>
          <input type="hidden" name="to_email" id="composerEmail" value=""/>
          <input type="hidden" name="to_name" id="composerName" value=""/>
          <input type="hidden" name="topic" id="composerTopic" value="General"/>
          <div class="chat-composer-box">
            <textarea name="reply_body" id="composerBody" rows="1" placeholder="Reply" required></textarea>
            <button type="submit" class="chat-send" id="composerSend" aria-label="Send reply">Send</button>
          </div>
        </form>
      </div>
    </div>
  <?php endif; ?>
</section>

<script>
(function(){
  var threads = <?= json_encode(array_map(function($t){
    return [
      'key' => $t['key'],
      'name' => $t['name'],
      'email' => $t['email'],
      'initials' => $t['initials'],
      'topic' => $t['topic'] ?? 'General',
      'unread' => (int)$t['unread'],
      'messages' => array_map(function($m){
        $dir = ($m['_direction'] ?? (($m['direction'] ?? 'in') === 'out' ? 'out' : 'in'));
        return [
          'id' => (int)$m['id'],
          'topic' => $m['topic'] ?: 'General',
          'message' => $m['message'],
          'unread' => $dir === 'in' && !(bool)$m['is_read'],
          'direction' => $dir,
          'day' => date('l, d M Y', strtotime($m['created_at'])),
          'time' => date('H:i', strtotime($m['created_at'])),
        ];
      }, array_reverse($t['messages'])),
    ];
  }, $chat_threads), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;

  if (!threads.length) return;

  var list = document.getElementById('chatList');
  var bubbles = document.getElementById('chatBubbles');
  var headAv = document.getElementById('chatHeadAv');
  var headName = document.getElementById('chatHeadName');
  var headEmail = document.getElementById('chatHeadEmail');
  var composerThread = document.getElementById('composerThread');
  var composerEmail = document.getElementById('composerEmail');
  var composerName = document.getElementById('composerName');
  var composerTopic = document.getElementById('composerTopic');
  var composerBody = document.getElementById('composerBody');
  var startIndex = <?= (int)$active_index ?>;

  function msgAction(action, id){
    var active = list.querySelector('.chat-list-item.is-active');
    document.getElementById('msgActionInput').value = action;
    document.getElementById('msgIdInput').value = id;
    document.getElementById('msgThreadInput').value = active ? (active.dataset.chatKey || '') : '';
    document.getElementById('msgActionForm').submit();
  }
  window.msgAction = msgAction;

  function escapeHtml(s){
    return String(s == null ? '' : s)
      .replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;')
      .replace(/"/g,'&quot;').replace(/'/g,'&#39;');
  }

  function autosize(){
    if (!composerBody) return;
    composerBody.style.height = 'auto';
    composerBody.style.height = Math.min(120, Math.max(36, composerBody.scrollHeight)) + 'px';
  }

  function openThread(index){
    var t = threads[index];
    if (!t) return;
    list.querySelectorAll('.chat-list-item').forEach(function(el){
      el.classList.toggle('is-active', Number(el.dataset.chatIndex) === index);
    });
    try {
      var url = new URL(window.location.href);
      url.searchParams.set('thread', t.key);
      history.replaceState(null, '', url.toString());
    } catch (e) {}

    headAv.textContent = t.initials || '?';
    headName.textContent = t.name || 'Unknown';
    headEmail.textContent = t.email || '—';
    headEmail.href = t.email ? ('mailto:' + t.email) : '#';

    composerThread.value = t.key || '';
    composerEmail.value = t.email || '';
    composerName.value = t.name || '';
    composerTopic.value = t.topic || 'General';

    var html = '';
    var lastDay = '';
    t.messages.forEach(function(m){
      if (m.day !== lastDay) {
        html += '<div class="chat-day"><span>' + m.day + '</span></div>';
        lastDay = m.day;
      }
      var outbound = m.direction === 'out';
      html += '<div class="chat-row' + (outbound ? ' is-out' : '') + (m.unread ? ' is-unread' : '') + '" data-msg-id="' + m.id + '">' +
        (outbound ? '' : '<div class="chat-av">' + (t.initials || '?') + '</div>') +
        '<div class="chat-bubble-wrap">' +
          '<div class="chat-bubble-meta">' +
            (outbound ? '<span class="chat-topic">You</span>' : '<span class="chat-topic">' + escapeHtml(m.topic) + '</span>') +
            '<span>' + escapeHtml(m.time) + '</span>' +
          '</div>' +
          '<div class="chat-bubble">' + escapeHtml(m.message).replace(/\n/g,'<br>') + '</div>' +
          (outbound ? '' : (
            '<div class="chat-bubble-actions" role="group" aria-label="Message actions">' +
              (m.unread ? '<button type="button" class="ios-msg-btn act-approve" data-read="' + m.id + '"><i data-lucide="check"></i> Read</button>' : '') +
              '<button type="button" class="ios-msg-btn act-delete" data-del="' + m.id + '"><i data-lucide="trash-2"></i> Delete</button>' +
            '</div>'
          )) +
        '</div>' +
      '</div>';
    });
    bubbles.innerHTML = html;
    bubbles.scrollTop = bubbles.scrollHeight;
    if (window.lucide) lucide.createIcons();
    if (composerBody) { composerBody.focus(); autosize(); }
  }

  list.addEventListener('click', function(e){
    if (e.target.closest('.chat-list-tools')) return;
    var btn = e.target.closest('.chat-list-item');
    if (!btn) return;
    openThread(Number(btn.dataset.chatIndex));
  });

  // Filters: All / Unread
  var emptyFilter = document.getElementById('chatListEmptyFilter');
  list.querySelectorAll('.chat-filter').forEach(function(tab){
    tab.addEventListener('click', function(){
      var filter = tab.dataset.filter || 'all';
      list.querySelectorAll('.chat-filter').forEach(function(t){
        var on = t === tab;
        t.classList.toggle('is-active', on);
        t.setAttribute('aria-selected', on ? 'true' : 'false');
      });
      var visible = 0;
      list.querySelectorAll('.chat-list-item').forEach(function(el){
        var show = filter === 'all' || el.dataset.unread === '1';
        el.hidden = !show;
        if (show) visible++;
      });
      if (emptyFilter) emptyFilter.hidden = filter !== 'unread' || visible > 0;
    });
  });

  // ⋮ menu
  var moreBtn = document.getElementById('chatMoreBtn');
  var moreMenu = document.getElementById('chatMoreMenu');
  var moreWrap = document.getElementById('chatListMore');
  function closeMore(){
    if (!moreMenu || !moreBtn) return;
    moreMenu.hidden = true;
    moreBtn.setAttribute('aria-expanded', 'false');
  }
  if (moreBtn && moreMenu) {
    moreBtn.addEventListener('click', function(e){
      e.stopPropagation();
      var open = moreMenu.hidden;
      moreMenu.hidden = !open;
      moreBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    document.addEventListener('click', function(e){
      if (moreWrap && !moreWrap.contains(e.target)) closeMore();
    });
    document.addEventListener('keydown', function(e){
      if (e.key === 'Escape') closeMore();
    });
  }

  bubbles.addEventListener('click', function(e){
    var readBtn = e.target.closest('[data-read]');
    if (readBtn) { msgAction('read', Number(readBtn.getAttribute('data-read'))); return; }
    var delBtn = e.target.closest('[data-del]');
    if (delBtn && confirm('Delete this message?')) msgAction('delete', Number(delBtn.getAttribute('data-del')));
  });

  if (composerBody) {
    composerBody.addEventListener('input', autosize);
    composerBody.addEventListener('keydown', function(e){
      if (e.key === 'Enter' && !e.shiftKey) {
        e.preventDefault();
        if (composerBody.value.trim()) document.getElementById('chatComposer').requestSubmit();
      }
    });
  }

  openThread(startIndex);
})();
</script>
<?php include __DIR__ . '/../includes/dash-end.php'; ?>
