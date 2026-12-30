<?php
require __DIR__ . '/includes/page.php';
$o = order($pdo, $user);
$r = require __DIR__ . '/includes/rekening.php';
if ($o['status'] !== 'pending_payment') { header('Location: dashboard-customer.php'); exit; }
head('Pembayaran');
?>
<div class="card" id="form">
  <h2>Pembayaran <?= h($o['id']) ?></h2>
  <p><?= h($o['vehicle']) ?> · <b><?= rp($o['total']) ?></b></p>
  <select id="way"><option>Transfer Bank</option><option>QRIS</option></select>
  <div id="bank">
    <p>Transfer dari bank apa saja ke satu rekening usaha:</p>
    <h3><?= h($r['bank']) ?> <?= h($r['nomor']) ?></h3><p>a.n. <?= h($r['nama']) ?></p>
    <input id="from" list="banks" placeholder="Bank pengirim">
    <datalist id="banks"><option>BCA</option><option>BRI</option><option>BNI</option><option>Mandiri</option><option>BSI</option><option>CIMB Niaga</option><option>SeaBank</option><option>Bank Jago</option></datalist>
  </div>
  <div id="qris" hidden>
    <?= is_file(__DIR__ . '/assets/img/qris.png') ? '<img src="assets/img/qris.png" alt="QRIS D2F Trans">' : '<p>Gambar QRIS usaha belum dipasang (assets/img/qris.png).</p>' ?>
  </div>
  <label><input type="checkbox" id="fail" style="width:auto"> Simulasikan gagal (demo)</label><br>
  <button class="btn" id="pay">Saya sudah bayar</button> <a class="btn" href="dashboard-customer.php">Kembali</a>
</div>
<div class="card load" id="proc" hidden><div class="spin" id="spin"></div><h3 id="msg">Memproses pembayaran...</h3><div id="next"></div></div>
</main></div>
<script>
const $ = (s) => document.querySelector(s), id = <?= json_encode($o['id']) ?>;
$('#way').onchange = () => { const q = $('#way').value === 'QRIS'; $('#qris').hidden = !q; $('#bank').hidden = q; };
$('#pay').onclick = async () => {
  const q = $('#way').value === 'QRIS', from = $('#from').value.trim();
  if (!q && !from) return $('#from').focus();
  $('#form').hidden = true; $('#proc').hidden = false;
  const wait = new Promise((ok) => setTimeout(ok, 1800));
  let ok = false, text = 'Koneksi bermasalah.';
  try {
    const res = await fetch('api/index.php?route=payments', { method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ reservation_id: id, method: q ? 'QRIS' : 'Transfer ' + from, simulate_fail: $('#fail').checked }) });
    ok = res.ok; text = (await res.json()).message;
  } catch (e) {}
  await wait;
  $('#spin').className = 'spin ok'; $('#spin').textContent = ok ? '✓' : '✕'; $('#msg').textContent = text;
  $('#next').innerHTML = ok ? `<a class="btn" href="struk.php?id=${encodeURIComponent(id)}">Lihat & cetak struk</a>` : '<button class="btn" onclick="location.reload()">Coba lagi</button>';
};
</script></body></html>
