<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/auth.php';

$config = getConfig();
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$allowedOrigins = array_filter([
    $config['frontend_origin'] ?? '',
    'http://localhost',
    'http://127.0.0.1',
    'http://localhost:8000',
    'http://127.0.0.1:8000',
    'http://localhost:8080',
    'http://127.0.0.1:8080',
]);

if ($origin && in_array($origin, $allowedOrigins, true)) {
    header("Access-Control-Allow-Origin: {$origin}");
}
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

try {
    $pdo = getPdo();
} catch (PDOException $exception) {
    respondJson(500, ['message' => 'Koneksi database gagal. Periksa config.php dan pastikan MySQL aktif.']);
}

function vehiclePayload(array $data): array
{
    foreach (['name', 'type', 'seats', 'transmission', 'price'] as $field) {
        if (!isset($data[$field]) || $data[$field] === '') {
            respondJson(422, ['message' => "Kolom {$field} wajib diisi."]);
        }
    }
    if (!in_array($data['type'], ['Mobil', 'Motor', 'Bus'], true)) {
        respondJson(422, ['message' => 'Jenis kendaraan tidak valid.']);
    }
    $availability = $data['availability'] ?? 'available';
    if (!in_array($availability, ['available', 'unavailable'], true)) {
        $availability = 'available';
    }
    $image = trim((string) ($data['image'] ?? ''));
    if ($image === '') {
        $image = 'https://images.unsplash.com/photo-1549317661-bd32c8ce0db2?auto=format&fit=crop&w=900&q=80';
    }

    return [
        trim((string) $data['name']),
        trim((string) ($data['plate_number'] ?? '')),
        $data['type'],
        max(1, (int) $data['seats']),
        trim((string) $data['transmission']),
        max(1, (float) $data['price']),
        $image,
        !empty($data['popular']) ? 1 : 0,
        $availability,
    ];
}

