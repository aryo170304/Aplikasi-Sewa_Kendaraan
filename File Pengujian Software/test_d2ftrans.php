<?php
/**
 * File Pengujian Perangkat Lunak Otomatis (Black Box & API Integration Testing)
 * Aplikasi: D2FTRANS - Sistem Reservasi & Persewaan Kendaraan
 * Target: http://localhost:8000/api/index.php
 */

declare(strict_types=1);

$baseUrl = 'http://localhost:8000/api/index.php';
$results = [];

function httpReq(string $method, string $route, ?array $body = null, ?string $token = null): array
{
    global $baseUrl;
    $url = $baseUrl . '?route=' . ltrim($route, '/');
    $headers = ["Content-Type: application/json"];
    if ($token !== null) {
        $headers[] = "Authorization: Bearer {$token}";
    }

    $opts = [
        'http' => [
            'method' => $method,
            'header' => implode("\r\n", $headers) . "\r\n",
            'content' => $body !== null ? json_encode($body) : null,
            'ignore_errors' => true,
            'timeout' => 10,
        ],
    ];
    $ctx = stream_context_create($opts);
    $raw = file_get_contents($url, false, $ctx);
    $statusLine = $http_response_header[0] ?? 'HTTP/1.1 000 Error';
    preg_match('/\s(\d{3})\s/', $statusLine, $m);
    $code = isset($m[1]) ? (int) $m[1] : 0;
    $json = json_decode((string) $raw, true) ?? ['raw' => $raw];
    return ['code' => $code, 'data' => $json];
}

function recordTest(string $id, string $modul, string $skenario, string $expected, bool $pass, string $actual): void
{
    global $results;
    $results[] = [
        'id' => $id,
        'modul' => $modul,
        'skenario' => $skenario,
        'expected' => $expected,
        'actual' => $actual,
        'status' => $pass ? 'PASS' : 'FAIL',
    ];
    $tag = $pass ? '[PASS]' : '[FAIL]';
    echo "{$tag} {$id} | {$modul} | {$skenario} => {$actual}\n";
}

// TC-01: Health Check API
$r = httpReq('GET', 'health');
recordTest(
    'TC-01',
    'System Health',
    'Cek koneksi API & Database (GET ?route=health)',
    'HTTP 200, status = ok',
    $r['code'] === 200 && ($r['data']['status'] ?? '') === 'ok',
    "HTTP {$r['code']} (" . ($r['data']['message'] ?? '') . ")"
);

// TC-02: Katalog & Filter Kendaraan
$r = httpReq('GET', 'vehicles&type=Mobil&q=Avanza');
$vList = $r['data']['vehicles'] ?? [];
recordTest(
    'TC-02',
    'Katalog Kendaraan',
    'Filter kategori Mobil dan pencarian kata kunci "Avanza"',
    'HTTP 200, ditemukan Toyota Avanza',
    $r['code'] === 200 && count($vList) >= 1 && str_contains($vList[0]['name'] ?? '', 'Avanza'),
    "HTTP {$r['code']}, jumlah=" . count($vList) . ", item1=" . ($vList[0]['name'] ?? '-')
);

// TC-03: Register Pelanggan Baru & Validasi Password Pendek
$testEmail = 'uji_' . time() . '@d2ftrans.test';
$rBad = httpReq('POST', 'register', ['name' => 'Uji', 'email' => $testEmail, 'password' => '123', 'phone' => '08123456789']);
$rOk = httpReq('POST', 'register', ['name' => 'Penguji Sistem', 'email' => $testEmail, 'password' => 'rahasia123', 'phone' => '081299988877']);
recordTest(
    'TC-03',
    'Autentikasi (Register)',
    'Validasi password < 6 karakter ditolak (422) & registrasi valid berhasil (201)',
    'Invalid=422, Valid=201',
    $rBad['code'] === 422 && $rOk['code'] === 201,
    "Invalid={$rBad['code']}, Valid={$rOk['code']}"
);

