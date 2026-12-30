<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
startAppSession();
try { $user = findUserByToken(getPdo(), bearerToken()); }
catch (Throwable $e) { exit('Database belum terhubung. Periksa config.php dan MySQL.'); }
if (!$user) { header('Location: index.php'); exit; }
$h = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Dashboard Saya — D2FTRANS</title>
  <link rel="stylesheet" href="assets/css/style.css">
  <link rel="stylesheet" href="assets/css/mobile.css">
  <style>
    .hello{margin:16px;padding:22px;border-radius:22px;color:#fff;background:linear-gradient(125deg,#101d34,#3565a8)}
    .stats{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin-top:16px;text-align:center;font-size:12px}
    .stats b{display:block;font-size:24px}
    .tabs{display:flex;gap:8px;overflow-x:auto;padding:0 16px 12px}
    .tabs button{white-space:nowrap;padding:8px 14px;border-radius:99px;background:#fff}
    .tabs .on{background:#ed6a2c;color:#fff}
    .order{margin:0 16px 14px;padding:16px;border-radius:18px;background:#fff;box-shadow:0 8px 22px #101d3414}
    .order p{font-size:13px;margin:4px 0}
    .tag{font-size:12px;font-weight:700;color:#ed6a2c}
    .acts{display:flex;gap:8px;margin-top:10px}
    .acts button,#sheet button{padding:10px 16px;border-radius:12px;background:#101d34;color:#fff}
    .acts .ghost,#sheet .ghost{background:#eef0f4;color:#101d34}
    #sheet{text-align:left;width:100%}
    #sheet select{width:100%;padding:10px;border:1px solid #dfe3e8;border-radius:10px;margin:8px 0}
    @media print{body *{visibility:hidden}#sheet,#sheet *{visibility:visible}#sheet button{display:none}}
  </style>
</head>
<body>
<div class="app-shell">
  <header class="site-header">
    <a class="brand" href="index.php"><span class="brand-mark">D2F</span><span>TRANS</span></a>
    <div class="header-actions"><button id="logout" type="button">Keluar</button></div>
  </header>
  <section class="hello">
    <h2>Halo, <?= $h($user['name']) ?></h2>
    <p><?= $h($user['email']) ?><br><?= $h($user['phone']) ?></p>
    <div class="stats"><div><b id="sAll">0</b>Pesanan</div><div><b id="sWait">0</b>Belum bayar</div><div><b id="sDone">0</b>Selesai</div></div>
  </section>
  <div class="tabs" id="tabs"></div>
  <main id="list"><p class="order">Memuat pesanan...</p></main>
</div>
<nav class="bottom-nav">
  <button type="button" data-href="index.php"><i>🏠</i>Beranda</button>
  <button type="button" data-href="#list"><i>🧾</i>Pesanan</button>
  <button type="button" class="fab" data-href="index.php#kendaraan"><i>🔑</i>Sewa</button>
  <button type="button" id="help"><i>💬</i>Bantuan</button>
  <button type="button" data-href="#"><i>👤</i>Akun</button>
</nav>
<div id="pop" class="pop" hidden><div id="sheet" role="dialog" aria-modal="true"></div></div>
<script src="assets/js/live.js"></script>
<script>
const $ = (s) => document.querySelector(s);
const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);
const rp = (v) => 'Rp ' + Number(v).toLocaleString('id-ID');
const LABEL = { all: 'Semua', waiting_approval: 'Menunggu admin', pending_payment: 'Disetujui, belum bayar', confirmed: 'Dikonfirmasi', rented: 'Disewa', completed: 'Selesai', cancelled: 'Dibatalkan' };
let orders = [], tab = 'all';

async function api(route, body) {
  const token = sessionStorage.getItem('d2f-token');
  const res = await fetch('api/index.php?route=' + route, {
    method: body ? 'POST' : 'GET',
    headers: { 'Content-Type': 'application/json', ...(token ? { Authorization: 'Bearer ' + token } : {}) },
    body: body ? JSON.stringify(body) : undefined,
  });
  const data = await res.json().catch(() => ({ message: 'Respons server tidak dapat dibaca.' }));
  if (!res.ok) throw new Error(data.message);
  return data;
}

function sheet(html) {
  $('#sheet').innerHTML = html + '<div class="acts"><button type="button" class="ghost" data-close>Tutup</button></div>';
  $('#pop').hidden = false;
}
const note = (text) => sheet(`<p>${esc(text)}</p>`);

function render() {
  $('#sAll').textContent = orders.length;
  $('#sWait').textContent = orders.filter((o) => o.status === 'pending_payment').length;
  $('#sDone').textContent = orders.filter((o) => o.status === 'completed').length;
  $('#tabs').innerHTML = Object.entries(LABEL).map(([k, v]) => `<button type="button" data-tab="${k}" class="${k === tab ? 'on' : ''}">${v}</button>`).join('');
  const rows = orders.filter((o) => tab === 'all' || o.status === tab);
  $('#list').innerHTML = rows.map((o) => `
    <article class="order">
      <span class="tag">${LABEL[o.status] || esc(o.status)}</span>
      <h3>${esc(o.vehicle_name)}</h3>
      <p>${esc(o.id)} · ${esc(o.location)}</p>
      <p>${esc(o.start)} s.d. ${esc(o.end)}</p>
      <p><b>${rp(o.total)}</b></p>
      <div class="acts">
        <button type="button" class="ghost" data-href="struk.php?id=${esc(o.id)}">Riwayat</button>
        ${['waiting_approval', 'pending_payment'].includes(o.status) ? `${o.status === 'pending_payment' ? `<button type="button" data-href="bayar.php?id=${esc(o.id)}">Bayar</button>` : ''}<button type="button" class="ghost" data-cancel="${esc(o.id)}">Batalkan</button>` : ''}
        ${['confirmed', 'rented', 'completed'].includes(o.status) ? `<button type="button" data-href="struk.php?id=${esc(o.id)}">Struk / detail</button>` : ''}
      </div>
    </article>`).join('') || '<p class="order">Belum ada pesanan di sini. <a href="index.php#kendaraan"><b>Sewa kendaraan</b></a></p>';
}

async function load() {
  try {
    const next = (await api('reservations')).reservations;
    const ok = next.find((n) => n.status === 'pending_payment' && orders.some((o) => o.id === n.id && o.status === 'waiting_approval'));
    orders = next; render();
    if (ok) note(`Pesanan ${ok.id} disetujui admin. Silakan bayar.`);
  }
  catch (e) { $('#list').innerHTML = `<p class="order">${esc(e.message)}</p>`; }
}

async function run(job) {
  try { await job(); } catch (e) { note(e.message); }
  await load();
}

document.addEventListener('click', async (ev) => {
  if (ev.target === $('#pop')) { $('#pop').hidden = true; return; }
  const b = ev.target.closest('button');
  if (!b) return;
  const d = b.dataset;
  if ('close' in d) $('#pop').hidden = true;
  if (d.href) location.href = d.href;
  if (d.tab) { tab = d.tab; render(); }
  if (b.id === 'help') note('Bayar pesanan agar dikonfirmasi. Pesanan yang belum dibayar bisa dibatalkan.');
  if (d.cancel) sheet(`<h3>Batalkan ${esc(d.cancel)}?</h3><div class="acts"><button type="button" data-docancel="${esc(d.cancel)}">Ya, batalkan</button></div>`);
  if (d.docancel) run(async () => note((await api(`reservations/${d.docancel}/cancel`, {})).message));
});

$('#logout').onclick = async () => {
  try { await api('logout', {}); } catch (e) {}
  sessionStorage.removeItem('d2f-token');
  sessionStorage.removeItem('d2f-user');
  location.href = 'index.php';
};
load();
window.d2fRefresh = load;
</script>
</body>
</html>
