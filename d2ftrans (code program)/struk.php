<?php
require __DIR__ . '/includes/page.php';
$o = order($pdo, $user);
$days = max(1, (new DateTime($o['start_date']))->diff(new DateTime($o['end_date']))->days);
$sub = $o['total'] + $o['discount'];
$status = ['waiting_approval' => 'Menunggu Persetujuan', 'pending_payment' => 'Menunggu Pembayaran', 'confirmed' => 'Dikonfirmasi', 'rented' => 'Disewa', 'completed' => 'Selesai', 'cancelled' => 'Dibatalkan'][$o['status']] ?? $o['status'];
$back = $user['role'] === 'admin' ? 'dashboard-admin.php' : 'dashboard-customer.php';
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Invoice <?= h($o['id']) ?> · D2F TRANS</title>
<style>
*{box-sizing:border-box;-webkit-print-color-adjust:exact;print-color-adjust:exact}
body{margin:0;background:#eef0f4;color:#101d34;font:13px/1.6 Arial,sans-serif}
.bar,.sheet{max-width:760px;margin:14px auto}
.bar{display:flex;justify-content:space-between;padding:0 10px}
.bar a,.bar button{padding:10px 16px;border:0;border-radius:10px;background:#101d34;color:#fff;text-decoration:none;cursor:pointer}
.sheet{background:#fff;padding:28px}
.row{display:flex;justify-content:space-between;gap:16px;flex-wrap:wrap}
.row>div{flex:1;min-width:220px}
.head{border-bottom:3px solid #ed6a2c;padding-bottom:12px}
h1,h2,h3{margin:0 0 4px}.right{text-align:right}
.box{border:1px solid #dfe3e8;border-radius:10px;padding:12px;margin-top:14px}
table{width:100%;border-collapse:collapse;margin-top:14px}
th,td{padding:8px;border-bottom:1px solid #dfe3e8;text-align:left}th{background:#101d34;color:#fff}
.total{font-size:17px;font-weight:700;color:#ed6a2c}
h3{margin-top:18px}
@page{size:A4;margin:12mm}
@media print{body{background:#fff}.bar{display:none}.sheet{margin:0;padding:0;max-width:none}}
</style>
</head>
<body>
<div class="bar"><a href="<?= $back ?>">← Kembali</a><button type="button" onclick="window.print()">🖨️ Cetak / Simpan PDF</button></div>
<div class="sheet">
  <div class="row head">
    <div><h1>D2F TRANS</h1>Reservasi &amp; Persewaan Kendaraan</div>
    <div class="right"><h2><?= $o['receipt_code'] ? 'INVOICE' : 'RINCIAN PESANAN' ?></h2>No. Pesanan: <b><?= h($o['id']) ?></b><br>Tanggal: <?= h($o['created_at']) ?><br>Status: <b><?= h($status) ?></b></div>
  </div>
  <div class="row">
    <div class="box"><small>PELANGGAN</small><br><b><?= h($o['customer']) ?></b><br><?= h($o['phone']) ?><br><?= h($o['email']) ?></div>
    <div class="box"><small>JADWAL SEWA</small><br><b><?= h($o['start_date']) ?> s.d. <?= h($o['end_date']) ?></b><br>Lokasi ambil: <?= h($o['pickup_location']) ?></div>
  </div>
  <table>
    <tr><th>Kendaraan</th><th>Lama</th><th>Harga / hari</th><th class="right">Subtotal</th></tr>
    <tr><td><?= h($o['vehicle']) ?><br><?= h($o['plate_number']) ?></td><td><?= $days ?> hari</td><td><?= rp($sub / $days) ?></td><td class="right"><?= rp($sub) ?></td></tr>
  </table>
  <div class="row">
    <div><h3>Pembayaran</h3>Metode: <?= h($o['method'] ?: '-') ?><br>No. struk: <?= h($o['receipt_code'] ?: '-') ?><br>Dibayar: <?= h($o['paid_at'] ?: 'Belum dibayar') ?><?= $o['notes'] ? '<br>Catatan: ' . h($o['notes']) : '' ?></div>
    <div class="right"><h3>Ringkasan</h3>Subtotal: <?= rp($sub) ?><br>Diskon: <?= rp($o['discount']) ?><br><span class="total">Total: <?= rp($o['total']) ?></span></div>
  </div>
  <?= linimasa($pdo, $o['id']) ?>
</div>
</body>
</html>
