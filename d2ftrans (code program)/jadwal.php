<?php
require __DIR__ . '/includes/page.php';
if ($user['role'] !== 'admin') { header('Location: index.php'); exit; }
$orders = $pdo->query('SELECT r.id, r.vehicle_id, r.status, r.start_date, r.end_date, r.total, u.name AS customer FROM reservations r
  JOIN users u ON u.id=r.user_id WHERE r.status NOT IN ("cancelled") ORDER BY r.start_date')->fetchAll();
$vehicles = $pdo->query('SELECT id, name, plate_number, availability FROM vehicles ORDER BY name')->fetchAll();
$label = ['waiting_approval' => 'Perlu persetujuan', 'pending_payment' => 'Menunggu bayar', 'confirmed' => 'Lunas', 'rented' => 'Sedang jalan', 'completed' => 'Selesai'];
$act = ['waiting_approval' => ['pending_payment' => 'Setujui', 'cancelled' => 'Tolak'], 'pending_payment' => ['cancelled' => 'Batalkan'], 'confirmed' => ['rented' => 'Serahkan unit'], 'rented' => ['completed' => 'Selesai / kembali']];
function row(array $o, array $label, array $act): string {
  $s = '<p><b>' . h($o['id']) . '</b> · ' . h($o['customer']) . '<br>' . h($o['start_date']) . ' s.d. ' . h($o['end_date']) . ' · ' . h($label[$o['status']]) . '<br>';
  foreach ($act[$o['status']] ?? [] as $to => $text) $s .= '<button class="btn" data-id="' . h($o['id']) . '" data-to="' . $to . '">' . $text . '</button>';
  return $s . '<a class="btn" href="struk.php?id=' . h($o['id']) . '">Detail</a></p>';
}
head('Jadwal Kendaraan');
echo '<a class="btn" href="dashboard-admin.php">← Dashboard admin</a><h2>Jadwal kendaraan</h2><div class="grid">';
foreach ($vehicles as $v) {
  $mine = array_filter($orders, fn($o) => $o['vehicle_id'] == $v['id'] && $o['status'] !== 'completed');
  $status = array_column($mine, 'status');
  [$cls, $text] = in_array('rented', $status) ? ['jalan', 'Sedang berjalan'] : ($mine ? ['pesan', 'Ada pesanan'] : ($v['availability'] === 'available' ? ['', 'Tersedia'] : ['off', 'Nonaktif']));
  echo '<div class="card"><span class="badge ' . $cls . '">' . $text . '</span><h3>' . h($v['name']) . '</h3><small>' . h($v['plate_number']) . '</small>';
  foreach ($mine as $o) echo row($o, $label, $act);
  echo '</div>';
}
echo '</div><h2>Riwayat selesai</h2><div class="card">';
foreach ($orders as $o) if ($o['status'] === 'completed') echo row($o, $label, $act);
$waiting = count(array_filter($orders, fn($o) => $o['status'] === 'waiting_approval'));
?>
</div></main></div>
<script src="assets/js/live.js"></script>
<script>
document.querySelectorAll('[data-to]').forEach((b) => (b.onclick = async () => {
  b.disabled = true;
  const res = await fetch(`api/index.php?route=reservations/${b.dataset.id}/status`, { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ status: b.dataset.to }) });
  if (!res.ok) alert((await res.json()).message);
  location.reload();
}));
window.d2fRefresh = () => location.reload();
if (<?= $waiting ?>) document.title = '(<?= $waiting ?>) Perlu persetujuan';
if (<?= $waiting ?>) document.querySelector('h2').insertAdjacentHTML('afterend', '<p class="card">🔔 <?= $waiting ?> pesanan menunggu persetujuan.</p>');
</script></body></html>