function resolveSegments(): array
{
    if (!empty($_GET['route'])) {
        $path = trim((string) $_GET['route'], '/');
        return $path === '' ? [] : explode('/', $path);
    }

    $uriPath = trim((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');
    $scriptDir = trim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
    $scriptName = trim(str_replace('\\', '/', $_SERVER['SCRIPT_NAME']), '/');

    if ($scriptName && str_starts_with($uriPath, $scriptName)) {
        $uriPath = trim(substr($uriPath, strlen($scriptName)), '/');
    } elseif ($scriptDir && str_starts_with($uriPath, $scriptDir)) {
        $uriPath = trim(substr($uriPath, strlen($scriptDir)), '/');
    }

    if ($uriPath === 'index.php') {
        return [];
    }

    return $uriPath === '' ? [] : explode('/', $uriPath);
}

$method = $_SERVER['REQUEST_METHOD'];
$segments = resolveSegments();
$resource = $segments[0] ?? '';

// 1. Health check
if ($method === 'GET' && ($resource === '' || $resource === 'health')) {
    respondJson(200, ['message' => 'D2FTRANS API aktif.', 'status' => 'ok']);
}

// 2. Register
if ($method === 'POST' && $resource === 'register') {
    $data = requestBody();
    foreach (['name', 'email', 'password', 'phone'] as $field) {
        if (empty($data[$field])) {
            respondJson(422, ['message' => 'Semua data pendaftaran wajib diisi.']);
        }
    }
    if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
        respondJson(422, ['message' => 'Format email tidak valid.']);
    }
    if (strlen((string) $data['password']) < 6) {
        respondJson(422, ['message' => 'Password minimal 6 karakter.']);
    }

    try {
        $query = $pdo->prepare(
            'INSERT INTO users (name, email, password, phone, role) VALUES (?, ?, ?, ?, "customer")'
        );
        $query->execute([
            trim((string) $data['name']),
            strtolower(trim((string) $data['email'])),
            password_hash((string) $data['password'], PASSWORD_DEFAULT),
            trim((string) $data['phone']),
        ]);
        respondJson(201, ['message' => 'Pendaftaran berhasil. Silakan login.']);
    } catch (PDOException $exception) {
        if ((int) ($exception->errorInfo[1] ?? 0) === 1062) {
            respondJson(409, ['message' => 'Email sudah terdaftar. Silakan login.']);
        }
        respondJson(500, ['message' => 'Gagal menyimpan data pengguna.']);
    }
}

// 3. Login
if ($method === 'POST' && $resource === 'login') {
    $data = requestBody();
    $query = $pdo->prepare('SELECT id, name, email, phone, role, password FROM users WHERE email = ?');
    $query->execute([strtolower(trim((string) ($data['email'] ?? '')))]);
    $user = $query->fetch();

    $input = (string) ($data['password'] ?? '');
    $stored = (string) ($user['password'] ?? '');
    $isHash = !empty(password_get_info($stored)['algo']);
    $ok = $user && ($isHash ? password_verify($input, $stored) : hash_equals($stored, $input));
    if ($ok && !$isHash) {
        $pdo->prepare('UPDATE users SET password = ? WHERE id = ?')->execute([password_hash($input, PASSWORD_DEFAULT), $user['id']]);
    }
    if (!$ok) {
        respondJson(401, ['message' => 'Email atau password salah.']);
    }

    $token = bin2hex(random_bytes(32));
    $query = $pdo->prepare(
        'INSERT INTO user_sessions (user_id, token_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 8 HOUR))'
    );
    $query->execute([$user['id'], hash('sha256', $token)]);

    startAppSession();
    $_SESSION['d2f_token'] = $token;

    unset($user['password']);
    respondJson(200, ['message' => 'Login berhasil.', 'token' => $token, 'user' => $user]);
}

// 4. Logout
if ($method === 'POST' && $resource === 'logout') {
    currentUser($pdo);
    $token = bearerToken();
    if ($token) {
        $query = $pdo->prepare('DELETE FROM user_sessions WHERE token_hash = ?');
        $query->execute([hash('sha256', $token)]);
    }
    startAppSession();
    unset($_SESSION['d2f_token']);
    respondJson(200, ['message' => 'Logout berhasil.']);
}

// 5. Current user profile
if ($method === 'GET' && $resource === 'me') {
    $user = currentUser($pdo);
    respondJson(200, ['user' => $user]);
}

if ($resource === 'live') {
    $user = currentUser($pdo);
    if ($method === 'POST') {
        $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ?')->execute([$user['id']]);
    }
    $q = $pdo->prepare('SELECT message, created_at, is_read FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 20');
    $q->execute([$user['id']]);
    $items = $q->fetchAll();
    $v = $pdo->prepare('SELECT COALESCE(MAX(l.id), 0) FROM reservation_logs l JOIN reservations r ON r.id = l.reservation_id WHERE ? = "admin" OR r.user_id = ?');
    $v->execute([$user['role'], $user['id']]);
    respondJson(200, ['items' => $items, 'unread' => count(array_filter($items, fn($n) => !$n['is_read'])), 'version' => (int) $v->fetchColumn()]);
}

// 6. List / Search / Filter Vehicles
if ($method === 'GET' && $resource === 'vehicles') {
    $type = trim((string) ($_GET['type'] ?? ''));
    $keyword = trim((string) ($_GET['q'] ?? ''));
    $start = trim((string) ($_GET['start'] ?? ''));
    $end = trim((string) ($_GET['end'] ?? ''));
    $includeUnavailable = !empty($_GET['include_unavailable']);

    $sql = 'SELECT id, name, plate_number, type, seats, transmission, price, image, popular, availability FROM vehicles WHERE 1=1';
    $params = [];

    if (!$includeUnavailable) {
        $sql .= ' AND availability = "available"';
    }
    if ($type !== '' && $type !== 'Semua' && in_array($type, ['Mobil', 'Motor', 'Bus'], true)) {
        $sql .= ' AND type = ?';
        $params[] = $type;
    }
    if ($keyword !== '') {
        $sql .= ' AND (name LIKE ? OR transmission LIKE ? OR plate_number LIKE ?)';
        $like = '%' . $keyword . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }

    $sql .= ' ORDER BY popular DESC, id DESC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $vehicles = $stmt->fetchAll();

    // Check date overlap availability if start & end dates provided
    if ($start !== '' && $end !== '') {
        $conflictStmt = $pdo->prepare(
            'SELECT DISTINCT vehicle_id FROM reservations
             WHERE status IN ("waiting_approval", "pending_payment", "confirmed", "rented")
               AND start_date <= ? AND end_date >= ?'
        );
        $conflictStmt->execute([$end, $start]);
        $bookedIds = array_map('intval', $conflictStmt->fetchAll(PDO::FETCH_COLUMN));

        foreach ($vehicles as &$vehicle) {
            $vehicle['is_booked'] = in_array((int) $vehicle['id'], $bookedIds, true);
        }
        unset($vehicle);
    }

    respondJson(200, ['vehicles' => $vehicles]);
}

// 7. Admin CRUD Vehicles
if ($resource === 'vehicles' && in_array($method, ['POST', 'PUT', 'DELETE'], true)) {
    currentUser($pdo, true);
    if ($method === 'POST') {
        $values = vehiclePayload(requestBody());
        $query = $pdo->prepare(
            'INSERT INTO vehicles (name, plate_number, type, seats, transmission, price, image, popular, availability)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $query->execute($values);
        respondJson(201, ['message' => 'Kendaraan berhasil ditambahkan.', 'id' => (int) $pdo->lastInsertId()]);
    }

    $id = (int) ($segments[1] ?? 0);
    if (!$id) {
        respondJson(422, ['message' => 'ID kendaraan tidak valid.']);
    }

    if ($method === 'PUT') {
        $values = vehiclePayload(requestBody());
        $values[] = $id;
        $query = $pdo->prepare(
            'UPDATE vehicles
             SET name=?, plate_number=?, type=?, seats=?, transmission=?, price=?, image=?, popular=?, availability=?
             WHERE id=?'
        );
        $query->execute($values);
        respondJson(200, ['message' => 'Kendaraan berhasil diperbarui.']);
    }

    // DELETE
    $refCheck = $pdo->prepare('SELECT COUNT(*) FROM reservations WHERE vehicle_id = ?');
    $refCheck->execute([$id]);
    if ((int) $refCheck->fetchColumn() > 0) {
        $pdo->prepare('UPDATE vehicles SET availability = "unavailable" WHERE id = ?')->execute([$id]);
        respondJson(200, ['message' => 'Kendaraan memiliki riwayat reservasi sehingga dinonaktifkan (unavailable).']);
    }

    $query = $pdo->prepare('DELETE FROM vehicles WHERE id = ?');
    $query->execute([$id]);
    respondJson(200, ['message' => 'Kendaraan berhasil dihapus.']);
}

// 8. Get Reservations (Customer own or Admin all)
if ($method === 'GET' && $resource === 'reservations') {
    $user = currentUser($pdo);
    $isAdminScope = ($user['role'] === 'admin' && ($_GET['scope'] ?? '') === 'all');

    $sql = 'SELECT reservations.id, reservations.start_date AS start, reservations.end_date AS end,
                   reservations.pickup_location AS location, reservations.notes, reservations.promo_code,
                   reservations.discount, reservations.total, reservations.status, reservations.created_at,
                   users.name AS customer_name, users.email AS customer_email, users.phone AS customer_phone,
                   vehicles.id AS vehicle_id, vehicles.name AS vehicle_name, vehicles.plate_number,
                   vehicles.type AS vehicle_type, vehicles.seats, vehicles.transmission, vehicles.price, vehicles.image,
                   payments.receipt_code, payments.method AS payment_method, payments.paid_at
            FROM reservations
            JOIN users ON users.id = reservations.user_id
            JOIN vehicles ON vehicles.id = reservations.vehicle_id
            LEFT JOIN payments ON payments.reservation_id = reservations.id AND payments.status = "paid"';

    if ($isAdminScope) {
        $sql .= ' ORDER BY reservations.created_at DESC';
        $query = $pdo->query($sql);
    } else {
        $sql .= ' WHERE reservations.user_id = ? ORDER BY reservations.created_at DESC';
        $query = $pdo->prepare($sql);
        $query->execute([$user['id']]);
    }

    respondJson(200, ['reservations' => $query->fetchAll()]);
}

// 9. Create Reservation
if ($method === 'POST' && $resource === 'reservations' && empty($segments[1])) {
    $user = currentUser($pdo);
    $data = requestBody();
    foreach (['vehicle_id', 'start', 'end', 'location'] as $field) {
        if (empty($data[$field])) {
            respondJson(422, ['message' => 'Data reservasi belum lengkap.']);
        }
    }

    try {
        $start = new DateTime((string) $data['start']);
        $end = new DateTime((string) $data['end']);
    } catch (Exception $e) {
        respondJson(422, ['message' => 'Format tanggal tidak valid.']);
    }

    if ($start->format('Y-m-d') < date('Y-m-d')) {
        respondJson(422, ['message' => 'Tanggal mulai sudah lewat.']);
    }
    if ($end < $start) {
        respondJson(422, ['message' => 'Tanggal kembali tidak boleh lebih awal dari tanggal mulai.']);
    }

    $vehicleId = (int) $data['vehicle_id'];
    $pdo->beginTransaction(); // cegah dua pesanan bersamaan
    $vehicleQuery = $pdo->prepare('SELECT id, name, price FROM vehicles WHERE id = ? AND availability = "available" FOR UPDATE');
    $vehicleQuery->execute([$vehicleId]);
    $vehicle = $vehicleQuery->fetch();
    if (!$vehicle) {
        respondJson(404, ['message' => 'Kendaraan tidak tersedia.']);
    }

    // Check overlapping active reservations
    $overlapQuery = $pdo->prepare(
        'SELECT id FROM reservations
         WHERE vehicle_id = ?
           AND status IN ("waiting_approval", "pending_payment", "confirmed", "rented")
           AND start_date <= ? AND end_date >= ?
         LIMIT 1'
    );
    $overlapQuery->execute([$vehicleId, $end->format('Y-m-d'), $start->format('Y-m-d')]);
    if ($overlapQuery->fetch()) {
        respondJson(409, ['message' => 'Kendaraan sudah dipesan pada rentang tanggal tersebut. Silakan pilih tanggal atau armada lain.']);
    }

    $days = max(1, (int) $start->diff($end)->days);
    $subtotal = (float) $vehicle['price'] * $days;

    $promoCode = strtoupper(trim((string) ($data['promo_code'] ?? '')));
    $discount = 0.0;
    if ($promoCode === 'D2FPERTAMA') {
        $prevQuery = $pdo->prepare('SELECT COUNT(*) FROM reservations WHERE user_id = ? AND status != "cancelled"');
        $prevQuery->execute([$user['id']]);
        if ((int) $prevQuery->fetchColumn() === 0) {
            $discount = round($subtotal * 0.15, 2);
        } else {
            respondJson(422, ['message' => 'Kode promo D2FPERTAMA hanya berlaku untuk reservasi pertama Anda.']);
        }
    } elseif ($promoCode !== '') {
        respondJson(422, ['message' => 'Kode promo tidak valid.']);
    }

    $total = max(0, $subtotal - $discount);
    $id = 'D2F-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));

    $query = $pdo->prepare(
        'INSERT INTO reservations
         (id, user_id, vehicle_id, start_date, end_date, pickup_location, notes, promo_code, discount, total, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, "waiting_approval")'
    );
    $query->execute([
        $id,
        $user['id'],
        $vehicleId,
        $start->format('Y-m-d'),
        $end->format('Y-m-d'),
        trim((string) $data['location']),
        trim((string) ($data['notes'] ?? '')),
        $promoCode !== '' ? $promoCode : null,
        $discount,
        $total,
    ]);

    catat($pdo, $id, $user, 'Pesanan dibuat, menunggu persetujuan');
    $pdo->commit();
    respondJson(201, [
        'message' => 'Pesanan terkirim. Menunggu persetujuan admin.',
        'reservation_id' => $id,
        'days' => $days,
        'subtotal' => $subtotal,
        'discount' => $discount,
        'total' => $total,
    ]);
}

// 10. Cancel Reservation (Customer or Admin)
if ($method === 'POST' && $resource === 'reservations' && ($segments[2] ?? '') === 'cancel') {
    $user = currentUser($pdo);
    $reservationId = (string) ($segments[1] ?? '');

    $stmt = $pdo->prepare('SELECT id, user_id, status FROM reservations WHERE id = ?');
    $stmt->execute([$reservationId]);
    $res = $stmt->fetch();

    if (!$res || ($res['user_id'] !== $user['id'] && $user['role'] !== 'admin')) {
        respondJson(404, ['message' => 'Reservasi tidak ditemukan.']);
    }
    if (!in_array($res['status'], $user['role'] === 'admin' ? ['waiting_approval', 'pending_payment', 'confirmed'] : ['waiting_approval', 'pending_payment'], true)) {
        respondJson(422, ['message' => 'Reservasi pada status ini tidak dapat dibatalkan.']);
    }

    $update = $pdo->prepare('UPDATE reservations SET status = "cancelled" WHERE id = ?');
    $update->execute([$reservationId]);
    catat($pdo, $reservationId, $user, 'Pesanan dibatalkan');
    respondJson(200, ['message' => 'Reservasi berhasil dibatalkan.']);
}

// 11. Admin Update Reservation Status
if ($method === 'PUT' && $resource === 'reservations' && ($segments[2] ?? '') === 'status') {
    $admin = currentUser($pdo, true);
    $reservationId = (string) ($segments[1] ?? '');
    $data = requestBody();
    $status = (string) ($data['status'] ?? '');

    // Sesuai state machine. Status confirmed hanya lahir dari pembayaran.
    $allowed = ['waiting_approval' => ['pending_payment', 'cancelled'], 'pending_payment' => ['cancelled'], 'confirmed' => ['rented', 'cancelled'], 'rented' => ['completed']];
    if ($status === 'rented') {
        $d = $pdo->prepare('SELECT start_date FROM reservations WHERE id = ?');
        $d->execute([$reservationId]);
        if ((string) $d->fetchColumn() > date('Y-m-d')) {
            respondJson(422, ['message' => 'Unit belum bisa diserahkan sebelum tanggal mulai sewa.']);
        }
    }
    $find = $pdo->prepare('SELECT status FROM reservations WHERE id = ?');
    $find->execute([$reservationId]);
    $old = $find->fetchColumn();
    if ($old === false) {
        respondJson(404, ['message' => 'Reservasi tidak ditemukan.']);
    }
    if (!in_array($status, $allowed[$old] ?? [], true)) {
        respondJson(422, ['message' => 'Perubahan status tidak diizinkan.']);
    }
    $update = $pdo->prepare('UPDATE reservations SET status = ? WHERE id = ? AND status = ?');
    $update->execute([$status, $reservationId, $old]);
    if (!$update->rowCount()) {
        respondJson(409, ['message' => 'Status sudah berubah. Muat ulang data.']);
    }
    catat($pdo, $reservationId, $admin, ['pending_payment' => 'Disetujui, silakan bayar', 'cancelled' => 'Ditolak/dibatalkan admin', 'rented' => 'Unit diserahkan', 'completed' => 'Unit kembali, sewa selesai'][$status]);
    respondJson(200, ['message' => 'Status reservasi berhasil diperbarui.']);
}

// 12. Process Payment
if ($method === 'POST' && $resource === 'payments') {
    $user = currentUser($pdo);
    $data = requestBody();
    $methodName = trim((string) ($data['method'] ?? 'Transfer Bank'));
    if ($methodName === '') {
        $methodName = 'Transfer Bank';
    }

    $methodName = substr($methodName, 0, 50);
    $pdo->beginTransaction();
    try {
        $query = $pdo->prepare(
            'SELECT id, total FROM reservations WHERE id = ? AND user_id = ? AND status = "pending_payment" FOR UPDATE'
        );
        $query->execute([$data['reservation_id'] ?? '', $user['id']]);
        $reservation = $query->fetch();
        if (!$reservation) {
            $pdo->rollBack();
            respondJson(404, ['message' => 'Reservasi tidak ditemukan atau sudah dibayar.']);
        }

        if (!empty($data['simulate_fail'])) {
            $pdo->prepare('INSERT INTO payments (reservation_id, method, amount, status) VALUES (?, ?, ?, "failed")')
                ->execute([$reservation['id'], $methodName, $reservation['total']]);
            catat($pdo, $reservation['id'], $user, 'Pembayaran gagal');
            $pdo->commit();
            respondJson(402, ['message' => 'Pembayaran gagal. Silakan coba lagi.']);
        }

        $receiptCode = 'INV-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
        $query = $pdo->prepare(
            'INSERT INTO payments (reservation_id, receipt_code, method, amount, status, paid_at)
             VALUES (?, ?, ?, ?, "paid", NOW())'
        );
        $query->execute([$reservation['id'], $receiptCode, $methodName, $reservation['total']]);

        $query = $pdo->prepare('UPDATE reservations SET status = "confirmed" WHERE id = ?');
        $query->execute([$reservation['id']]);
        catat($pdo, $reservation['id'], $user, 'Pembayaran berhasil, dikonfirmasi');
        $pdo->commit();

        respondJson(201, [
            'message' => 'Pembayaran berhasil dan reservasi dikonfirmasi.',
            'receipt_code' => $receiptCode,
            'reservation_id' => $reservation['id'],
        ]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        respondJson(500, ['message' => 'Terjadi kesalahan saat memproses pembayaran.']);
    }
}

// 13. Get Payment Receipt (cetakBukti)
if ($method === 'GET' && $resource === 'payments' && ($segments[2] ?? '') === 'receipt') {
    $user = currentUser($pdo);
    $reservationId = (string) ($segments[1] ?? '');

    $query = $pdo->prepare(
        'SELECT reservations.id AS reservation_id, reservations.start_date, reservations.end_date,
                reservations.pickup_location, reservations.notes, reservations.promo_code,
                reservations.discount, reservations.total, reservations.status, reservations.user_id,
                users.name AS customer_name, users.email AS customer_email, users.phone AS customer_phone,
                vehicles.name AS vehicle_name, vehicles.plate_number, vehicles.type AS vehicle_type,
                vehicles.transmission, vehicles.seats, vehicles.price AS daily_price,
                payments.receipt_code, payments.method, payments.amount, payments.paid_at
         FROM reservations
         JOIN users ON users.id = reservations.user_id
         JOIN vehicles ON vehicles.id = reservations.vehicle_id
         LEFT JOIN payments ON payments.reservation_id = reservations.id AND payments.status = "paid"
         WHERE reservations.id = ?'
    );
    $query->execute([$reservationId]);
    $receipt = $query->fetch();

    if (!$receipt || ($receipt['user_id'] !== $user['id'] && $user['role'] !== 'admin')) {
        respondJson(404, ['message' => 'Bukti pembayaran tidak ditemukan.']);
    }

    respondJson(200, ['receipt' => $receipt]);
}

respondJson(404, ['message' => 'Endpoint API tidak ditemukan.']);
