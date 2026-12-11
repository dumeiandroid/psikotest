/* =====================================================================
   auth.js — Login bersama + nama tabel dinamis
   Pasang di setiap halaman:  <script src="auth.js"></script>  (di <head>)

   - Login memakai tabel `admins` (x_01 = username, x_02 = password),
     sama persis dengan simple.html (Create Token).
   - Kunci sesi sama dengan simple.html (ct_user / ct_remember), jadi
     login di satu halaman otomatis berlaku di halaman lain.
       * "Ingat saya" dicentang  -> localStorage   (tetap login)
       * tidak dicentang         -> sessionStorage (sampai tab ditutup)
   - Nama tabel data (default nilai1_json) disimpan di localStorage dan
     dipakai bersama oleh semua halaman. Ambil dengan LidanAuth.getTable().
   ===================================================================== */
(function () {
  'use strict';

  /* ── KONFIGURASI ─────────────────────────────────────────────── */
  var SERVERS = [
    { label: 'Lidan',     domain: 'lidan-co-id.pages.dev' },
    { label: 'Tabi',      domain: 'tabi.my.id'            },
    { label: 'Mobeli',    domain: 'mobeli.my.id'          },
    { label: 'TalentMap', domain: 'talentmap.my.id'       }
  ];
  var API_PATH      = '/api/contacts_filter_dinamis7';
  var AUTH_KEY      = 'admin';
  var TABLE_ADMINS  = 'admins';
  var DEFAULT_TABLE = 'nilai1_json';

  var K_USER = 'ct_user', K_REM = 'ct_remember';       // sama dengan simple.html
  var K_TABLE = 'lidan_table', K_HIST = 'lidan_table_hist', K_SRV = 'lidan_auth_srv';

  /* ── STORAGE AMAN ────────────────────────────────────────────── */
  function lsGet(k)    { try { return localStorage.getItem(k); } catch (e) { return null; } }
  function lsSet(k, v) { try { localStorage.setItem(k, v); } catch (e) {} }
  function lsDel(k)    { try { localStorage.removeItem(k); } catch (e) {} }
  function ssGet(k)    { try { return sessionStorage.getItem(k); } catch (e) { return null; } }
  function ssSet(k, v) { try { sessionStorage.setItem(k, v); } catch (e) {} }
  function ssDel(k)    { try { sessionStorage.removeItem(k); } catch (e) {} }

  /* ── SESI ────────────────────────────────────────────────────── */
  function getUser() { return lsGet(K_USER) || ssGet(K_USER) || null; }
  function saveSession(user, remember) {
    clearSession();
    if (remember) { lsSet(K_USER, user); lsSet(K_REM, '1'); }
    else          { ssSet(K_USER, user); }
  }
  function clearSession() { lsDel(K_USER); lsDel(K_REM); ssDel(K_USER); }

  // Sembunyikan isi halaman secepat mungkin bila belum login (tanpa kedip)
  var authed = !!getUser();
  if (!authed) document.documentElement.classList.add('la-pending');

  /* ── TABEL DINAMIS ───────────────────────────────────────────── */
  function cleanTable(v) { return String(v || '').replace(/[^A-Za-z0-9_]/g, ''); }
  function getTable() {
    var el = document.getElementById('inputTable');
    var v = cleanTable(el ? el.value : '') || cleanTable(lsGet(K_TABLE)) || DEFAULT_TABLE;
    return v;
  }
  function getHist() {
    try { var a = JSON.parse(lsGet(K_HIST) || '[]'); return Array.isArray(a) ? a : []; }
    catch (e) { return []; }
  }
  function setTable(v) {
    v = cleanTable(v) || DEFAULT_TABLE;
    lsSet(K_TABLE, v);
    var h = getHist().filter(function (x) { return x !== v && x !== DEFAULT_TABLE; });
    if (v !== DEFAULT_TABLE) h.unshift(v);
    lsSet(K_HIST, JSON.stringify(h.slice(0, 10)));
    return v;
  }

  /* ── CSS (semua di-scope dengan prefix la-) ──────────────────── */
  var CSS = [
    'html.la-pending body{visibility:hidden!important}',
    '#laOverlay{visibility:visible;position:fixed;inset:0;z-index:2147483000;display:flex;align-items:center;justify-content:center;',
    'padding:20px;background:linear-gradient(135deg,#0f2a4a 0%,#1a6ab5 100%);font-family:"Segoe UI",system-ui,-apple-system,Roboto,sans-serif}',
    '#laOverlay *{box-sizing:border-box;margin:0;padding:0;font-family:inherit}',
    '#laOverlay .la-card{background:#fff;border-radius:16px;box-shadow:0 20px 60px rgba(0,0,0,.35);width:100%;max-width:390px;padding:34px 30px 28px}',
    '#laOverlay .la-logo{width:52px;height:52px;border-radius:14px;background:#1a6ab5;color:#fff;display:flex;align-items:center;justify-content:center;font-size:24px;margin:0 auto 14px}',
    '#laOverlay h1{font-size:20px;font-weight:800;color:#0d2a4a;text-align:center;margin-bottom:4px}',
    '#laOverlay .la-sub{font-size:12.5px;color:#64748b;text-align:center;margin-bottom:22px}',
    '#laOverlay .la-grp{margin-bottom:14px}',
    '#laOverlay label.la-lbl{display:block;font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase;letter-spacing:.05em;margin-bottom:6px}',
    '#laOverlay input.la-in{width:100%;padding:11px 13px;border:2px solid #e2e8f0;border-radius:10px;font-size:14px;color:#0d2a4a;background:#fff;outline:none;transition:border-color .15s}',
    '#laOverlay input.la-in:focus{border-color:#1a6ab5}',
    '#laOverlay .la-rem{display:flex;align-items:center;gap:8px;margin:2px 0 16px;cursor:pointer;user-select:none;font-size:13px;font-weight:600;color:#334155}',
    '#laOverlay .la-rem input{width:16px;height:16px;accent-color:#1a6ab5;cursor:pointer}',
    '#laOverlay .la-err{display:none;background:#fee2e2;color:#b91c1c;font-size:12.5px;font-weight:600;padding:9px 12px;border-radius:8px;margin-bottom:14px}',
    '#laOverlay .la-err.show{display:block}',
    '#laOverlay button.la-go{width:100%;padding:12px;border:none;border-radius:10px;background:#1a6ab5;color:#fff;font-size:14px;font-weight:700;cursor:pointer;transition:background .15s}',
    '#laOverlay button.la-go:hover:not(:disabled){background:#1354a0}',
    '#laOverlay button.la-go:disabled{opacity:.55;cursor:not-allowed}',
    '#laOverlay .la-foot{text-align:center;font-size:11px;color:#94a3b8;margin-top:16px}',
    /* chip user (di dalam panel / slot) */
    '.la-user{display:inline-flex;align-items:center;gap:8px;margin-left:auto;font:600 12px "Segoe UI",system-ui,sans-serif;color:#475569;',
    'background:#f1f5f9;border:1px solid #e2e8f0;border-radius:99px;padding:5px 6px 5px 12px;white-space:nowrap}',
    '.la-user b{color:#0d2a4a}',
    '.la-user button{border:none;background:#fff;border:1px solid #cbd5e1;border-radius:99px;padding:3px 10px;font:700 11.5px "Segoe UI",system-ui,sans-serif;color:#475569;cursor:pointer}',
    '.la-user button:hover{background:#fee2e2;border-color:#fca5a5;color:#b91c1c}',
    '.la-user.la-fixed{position:fixed;top:10px;right:12px;z-index:9000;box-shadow:0 2px 8px rgba(0,0,0,.12)}',
    '@media print{.la-user{display:none!important}}'
  ].join('');

  function addStyle() {
    var s = document.createElement('style');
    s.id = 'laStyle';
    s.textContent = CSS;
    document.head.appendChild(s);
  }

  /* ── LOGIN ───────────────────────────────────────────────────── */
  var overlayEl = null;

  function buildOverlay() {
    if (overlayEl) return;
    overlayEl = document.createElement('div');
    overlayEl.id = 'laOverlay';
    overlayEl.innerHTML =
      '<div class="la-card">' +
        '<div class="la-logo">🔐</div>' +
        '<h1>Lidan Psikologi</h1>' +
        '<div class="la-sub">Silakan login untuk melanjutkan</div>' +
        '<div class="la-err" id="laErr"></div>' +
        '<div class="la-grp"><label class="la-lbl" for="laUser">Username</label>' +
          '<input class="la-in" id="laUser" type="text" placeholder="username" autocomplete="username"></div>' +
        '<div class="la-grp"><label class="la-lbl" for="laPass">Password</label>' +
          '<input class="la-in" id="laPass" type="password" placeholder="password" autocomplete="current-password"></div>' +
        '<label class="la-rem"><input type="checkbox" id="laRem"><span>Ingat saya (tidak perlu login lagi)</span></label>' +
        '<button class="la-go" id="laGo" type="button">Login</button>' +
        '<div class="la-foot">PT Lidan Indah Abadi</div>' +
      '</div>';
    document.body.appendChild(overlayEl);
    var go = document.getElementById('laGo');
    go.addEventListener('click', doLogin);
    ['laUser', 'laPass'].forEach(function (id) {
      document.getElementById(id).addEventListener('keydown', function (e) { if (e.key === 'Enter') doLogin(); });
    });
    setTimeout(function () { var u = document.getElementById('laUser'); if (u) u.focus(); }, 50);
  }

  function showErr(msg) {
    var el = document.getElementById('laErr');
    if (!el) return;
    el.textContent = msg;
    el.classList.add('show');
  }

  function fetchJson(url, ms) {
    var ctrl = typeof AbortController === 'function' ? new AbortController() : null;
    var t = ctrl ? setTimeout(function () { ctrl.abort(); }, ms || 10000) : null;
    return fetch(url, { headers: { 'X-Custom-Auth': AUTH_KEY }, signal: ctrl ? ctrl.signal : undefined })
      .then(function (r) { return r.json(); })
      .then(function (j) { if (t) clearTimeout(t); return j; },
            function (e) { if (t) clearTimeout(t); throw e; });
  }

  // Coba server tersimpan dulu; bila server tidak merespons, lanjut ke server berikutnya.
  async function checkCredentials(user, pass) {
    var start = parseInt(lsGet(K_SRV) || '0', 10);
    if (!(start >= 0 && start < SERVERS.length)) start = 0;
    var lastErr = 'Gagal menghubungi server.';
    for (var n = 0; n < SERVERS.length; n++) {
      var idx = (start + n) % SERVERS.length;
      var url = 'https://' + SERVERS[idx].domain + API_PATH + '?table=' + TABLE_ADMINS +
                '&x_01_eq=' + encodeURIComponent(user) + '&x_02_eq=' + encodeURIComponent(pass);
      try {
        var d = await fetchJson(url);
        if (!d || !d.success) { lastErr = (d && d.message) || lastErr; continue; }
        var count = d.count != null ? d.count : (d.data ? d.data.length : 0);
        lsSet(K_SRV, String(idx));
        return count > 0 ? { ok: true } : { ok: false, wrong: true };
      } catch (e) {
        lastErr = e && e.name === 'AbortError' ? 'Server tidak merespons.' : (e && e.message) || lastErr;
      }
    }
    return { ok: false, wrong: false, message: lastErr };
  }

  async function doLogin() {
    var user = document.getElementById('laUser').value.trim();
    var pass = document.getElementById('laPass').value;
    var remember = document.getElementById('laRem').checked;
    var err = document.getElementById('laErr');
    err.classList.remove('show');
    if (!user || !pass) { showErr('Username dan password wajib diisi.'); return; }

    var btn = document.getElementById('laGo');
    btn.disabled = true; btn.textContent = 'Memeriksa...';
    try {
      var r = await checkCredentials(user, pass);
      if (r.ok) {
        saveSession(user, remember);
        authed = true;
        document.documentElement.classList.remove('la-pending');
        if (overlayEl) { overlayEl.remove(); overlayEl = null; }
        mountUi();
        fireReady();
      } else if (r.wrong) {
        showErr('Username atau password salah.');
      } else {
        showErr('Error: ' + r.message);
      }
    } finally {
      btn.disabled = false; btn.textContent = 'Login';
    }
  }

  function logout() {
    if (!confirm('Logout dari aplikasi?')) return;
    clearSession();
    location.reload();
  }

  /* ── UI TAMBAHAN: field tabel + chip user ────────────────────── */
  var mounted = false;
  function mountUi() {
    if (mounted || !getUser()) return;
    mounted = true;

    var host = document.getElementById('laSlot') || document.querySelector('.search-panel');

    if (host) {
      // field nama tabel
      var lbl = document.createElement('label');
      lbl.className = 'la-tbl-label';
      lbl.setAttribute('for', 'inputTable');
      lbl.textContent = '🗄 Tabel:';
      var inp = document.createElement('input');
      inp.type = 'text'; inp.id = 'inputTable'; inp.className = 'la-tbl-input';
      inp.setAttribute('list', 'laTableList');
      inp.setAttribute('autocomplete', 'off');
      inp.setAttribute('spellcheck', 'false');
      inp.placeholder = DEFAULT_TABLE;
      inp.title = 'Nama tabel data. Default: ' + DEFAULT_TABLE;
      inp.style.cssText = 'flex:0 1 190px;min-width:130px;font-family:Consolas,monospace';
      inp.value = cleanTable(lsGet(K_TABLE)) || DEFAULT_TABLE;
      var dl = document.createElement('datalist');
      dl.id = 'laTableList';
      refreshDatalist(dl);
      var onChange = function () { inp.value = setTable(inp.value); refreshDatalist(dl); };
      inp.addEventListener('change', onChange);
      inp.addEventListener('blur', onChange);

      host.insertBefore(dl, host.firstChild);
      host.insertBefore(inp, host.firstChild);
      host.insertBefore(lbl, host.firstChild);
    }

    // chip user + logout
    var chip = document.createElement('span');
    chip.className = 'la-user' + (host ? '' : ' la-fixed');
    chip.innerHTML = '👤 <b></b><button type="button">Logout</button>';
    chip.querySelector('b').textContent = getUser();
    chip.querySelector('button').addEventListener('click', logout);
    if (host) host.appendChild(chip); else document.body.appendChild(chip);
  }

  function refreshDatalist(dl) {
    dl.innerHTML = '';
    [DEFAULT_TABLE].concat(getHist()).forEach(function (t) {
      var o = document.createElement('option'); o.value = t; dl.appendChild(o);
    });
  }

  /* ── CALLBACK SETELAH LOGIN ──────────────────────────────────── */
  var readyCbs = [];
  function fireReady() { readyCbs.splice(0).forEach(function (f) { try { f(getUser()); } catch (e) {} }); }
  function onReady(cb) { if (getUser()) { try { cb(getUser()); } catch (e) {} } else readyCbs.push(cb); }

  /* ── INIT ────────────────────────────────────────────────────── */
  function init() {
    addStyle();
    if (getUser()) { mountUi(); } else { buildOverlay(); }
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();

  // Logout di tab lain (sesi "ingat saya") -> halaman ini ikut minta login lagi
  window.addEventListener('storage', function (e) {
    if (e.key === K_USER && !e.newValue && authed) location.reload();
  });

  window.LidanAuth = {
    user: getUser,
    logout: logout,
    getTable: getTable,
    setTable: setTable,
    defaultTable: DEFAULT_TABLE,
    onReady: onReady
  };
})();
