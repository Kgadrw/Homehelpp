<?php
/**
 * Floating public chatbot (bottom-right) — iOS Messages style.
 * Include once near end of body on public pages.
 */
if (!defined('BASE_URL')) {
    return;
}
if (!empty($GLOBALS['__hh_chatbot_included'])) {
    return;
}
$GLOBALS['__hh_chatbot_included'] = true;

$hh_chat_base = rtrim(BASE_URL, '/');
$hh_chat_api  = $hh_chat_base . '/chatbot-api';
$hh_chat_csrf = function_exists('generateCSRFToken') ? generateCSRFToken() : '';
$hh_chat_icon = $hh_chat_base . '/Image/icon/chatbot-fab.png';

$hh_chat_faqs = [
    [
        'q' => 'How do I hire someone?',
        'a' => 'Open Find a Worker, browse verified profiles, then book a service from your client account. Registration is free.',
    ],
    [
        'q' => 'How do I apply for a job?',
        'a' => 'Go to Career, create a free job-seeker account, then apply for a role and upload your documents for review.',
    ],
    [
        'q' => 'Is registration free?',
        'a' => 'Yes. Registration is free for households and workers. You only pay for booked domestic services.',
    ],
    [
        'q' => 'How are workers verified?',
        'a' => 'Applicants submit national ID, CV, and references. Our team screens each application before approval.',
    ],
    [
        'q' => 'Talk to the team',
        'a' => 'Sure. Type your question below. We’ll need your name and email so our team can reply.',
    ],
];
?>
<link rel="stylesheet" href="<?= htmlspecialchars($hh_chat_base) ?>/assets/css/chatbot.css?v=8"/>
<div class="hh-chat" id="hhChat" data-api="<?= htmlspecialchars($hh_chat_api) ?>" data-csrf="<?= htmlspecialchars($hh_chat_csrf) ?>">
  <div class="hh-chat-panel" id="hhChatPanel" role="dialog" aria-label="HomeHelp Messages" aria-hidden="true">
    <div class="hh-chat-head">
      <div class="hh-chat-avatar" aria-hidden="true">
        <img src="<?= htmlspecialchars($hh_chat_icon) ?>" alt="" width="36" height="36"/>
      </div>
      <div class="hh-chat-who">
        <strong>HomeHelp Chatbot</strong>
        <span>AI Assistant</span>
      </div>
      <button type="button" class="hh-chat-close" id="hhChatClose" aria-label="Close chat" hidden></button>
    </div>
    <div class="hh-chat-body" id="hhChatBody"></div>
    <div class="hh-chat-composer">
      <div class="hh-chat-input-wrap">
        <textarea id="hhChatInput" rows="1" placeholder="Message" maxlength="2000" aria-label="Message"></textarea>
        <button type="button" class="hh-chat-send" id="hhChatSend" aria-label="Send" disabled>Send</button>
      </div>
    </div>
    <div class="hh-chat-hint">Messages may be emailed to you.</div>
  </div>
  <button type="button" class="hh-chat-fab" id="hhChatFab" aria-expanded="false" aria-controls="hhChatPanel" aria-label="Open chat">
    <img class="hh-chat-fab-img" src="<?= htmlspecialchars($hh_chat_icon) ?>" alt="" width="62" height="62"/>
    <svg class="hh-chat-ico-x" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>
  </button>
