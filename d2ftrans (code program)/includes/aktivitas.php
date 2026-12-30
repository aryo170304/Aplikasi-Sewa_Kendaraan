<?php
declare(strict_types=1);
date_default_timezone_set('Asia/Jakarta');

function buatTabelAktivitas(PDO $p): void {
    $p->exec('CREATE TABLE IF NOT EXISTS reservation_logs (id INT AUTO_INCREMENT PRIMARY KEY, reservation_id VARCHAR(20) NOT NULL,
        actor VARCHAR(100) NOT NULL, message VARCHAR(150) NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, KEY(reservation_id))');
    $p->exec('CREATE TABLE IF NOT EXISTS notifications (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NOT NULL,
        message VARCHAR(200) NOT NULL, is_read TINYINT(1) NOT NULL DEFAULT 0, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, KEY(user_id))');
}

// Catat linimasa, lalu beri tahu pihak lain (admin -> pelanggan, pelanggan -> semua admin).
function catat(PDO $p, string $id, array $actor, string $pesan): void {
    $p->prepare('INSERT INTO reservation_logs (reservation_id, actor, message) VALUES (?,?,?)')->execute([$id, $actor['name'], $pesan]);
    $isi = "$id: $pesan";
    if ($actor['role'] === 'admin') {
        $p->prepare('INSERT INTO notifications (user_id, message) SELECT user_id, ? FROM reservations WHERE id = ?')->execute([$isi, $id]);
    } else {
        $p->prepare('INSERT INTO notifications (user_id, message) SELECT id, ? FROM users WHERE role = "admin"')->execute([$isi]);
    }
}

function linimasa(PDO $p, string $id): string {
    $q = $p->prepare('SELECT * FROM reservation_logs WHERE reservation_id = ? ORDER BY id');
    $q->execute([$id]);
    $html = '';
    foreach ($q as $l) $html .= '<li>' . htmlspecialchars($l['created_at'] . ' · ' . $l['actor'] . ' · ' . $l['message']) . '</li>';
    return '<h3>Riwayat pesanan</h3><ul>' . ($html ?: '<li>Belum ada riwayat tercatat.</li>') . '</ul>';
}