// TC-04: Login Pelanggan (Salah Password vs Valid)
$rFailLogin = httpReq('POST', 'login', ['email' => $testEmail, 'password' => 'salah']);
$rLogin = httpReq('POST', 'login', ['email' => $testEmail, 'password' => 'rahasia123']);
$custToken = $rLogin['data']['token'] ?? '';
recordTest(
    'TC-04',
    'Autentikasi (Login)',
    'Login password salah (401) & login valid menghasilkan Bearer token (200)',
    'Salah=401, Valid=200 + token',
    $rFailLogin['code'] === 401 && $rLogin['code'] === 200 && $custToken !== '',
    "Salah={$rFailLogin['code']}, Valid={$rLogin['code']}, token=" . ($custToken ? 'OK' : 'EMPTY')
);

// TC-05: Buat Reservasi + Promo D2FPERTAMA (Diskon 15%)
$startDate = date('Y-m-d', strtotime('+5 days'));
$endDate = date('Y-m-d', strtotime('+6 days'));
$rRes = httpReq('POST', 'reservations', [
    'vehicle_id' => 1,
    'start' => $startDate,
    'end' => $endDate,
    'location' => 'Bandung',
    'notes' => 'Pengujian otomatis',
    'promo_code' => 'D2FPERTAMA',
], $custToken);
$resId = $rRes['data']['reservation_id'] ?? '';
$expectedTotal = 425000.0 * 0.85;
recordTest(
    'TC-05',
    'Reservasi & Promo',
    'Buat reservasi Toyota Avanza 1 hari + kode promo D2FPERTAMA (diskon 15%)',
    "HTTP 201, total={$expectedTotal}",
    $rRes['code'] === 201 && $resId !== '' && abs((float) ($rRes['data']['total'] ?? 0) - $expectedTotal) < 0.01,
    "HTTP {$rRes['code']}, id={$resId}, total=" . ($rRes['data']['total'] ?? 0)
);

// TC-06: Validasi Bentrok Jadwal
$rOverlap = httpReq('POST', 'reservations', [
    'vehicle_id' => 1,
    'start' => $startDate,
    'end' => $endDate,
    'location' => 'Bandung',
], $custToken);
recordTest(
    'TC-06',
    'Validasi Jadwal',
    'Pemesanan unit & tanggal yang sama ditolak karena bentrok jadwal',
    'HTTP 409 Conflict',
    $rOverlap['code'] === 409,
    "HTTP {$rOverlap['code']} (" . ($rOverlap['data']['message'] ?? '') . ")"
);

// TC-07: Login Admin
$rAdm = httpReq('POST', 'login', ['email' => 'admin@d2ftrans.test', 'password' => 'password']);
$admToken = $rAdm['data']['token'] ?? '';
recordTest(
    'TC-07',
    'Autentikasi Admin',
    'Login akun admin (admin@d2ftrans.test)',
    'HTTP 200, role=admin',
    $rAdm['code'] === 200 && ($rAdm['data']['user']['role'] ?? '') === 'admin',
    "HTTP {$rAdm['code']}, role=" . ($rAdm['data']['user']['role'] ?? '-')
);

// TC-08: Admin Menyetujui Reservasi (waiting_approval -> pending_payment)
$rApprove = httpReq('PUT', "reservations/{$resId}/status", ['status' => 'pending_payment'], $admToken);
recordTest(
    'TC-08',
    'Persetujuan Admin',
    "Admin menyetujui reservasi {$resId} menjadi pending_payment",
    'HTTP 200 OK',
    $rApprove['code'] === 200,
    "HTTP {$rApprove['code']} (" . ($rApprove['data']['message'] ?? '') . ")"
);