</div>
<script>
(function(){
  if (window.HomeHelpChat) return;
  var root = document.getElementById('hhChat');
  if (!root) return;

  var api = root.getAttribute('data-api');
  var csrf = root.getAttribute('data-csrf') || '';
  var panel = document.getElementById('hhChatPanel');
  var body = document.getElementById('hhChatBody');
  var fab = document.getElementById('hhChatFab');
  var closeBtn = document.getElementById('hhChatClose');
  var input = document.getElementById('hhChatInput');
  var sendBtn = document.getElementById('hhChatSend');
  var faqs = <?= json_encode($hh_chat_faqs, JSON_UNESCAPED_UNICODE) ?>;
  var pendingText = '';
  var pollTimer = null;
  var lastId = 0;
  var started = false;
  var dayShown = false;
  var lastFrom = '';

  function storeGet(k){ try { return localStorage.getItem(k) || ''; } catch(e){ return ''; } }
  function storeSet(k,v){ try { localStorage.setItem(k,v); } catch(e){} }
  function getName(){ return storeGet('hh_chat_name'); }
  function getEmail(){ return storeGet('hh_chat_email'); }

  function esc(s){
    return String(s||'').replace(/[&<>"']/g, function(c){
      return ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]);
    });
  }

  function timeLabel(d){
    try {
      var dt = d ? new Date(d) : new Date();
      return dt.toLocaleTimeString([], {hour:'numeric', minute:'2-digit'});
    } catch(e){ return ''; }
  }

  function dayLabel(){
    try {
      return new Date().toLocaleString([], {weekday:'short', hour:'numeric', minute:'2-digit'});
    } catch(e){ return 'Today'; }
  }

  function ensureDay(){
    if (dayShown) return;
    dayShown = true;
    var el = document.createElement('div');
    el.className = 'hh-chat-day';
    el.innerHTML = '<span>'+esc(dayLabel())+'</span>';
    body.appendChild(el);
  }

  function markTail(){
    var msgs = body.querySelectorAll('.hh-chat-msg');
    if (!msgs.length) return;
    msgs.forEach(function(m){ m.classList.remove('is-tail'); });
    var last = msgs[msgs.length - 1];
    if (last) last.classList.add('is-tail');
    // also mark previous group tails
    var prev = null;
    msgs.forEach(function(m){
      if (!prev || !m.classList.contains('is-stack')) {
        if (prev) prev.classList.add('is-tail');
      }
      prev = m;
    });
    if (prev) prev.classList.add('is-tail');
  }

  function addMsg(text, from, at){
    ensureDay();
    var side = from === 'user' ? 'user' : 'bot';
    var wrap = document.createElement('div');
    wrap.className = 'hh-chat-msg is-' + side;
    if (lastFrom === side) wrap.classList.add('is-stack');
    wrap.innerHTML =
      '<div class="hh-chat-bubble-wrap">'+
        '<div class="hh-chat-bubble">'+esc(text)+'</div>'+
        '<div class="hh-chat-time">'+esc(timeLabel(at))+'</div>'+
      '</div>';
    body.appendChild(wrap);
    lastFrom = side;
    markTail();
    body.scrollTop = body.scrollHeight;
  }

  function addChips(){
    var wrap = document.createElement('div');
    wrap.className = 'hh-chat-chips';
    faqs.forEach(function(f){
      var b = document.createElement('button');
      b.type = 'button';
      b.className = 'hh-chat-chip';
      b.textContent = f.q;
      b.addEventListener('click', function(){ handleFaq(f); });
      wrap.appendChild(b);
    });
    body.appendChild(wrap);
    body.scrollTop = body.scrollHeight;
  }

  function track(ev, meta){
    try {
      if (window.HomeHelpAnalytics && window.HomeHelpAnalytics.track) {
        window.HomeHelpAnalytics.track(ev, meta || '');
      }
    } catch(e){}
  }

  function handleFaq(f){
    var chips = body.querySelector('.hh-chat-chips');
    if (chips) chips.remove();
    addMsg(f.q, 'user');
    track('chat_faq', f.q);
    setTimeout(function(){ addMsg(f.a, 'bot'); }, 320);
    if (f.q === 'Talk to the team') {
      pendingText = '';
      input.focus();
    }
  }

  function showContactForm(prefillMsg){
    if (document.getElementById('hhChatContact')) return;
    var card = document.createElement('div');
    card.className = 'hh-chat-form-card';
    card.id = 'hhChatContact';
    card.innerHTML =
      '<p>Leave your name and email so we can reply.</p>'+
      '<label for="hhChatName">Name</label><input id="hhChatName" type="text" autocomplete="name" placeholder="Your name"/>'+
      '<label for="hhChatEmail">Email</label><input id="hhChatEmail" type="email" autocomplete="email" placeholder="name@example.com"/>'+
      '<button type="button" id="hhChatSaveContact">Continue</button>';
    body.appendChild(card);
    body.scrollTop = body.scrollHeight;
    document.getElementById('hhChatSaveContact').addEventListener('click', function(){
      var n = (document.getElementById('hhChatName').value || '').trim();
      var e = (document.getElementById('hhChatEmail').value || '').trim();
      if (n.length < 2) { document.getElementById('hhChatName').focus(); return; }
      if (!/\S+@\S+\.\S+/.test(e)) { document.getElementById('hhChatEmail').focus(); return; }
      storeSet('hh_chat_name', n);
      storeSet('hh_chat_email', e.toLowerCase());
      card.remove();
      addMsg('Thanks, ' + n.split(' ')[0] + '. How can we help?', 'bot');
      if (prefillMsg) sendToServer(prefillMsg);
      startPoll();
    });
  }

  function boot(){
    if (started) return;
    started = true;
    if (getEmail()) {
      loadHistory().then(function(hasHistory){
        if (!hasHistory) {
          addMsg('Hi, I’m the HomeHelp assistant. Pick a question or type your own.', 'bot');
          addChips();
        }
        startPoll();
      });
    } else {
      addMsg('Hi, I’m the HomeHelp assistant. Pick a question or type your own.', 'bot');
      addChips();
    }
  }

  function open(){
    root.classList.add('is-open');
    fab.setAttribute('aria-expanded', 'true');
    panel.setAttribute('aria-hidden', 'false');
    track('chat_open');
    boot();
    setTimeout(function(){ input.focus(); }, 80);
  }
  function close(){
    root.classList.remove('is-open');
    fab.setAttribute('aria-expanded', 'false');
    panel.setAttribute('aria-hidden', 'true');
  }
  function toggle(){ root.classList.contains('is-open') ? close() : open(); }

  function syncSend(){
    var has = !!(input.value || '').trim();
    sendBtn.disabled = !has;
    sendBtn.classList.toggle('is-ready', has);
  }

  function autosize(){
    input.style.height = 'auto';
    input.style.height = Math.min(input.scrollHeight, 100) + 'px';
    syncSend();
  }

  function sendToServer(text){
    var name = getName();
    var email = getEmail();
    if (!name || !email) {
      pendingText = text;
      showContactForm(text);
      return;
    }
    addMsg(text, 'user');
    track('chat_send');
    sendBtn.disabled = true;
    sendBtn.classList.remove('is-ready');
    var fd = new FormData();
    fd.append('action', 'send');
    fd.append('csrf_token', csrf);
    fd.append('name', name);
    fd.append('email', email);
    fd.append('message', text);
    fetch(api, { method:'POST', body:fd, credentials:'same-origin', headers:{'Accept':'application/json'} })
      .then(function(r){ return r.json(); })
      .then(function(j){
        if (j && j.ok) {
          if (j.reply) addMsg(j.reply, 'bot');
          if (j.id) lastId = Math.max(lastId, j.id);
          startPoll();
        } else {
          addMsg((j && j.error) || 'Could not send. Please try again.', 'bot');
        }
      })
      .catch(function(){ addMsg('Network error. Please try again.', 'bot'); })
      .finally(function(){ syncSend(); });
  }

  function submit(){
    var text = (input.value || '').trim();
    if (!text) return;
    input.value = '';
    autosize();
    sendToServer(text);
  }

  function loadHistory(){
    var email = getEmail();
    if (!email) return Promise.resolve(false);
    return fetch(api + '?action=history&email=' + encodeURIComponent(email), { credentials:'same-origin', headers:{'Accept':'application/json'} })
      .then(function(r){ return r.json(); })
      .then(function(j){
        if (!j || !j.ok || !j.messages || !j.messages.length) return false;
        j.messages.forEach(function(m){
          if (m.id) lastId = Math.max(lastId, m.id);
          addMsg(m.text, m.from === 'user' ? 'user' : 'bot', m.at);
        });
        return true;
      })
      .catch(function(){ return false; });
  }

  function startPoll(){
    if (pollTimer) return;
    pollTimer = setInterval(function(){
      if (!root.classList.contains('is-open')) return;
      var email = getEmail();
      if (!email) return;
      fetch(api + '?action=history&email=' + encodeURIComponent(email), { credentials:'same-origin', headers:{'Accept':'application/json'} })
        .then(function(r){ return r.json(); })
        .then(function(j){
          if (!j || !j.ok || !j.messages) return;
          j.messages.forEach(function(m){
            if (!m.id || m.id <= lastId) return;
            lastId = m.id;
            if (m.from === 'bot') addMsg(m.text, 'bot', m.at);
          });
        })
        .catch(function(){});
    }, 12000);
  }

  fab.addEventListener('click', toggle);
  closeBtn.addEventListener('click', close);
  sendBtn.addEventListener('click', submit);
  input.addEventListener('input', autosize);
  input.addEventListener('keydown', function(e){
    if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); submit(); }
  });
  document.addEventListener('keydown', function(e){
    if (e.key === 'Escape' && root.classList.contains('is-open')) close();
  });
  document.addEventListener('pointerdown', function(e){
    if (!root.classList.contains('is-open')) return;
    if (root.contains(e.target)) return;
    close();
  });
  syncSend();

  window.HomeHelpChat = { open: open, close: close };
})();
</script>
