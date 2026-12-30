<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
startAppSession();
$pdo = getPdo();
$user = findUserByToken($pdo, bearerToken());
if (!$user) { header('Location: index.php'); exit; }
function h($v): string { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
function rp($v): string { return 'Rp ' . number_format((float) $v, 0, ',', '.'); }
function order(PDO $pdo, array $user): array {
    $q = $pdo->prepare('SELECT r.*, u.name AS customer, u.phone, u.email, v.name AS vehicle, v.plate_number, v.price,
        p.receipt_code, p.method, p.paid_at FROM reservations r JOIN users u ON u.id=r.user_id JOIN vehicles v ON v.id=r.vehicle_id
        LEFT JOIN payments p ON p.reservation_id=r.id AND p.status="paid" WHERE r.id=?');
    $q->execute([$_GET['id'] ?? '']);
    $o = $q->fetch();
    if (!$o || ($o['user_id'] != $user['id'] && $user['role'] !== 'admin')) { http_response_code(404); exit('Pesanan tidak ditemukan.'); }
    return $o;
}
function head(string $title): void { echo '<!doctype html><html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>' . h($title) . '</title>
<link rel="stylesheet" href="assets/css/style.css"><link rel="stylesheet" href="assets/css/mobile.css"><link rel="stylesheet" href="assets/css/page.css"></head><body><div class="app-shell"><main class="wrap">'; }