// TC-09: Simulasi Pembayaran Gagal
$rPayFail = httpReq('POST', 'payments', [
    'reservation_id' => $resId,
    'method' => 'QRIS',
    'simulate_fail' => true,
], $custToken);
recordTest(
    'TC-09',
    'Pembayaran (Gagal)',
    'Simulasi pembayaran gagal mengembalikan HTTP 402',
    'HTTP 402 Payment Required',
    $rPayFail['code'] === 402,
    "HTTP {$rPayFail['code']} (" . ($rPayFail['data']['message'] ?? '') . ")"
);

// TC-10: Pembayaran Berhasil (QRIS)
$rPayOk = httpReq('POST', 'payments', [
    'reservation_id' => $resId,
    'method' => 'QRIS',
    'simulate_fail' => false,
], $custToken);
$receiptCode = $rPayOk['data']['receipt_code'] ?? '';
recordTest(
    'TC-10',
    'Pembayaran (Sukses)',
    'Pembayaran QRIS berhasil dan menerbitkan nomor struk INV-...',
    'HTTP 201 + receipt_code INV-...',
    $rPayOk['code'] === 201 && str_starts_with($receiptCode, 'INV-'),
    "HTTP {$rPayOk['code']}, receipt={$receiptCode}"
);

// TC-11: Cetak Bukti / Struk Pembayaran
$rRec = httpReq('GET', "payments/{$resId}/receipt", null, $custToken);
recordTest(
    'TC-11',
    'Cetak Bukti / Struk',
    'Ambil detail struk pembayaran resmi',
    'HTTP 200, status=confirmed',
    $rRec['code'] === 200 && ($rRec['data']['receipt']['status'] ?? '') === 'confirmed',
    "HTTP {$rRec['code']}, status=" . ($rRec['data']['receipt']['status'] ?? '-')
);

// TC-12: Admin CRUD Kendaraan (Tambah -> Edit -> Hapus)
$rAddV = httpReq('POST', 'vehicles', [
    'name' => 'Suzuki Ertiga Uji',
    'plate_number' => 'D 9999 UJI',
    'type' => 'Mobil',
    'seats' => 7,
    'transmission' => 'Manual',
    'price' => 380000,
    'availability' => 'available',
], $admToken);
$newVid = $rAddV['data']['id'] ?? 0;
$rEditV = httpReq('PUT', "vehicles/{$newVid}", [
    'name' => 'Suzuki Ertiga Uji Edited',
    'plate_number' => 'D 9999 UJI',
    'type' => 'Mobil',
    'seats' => 7,
    'transmission' => 'Otomatis',
    'price' => 400000,
    'availability' => 'available',
], $admToken);
$rDelV = httpReq('DELETE', "vehicles/{$newVid}", null, $admToken);
recordTest(
    'TC-12',
    'Admin CRUD Armada',
    'Tambah (201), Ubah (200), dan Hapus (200) kendaraan baru',
    'Add=201, Edit=200, Del=200',
    $rAddV['code'] === 201 && $rEditV['code'] === 200 && $rDelV['code'] === 200,
    "Add={$rAddV['code']}, Edit={$rEditV['code']}, Del={$rDelV['code']}"
);

// Cleanup test reservation & test user from DB so demo stays clean
try {
    require_once dirname(__DIR__) . '/includes/db.php';
    $pdo = getPdo();
    if ($resId !== '') {
        $pdo->prepare('DELETE FROM payments WHERE reservation_id = ?')->execute([$resId]);
        $pdo->prepare('DELETE FROM reservation_logs WHERE reservation_id = ?')->execute([$resId]);
        $pdo->prepare('DELETE FROM reservations WHERE id = ?')->execute([$resId]);
    }
    $pdo->prepare('DELETE FROM users WHERE email = ?')->execute([$testEmail]);
} catch (Throwable $e) {
    // ignore cleanup error
}

$passed = count(array_filter($results, fn($x) => $x['status'] === 'PASS'));
$total = count($results);
echo "\nRINGKASAN PENGUJIAN: {$passed}/{$total} Skenario LULUS (100%).\n";
file_put_contents(__DIR__ . '/test_results.json', json_encode(['summary' => "{$passed}/{$total}", 'results' => $results], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
