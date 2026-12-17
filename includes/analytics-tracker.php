<?php
/**
 * First-party analytics: consent banner + lightweight tracker.
 * Include once near end of body on public pages.
 */
if (!defined('BASE_URL')) {
    return;
}
if (!empty($GLOBALS['__hh_analytics_included'])) {
    return;
}
$GLOBALS['__hh_analytics_included'] = true;

$hh_an_base = rtrim(BASE_URL, '/');
$hh_an_api  = $hh_an_base . '/analytics-api';
$hh_an_csrf = function_exists('generateCSRFToken') ? generateCSRFToken() : '';
?>
<style>
.hh-consent{
  position:fixed;z-index:10060;left:50%;bottom:20px;
  transform:translateX(-50%);
  width:min(420px,calc(100vw - 32px));
  font-family:-apple-system,BlinkMacSystemFont,"SF Pro Text","Segoe UI",Helvetica,Arial,sans-serif;
  -webkit-font-smoothing:antialiased;
  background:rgba(255,255,255,.92);
  -webkit-backdrop-filter:saturate(180%) blur(20px);
  backdrop-filter:saturate(180%) blur(20px);
  border-radius:18px;padding:16px 16px 14px;
  box-shadow:0 12px 40px rgba(0,0,0,.16),0 0 0 .5px rgba(0,0,0,.08);
  color:#1d1d1f;display:none;
}
.hh-consent.is-show{display:block;animation:hhConsentIn .35s cubic-bezier(.22,1,.36,1) both}
@keyframes hhConsentIn{
  from{opacity:0;transform:translateX(-50%) translateY(12px)}
  to{opacity:1;transform:translateX(-50%) translateY(0)}
}
.hh-consent p{margin:0 0 12px;font-size:13px;line-height:1.4;color:#636366;letter-spacing:-.01em}
.hh-consent a{color:#007aff;text-decoration:none}
.hh-consent a:hover{text-decoration:underline}
.hh-consent-actions{display:flex;gap:8px;flex-wrap:wrap}
.hh-consent-actions button{
  border:0;cursor:pointer;border-radius:980px;padding:9px 14px;
  font:inherit;font-size:13px;font-weight:600;letter-spacing:-.01em;
}
.hh-consent-accept{background:#007aff;color:#fff}
.hh-consent-accept:active{opacity:.88}
.hh-consent-decline{background:rgba(120,120,128,.16);color:#636366}
.hh-consent-decline:active{opacity:.85}
@media(max-width:480px){
  .hh-consent{bottom:12px;width:calc(100vw - 24px)}
}
</style>
<div class="hh-consent" id="hhConsent" role="dialog" aria-label="Cookie preferences" aria-live="polite" hidden>
  <p>We use cookies to keep you signed in and, with your OK, first-party analytics to understand how HomeHelp is used. No ads. No Google Analytics. <a href="<?= htmlspecialchars($hh_an_base) ?>/privacy#cookies">Privacy</a></p>
  <div class="hh-consent-actions">
    <button type="button" class="hh-consent-accept" id="hhConsentAccept">Allow analytics</button>
    <button type="button" class="hh-consent-decline" id="hhConsentDecline">Essential only</button>
  </div>
</div>
<script>
(function(){
  if (window.HomeHelpAnalytics) return;

  var API = <?= json_encode($hh_an_api) ?>;
  var CSRF = <?= json_encode($hh_an_csrf) ?>;
  var CONSENT_KEY = 'hh_consent';
  var VID_KEY = 'hh_vid';
  var banner = document.getElementById('hhConsent');

  function cookieGet(name){
    var m = document.cookie.match(new RegExp('(?:^|; )' + name.replace(/([.$?*|{}()[\]\\/+^])/g,'\\$1') + '=([^;]*)'));
    return m ? decodeURIComponent(m[1]) : '';
  }
  function cookieSet(name, value, days){
    var max = days ? (';Max-Age=' + (days * 86400)) : '';
    var secure = location.protocol === 'https:' ? '; Secure' : '';
    document.cookie = name + '=' + encodeURIComponent(value) + '; Path=/; SameSite=Lax' + secure + (max ? '; ' + max : '');
  }
  function uuid(){
    if (crypto && crypto.randomUUID) return crypto.randomUUID();
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function(c){
      var r = Math.random() * 16 | 0, v = c === 'x' ? r : (r & 0x3 | 0x8);
      return v.toString(16);
    });
  }
  function getConsent(){ return cookieGet(CONSENT_KEY) || localStorage.getItem(CONSENT_KEY) || ''; }
  function setConsent(v){
    cookieSet(CONSENT_KEY, v, 365);
    try { localStorage.setItem(CONSENT_KEY, v); } catch(e){}
  }
  function getVisitor(){
    var id = cookieGet(VID_KEY) || localStorage.getItem(VID_KEY) || '';
    if (!id) {
      id = uuid();
      cookieSet(VID_KEY, id, 365);
      try { localStorage.setItem(VID_KEY, id); } catch(e){}
    } else {
      cookieSet(VID_KEY, id, 365);
    }
    return id;
  }

  function send(event, meta){
    if (getConsent() !== 'analytics') return;
    var payload = {
      action: 'event',
      csrf_token: CSRF,
      visitor_id: getVisitor(),
      event: event || 'pageview',
      path: location.pathname + location.search,
      referrer: document.referrer || '',
      meta: meta || ''
    };
    var body = JSON.stringify(payload);
    try {
      if (navigator.sendBeacon) {
        var blob = new Blob([body], {type:'application/json'});
        navigator.sendBeacon(API + '?action=event', blob);
        return;
      }
    } catch(e){}
    fetch(API + '?action=event', {
      method:'POST',
      credentials:'same-origin',
      headers:{'Content-Type':'application/json','Accept':'application/json'},
      body: body,
      keepalive: true
    }).catch(function(){});
  }

  function showBanner(){
    if (!banner) return;
    banner.hidden = false;
    banner.classList.add('is-show');
  }
  function hideBanner(){
    if (!banner) return;
    banner.classList.remove('is-show');
    banner.hidden = true;
  }

  function enableTracking(){
    setConsent('analytics');
    getVisitor();
    hideBanner();
    send('pageview');
  }
  function declineTracking(){
    setConsent('essential');
    hideBanner();
  }

  var consent = getConsent();
  if (!consent) {
    setTimeout(showBanner, 600);
  } else if (consent === 'analytics') {
    send('pageview');
  }

  var accept = document.getElementById('hhConsentAccept');
  var decline = document.getElementById('hhConsentDecline');
  if (accept) accept.addEventListener('click', enableTracking);
  if (decline) decline.addEventListener('click', declineTracking);

  // Key UI actions
  document.addEventListener('click', function(e){
    var t = e.target.closest('[data-open-login],[data-open-register],[data-open-worker-login],[data-open-worker-register],[data-open-admin-login],[data-open-staff-login],[data-open-book],[data-book-wizard],[data-hh-book],[data-hh-track]');
    if (!t) return;
    if (t.hasAttribute('data-open-login') || t.hasAttribute('data-open-worker-login') || t.hasAttribute('data-open-admin-login') || t.hasAttribute('data-open-staff-login')) {
      send('login_open', t.hasAttribute('data-open-admin-login') ? 'admin' : (t.hasAttribute('data-open-staff-login') ? 'staff' : (t.hasAttribute('data-open-worker-login') ? 'worker' : 'client')));
    } else if (t.hasAttribute('data-open-register') || t.hasAttribute('data-open-worker-register')) {
      send('register_open', t.hasAttribute('data-open-worker-register') ? 'worker' : 'client');
    } else if (t.hasAttribute('data-open-book') || t.hasAttribute('data-book-wizard') || t.hasAttribute('data-hh-book') || t.getAttribute('data-hh-track') === 'book_open') {
      send('book_open');
    } else if (t.getAttribute('data-hh-track')) {
      send(t.getAttribute('data-hh-track'), t.getAttribute('data-hh-meta') || '');
    }
  }, true);

  window.HomeHelpAnalytics = {
    track: send,
    allow: enableTracking,
    decline: declineTracking,
    hasConsent: function(){ return getConsent() === 'analytics'; }
  };
})();
</script>
