<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';

startAppSession();

$fallbackVehicles = [
    [
        'id' => 1,
        'name' => 'Toyota Avanza',
        'plate_number' => 'D 1420 FTR',
        'type' => 'Mobil',
        'seats' => 7,
        'transmission' => 'Otomatis',
        'price' => 425000,
        'image' => 'https://images.unsplash.com/photo-1549317661-bd32c8ce0db2?auto=format&fit=crop&w=900&q=80',
        'popular' => 1,
        'availability' => 'available',
    ],
    [
        'id' => 2,
        'name' => 'Honda PCX 160',
        'plate_number' => 'D 4812 PCX',
        'type' => 'Motor',
        'seats' => 2,
        'transmission' => 'Otomatis',
        'price' => 125000,
        'image' => 'https://images.unsplash.com/photo-1558981806-ec527fa84c39?auto=format&fit=crop&w=900&q=80',
        'popular' => 0,
        'availability' => 'available',
    ],
    [
        'id' => 3,
        'name' => 'Hiace Commuter',
        'plate_number' => 'D 7710 HCE',
        'type' => 'Bus',
        'seats' => 15,
        'transmission' => 'Manual',
        'price' => 1350000,
        'image' => 'https://images.unsplash.com/photo-1544620347-c4fd4a3d5957?auto=format&fit=crop&w=900&q=80',
        'popular' => 1,
        'availability' => 'available',
    ],
    [
        'id' => 4,
        'name' => 'Honda Brio',
        'plate_number' => 'D 1908 BRIO',
        'type' => 'Mobil',
        'seats' => 5,
        'transmission' => 'Otomatis',
        'price' => 350000,
        'image' => 'https://images.unsplash.com/photo-1502877338535-766e1452684a?auto=format&fit=crop&w=900&q=80',
        'popular' => 0,
        'availability' => 'available',
    ],
    [
        'id' => 5,
        'name' => 'Yamaha NMAX',
        'plate_number' => 'D 3321 NMX',
        'type' => 'Motor',
        'seats' => 2,
        'transmission' => 'Otomatis',
        'price' => 140000,
        'image' => 'https://images.unsplash.com/photo-1609630875171-b1321377ee65?auto=format&fit=crop&w=900&q=80',
        'popular' => 0,
        'availability' => 'available',
    ],
    [
        'id' => 6,
        'name' => 'Medium Bus 33',
        'plate_number' => 'D 8801 BUS',
        'type' => 'Bus',
        'seats' => 33,
        'transmission' => 'Manual',
        'price' => 2450000,
        'image' => 'https://images.unsplash.com/photo-1494515843206-f3117d3f51b7?auto=format&fit=crop&w=900&q=80',
        'popular' => 0,
        'availability' => 'available',
    ],
];

$dbOnline = true;
$vehicles = $fallbackVehicles;
$currentUser = null;

try {
    $pdo = getPdo();
    $rows = $pdo->query(
        'SELECT id, name, plate_number, type, seats, transmission, price, image, popular, availability
         FROM vehicles WHERE availability = "available" ORDER BY popular DESC, id DESC'
    )->fetchAll();
    if ($rows) {
        $vehicles = $rows;
    }
    $currentUser = findUserByToken($pdo, bearerToken());
} catch (Throwable $e) {
    $dbOnline = false;
}

$today = date('Y-m-d');
$tomorrow = date('Y-m-d', strtotime('+1 day'));

function formatRupiahPhp(float|int|string $value): string
{
    return 'Rp ' . number_format((float) $value, 0, ',', '.');
}

function e(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

$initialState = [
    'apiBase' => 'api/index.php',
    'dbOnline' => $dbOnline,
    'today' => $today,
    'tomorrow' => $tomorrow,
    'user' => $currentUser,
    'vehicles' => array_map(static function (array $v): array {
        $v['id'] = (int) $v['id'];
        $v['seats'] = (int) $v['seats'];
        $v['price'] = (float) $v['price'];
        $v['popular'] = !empty($v['popular']);
        return $v;
    }, $vehicles),
];
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>D2FTRANS — Reservasi &amp; Sewa Kendaraan</title>
  <link rel="icon" type="image/png" href="assets/img/favicon.png" />
  <link rel="stylesheet" href="assets/css/style.css" />
  <link rel="stylesheet" href="assets/css/mobile.css" />
</head>
<body>
  <div class="app-shell">
    <div id="toast" class="toast hidden" role="status" aria-live="polite">
      <span>
        <svg aria-hidden="true" fill="none" height="18" viewBox="0 0 24 24" width="18">
          <path d="m5 12 4 4L19 6" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" />
        </svg>
      </span>
      <div id="toastMessage"></div>
    </div>

    <header class="site-header">
      <a class="brand" href="#beranda" aria-label="D2FTRANS beranda">
        <span class="brand-mark">D2F</span>
        <span>TRANS</span>
      </a>
      <nav id="mainNav">
        <a href="#beranda">Beranda</a>
        <a href="#kendaraan">Kendaraan</a>
        <a href="#cara-kerja">Cara Sewa</a>
        <a href="#kontak">Bantuan</a>
      </nav>
      <div class="header-actions">
        <a id="btnAdminPanel" href="dashboard-admin.php" class="text-button desktop-only <?= ($currentUser['role'] ?? '') === 'admin' ? '' : 'hidden' ?>">Dashboard Admin</a>
        <button id="btnLoginOpen" class="text-button <?= $currentUser ? 'hidden' : '' ?>" type="button">Masuk</button>
        <button id="btnPrimaryAuth" class="login-button" type="button">
          <svg aria-hidden="true" fill="none" height="20" viewBox="0 0 24 24" width="20">
            <circle cx="12" cy="8" r="4" stroke="currentColor" stroke-width="1.8" />
            <path d="M4.5 21a7.5 7.5 0 0 1 15 0" stroke="currentColor" stroke-width="1.8" />
          </svg>
          <span id="btnPrimaryAuthLabel"><?= $currentUser ? 'Dashboard Saya' : 'Daftar' ?></span>
        </button>
        <button id="btnLogout" class="logout-button <?= $currentUser ? '' : 'hidden' ?>" type="button">Keluar</button>
        <button id="btnMobileMenu" aria-label="Buka menu" class="menu-button" type="button">
          <span></span>
          <span></span>
        </button>
      </div>
    </header>

    <main>
      <?php if (!$dbOnline): ?>
      <div class="api-alert" id="dbAlert">
        Database MySQL belum terhubung. Impor <strong>database.sql</strong> ke phpMyAdmin dan periksa <strong>config.php</strong>.
      </div>
      <?php endif; ?>

      <section class="hero" id="beranda">
        <img alt="Armada kendaraan D2FTRANS" class="hero-image" src="assets/img/d2ftrans-hero.png" />
        <div class="hero-shade"></div>
        <div class="hero-content">
          <p class="hero-label"><span></span> Solusi perjalanan tanpa ribet</p>
          <h1>Satu tempat untuk<br />setiap <em>perjalanan.</em></h1>
          <p class="hero-copy">
            Sewa motor, mobil, hingga bus dengan armada terawat, harga transparan, dan proses
            reservasi yang cepat.
          </p>
          <div class="hero-proof">
            <div><strong>150+</strong><span>Armada siap jalan</span></div>
            <div><strong>4.9/5</strong><span>Rating pelanggan</span></div>
            <div><strong>24/7</strong><span>Layanan bantuan</span></div>
          </div>
        </div>
      </section>

      <section class="services" id="beranda"><button type="button" data-go="Mobil"><i>🚗</i>Sewa Mobil</button><button type="button" data-go="Motor"><i>🛵</i>Sewa Motor</button><button type="button" data-go="Bus"><i>🚌</i>Sewa Bus</button><button type="button" data-go="Semua"><i>🧭</i>Semua Armada</button><button type="button" data-go="orders"><i>🧾</i>Pesanan</button><button type="button" data-go="help"><i>💬</i>Bantuan</button></section>

      <section class="search-panel" aria-label="Cari kendaraan">
        <div class="search-field location-field">
          <svg aria-hidden="true" fill="none" height="20" viewBox="0 0 24 24" width="20">
            <path d="M20 10c0 5-8 11-8 11S4 15 4 10a8 8 0 1 1 16 0Z" stroke="currentColor" stroke-width="1.8" />
            <circle cx="12" cy="10" r="2.5" stroke="currentColor" stroke-width="1.8" />
          </svg>
          <label>
            <span>Lokasi pengambilan</span>
            <select id="searchLocation">
              <option value="Bandung">Bandung</option>
              <option value="Jakarta">Jakarta</option>
              <option value="Yogyakarta">Yogyakarta</option>
              <option value="Surabaya">Surabaya</option>
              <option value="Bali">Bali</option>
            </select>
          </label>
        </div>
        <div class="search-field">
          <svg aria-hidden="true" fill="none" height="20" viewBox="0 0 24 24" width="20">
            <rect x="3" y="5" width="18" height="16" rx="2" stroke="currentColor" stroke-width="1.8" />
            <path d="M8 3v4M16 3v4M3 10h18" stroke="currentColor" stroke-width="1.8" />
          </svg>
          <label>
            <span>Tanggal mulai</span>
            <input id="searchStart" min="<?= e($today) ?>" type="date" value="<?= e($today) ?>" />
          </label>
        </div>
        <div class="search-field">
          <svg aria-hidden="true" fill="none" height="20" viewBox="0 0 24 24" width="20">
            <rect x="3" y="5" width="18" height="16" rx="2" stroke="currentColor" stroke-width="1.8" />
            <path d="M8 3v4M16 3v4M3 10h18" stroke="currentColor" stroke-width="1.8" />
          </svg>
          <label>
            <span>Tanggal kembali</span>
            <input id="searchEnd" min="<?= e($today) ?>" type="date" value="<?= e($tomorrow) ?>" />
          </label>
        </div>
        <button id="btnSearchVehicles" class="search-button" type="button">
          Cari kendaraan
          <svg aria-hidden="true" fill="none" height="18" viewBox="0 0 24 24" width="18">
            <path d="m5 12 14 0m-5-5 5 5-5 5" stroke="currentColor" stroke-linecap="round" stroke-width="1.8" />
          </svg>
        </button>
      </section>

      <section class="strip"><h2>Spesial promo</h2><div class="slider"><button type="button" class="promo" data-title="Diskon 15%" data-text="Kode D2FPERTAMA untuk reservasi pertama"><b>Diskon 15%</b><span>Kode D2FPERTAMA untuk reservasi pertama</span></button><button type="button" class="promo" data-title="Liburan rombongan" data-text="Hiace dan bus 33 kursi siap jalan"><b>Liburan rombongan</b><span>Hiace dan bus 33 kursi siap jalan</span></button><button type="button" class="promo" data-title="Motor harian" data-text="Mulai Rp 125.000 per hari"><b>Motor harian</b><span>Mulai Rp 125.000 per hari</span></button></div></section>

      <section class="catalog section-pad" id="kendaraan">
        <div class="section-heading">
          <div>
            <p class="eyebrow">PILIHAN ARMADA</p>
            <h2>Kendaraan untuk setiap kebutuhan</h2>
          </div>
          <p>Dari perjalanan sendiri hingga rombongan besar, pilih kendaraan terbaik yang sudah lolos inspeksi.</p>
        </div>
        <div class="filter-bar">
          <div class="filter-row" id="categoryFilterRow">
            <button class="active" data-category="Semua" type="button">Semua</button>
            <button data-category="Mobil" type="button">Mobil</button>
            <button data-category="Motor" type="button">Motor</button>
            <button data-category="Bus" type="button">Bus</button>
          </div>
          <label class="catalog-search">
            <svg aria-hidden="true" fill="none" height="16" viewBox="0 0 24 24" width="16">
              <circle cx="11" cy="11" r="7" stroke="currentColor" stroke-width="1.8" />
              <path d="m20 20-3.5-3.5" stroke="currentColor" stroke-linecap="round" stroke-width="1.8" />
            </svg>
            <input id="catalogSearchInput" type="search" placeholder="Cari nama, transmisi, plat..." />
          </label>
        </div>

        <div class="vehicle-grid" id="vehicleGrid">
          <?php foreach ($vehicles as $vehicle): ?>
          <article class="vehicle-card" data-vehicle-id="<?= (int) $vehicle['id'] ?>">
            <div class="vehicle-image-wrap">
              <img alt="<?= e((string) $vehicle['name']) ?>" src="<?= e((string) $vehicle['image']) ?>" />
              <span class="vehicle-type"><?= e((string) $vehicle['type']) ?></span>
              <?php if (!empty($vehicle['popular'])): ?>
              <span class="popular-badge">Favorit</span>
              <?php endif; ?>
            </div>
            <div class="vehicle-body">
              <div class="vehicle-title">
                <h3><?= e((string) $vehicle['name']) ?></h3>
                <div class="rating">★ <span>4.9</span></div>
              </div>
              <div class="vehicle-specs">
                <span><?= (int) $vehicle['seats'] ?> kursi</span>
                <span><?= e((string) $vehicle['transmission']) ?></span>
                <span><?= !empty($vehicle['plate_number']) ? e((string) $vehicle['plate_number']) : 'Termasuk asuransi' ?></span>
              </div>
              <div class="vehicle-footer">
                <div>
                  <span>Mulai dari</span>
                  <strong><?= formatRupiahPhp($vehicle['price']) ?></strong>
                  <small>/ hari</small>
                </div>
                <button class="btn-select-vehicle" data-id="<?= (int) $vehicle['id'] ?>" type="button">Pilih</button>
              </div>
            </div>
          </article>
          <?php endforeach; ?>
        </div>
      </section>

      <section class="steps section-pad" id="cara-kerja">
        <div class="section-heading centered">
          <div>
            <p class="eyebrow">MUDAH &amp; CEPAT</p>
            <h2>Tiga langkah, langsung berangkat</h2>
          </div>
        </div>
        <div class="steps-grid">
          <div class="step-card">
            <span>01</span>
            <h3>Pilih kendaraan</h3>
            <p>Tentukan lokasi, tanggal, dan armada yang paling sesuai.</p>
          </div>
          <div class="step-card">
            <span>02</span>
            <h3>Lengkapi reservasi</h3>
            <p>Masuk, isi data singkat, lalu pilih metode pembayaran.</p>
          </div>
          <div class="step-card">
            <span>03</span>
            <h3>Ambil &amp; berkendara</h3>
            <p>Tunjukkan bukti reservasi dan kendaraan siap digunakan.</p>
          </div>
        </div>
      </section>

      <section class="promo section-pad">
        <div>
          <p class="eyebrow">PERJALANAN LEBIH HEMAT</p>
          <h2>Diskon 15% untuk<br />reservasi pertama.</h2>
          <p>Gunakan kode <strong>D2FPERTAMA</strong> saat pembayaran.</p>
        </div>
        <button id="btnPromoCta" type="button">
          Lihat kendaraan
          <svg aria-hidden="true" fill="none" height="18" viewBox="0 0 24 24" width="18">
            <path d="m5 12 14 0m-5-5 5 5-5 5" stroke="currentColor" stroke-linecap="round" stroke-width="1.8" />
          </svg>
        </button>
      </section>
    <section class="strip"><h2>Kenapa D2F Trans?</h2><div class="slider"><div class="why"><i>🧑‍✈️</i><b>Armada diperiksa rutin</b></div><div class="why"><i>📅</i><b>Cek jadwal otomatis</b></div><div class="why"><i>🧾</i><b>Bukti bayar digital</b></div><div class="why"><i>💳</i><b>Pembayaran nontunai</b></div></div></section>
    </main>

    <footer id="kontak">
      <div class="footer-top">
        <div>
          <a class="brand brand-light" href="#beranda"><span class="brand-mark">D2F</span><span>TRANS</span></a>
          <p>Partner perjalanan yang aman,<br />nyaman, dan dapat diandalkan.</p>
        </div>
        <div>
          <strong>Jelajahi</strong>
          <a href="#kendaraan">Kendaraan</a>
          <a href="#cara-kerja">Cara Sewa</a>
          <button id="btnFooterOrders" type="button">Cek Reservasi</button>
        </div>
        <div>
          <strong>Bantuan</strong>
          <a href="mailto:halo@d2ftrans.id">halo@d2ftrans.id</a>
          <a href="tel:+62222026777">(022) 2026 777</a>
          <span>Setiap hari, 24 jam</span>
        </div>
      </div>
      <div class="footer-bottom">
        <span>© 2026 D2FTRANS. Tugas perancangan sistem informasi.</span>
        <span>Bandung, Indonesia</span>
      </div>
    </footer>
  </div>

  <!-- Modal Backdrop & Dialogs -->
  <div id="modalBackdrop" class="modal-backdrop hidden">
    <section id="modalCard" aria-modal="true" class="modal-card" role="dialog">
      <button id="modalCloseBtn" aria-label="Tutup" class="modal-close" type="button">
        <svg aria-hidden="true" fill="none" height="20" viewBox="0 0 24 24" width="20">
          <path d="m6 6 12 12M18 6 6 18" stroke="currentColor" stroke-linecap="round" stroke-width="2" />
        </svg>
      </button>
      <div class="modal-heading">
        <p class="eyebrow">D2FTRANS</p>
        <h2 id="modalTitle">Judul</h2>
        <p id="modalSubtitle"></p>
      </div>
      <div id="modalBody"></div>
    </section>
  </div>

  <nav class="bottom-nav"><button data-go="home" type="button"><i>🏠</i>Beranda</button><button data-go="orders" type="button"><i>🧾</i>Pesanan</button><button data-go="Semua" type="button" class="fab"><i>🔑</i>Sewa</button><button data-go="help" type="button"><i>💬</i>Bantuan</button><button data-go="account" type="button"><i>👤</i>Akun</button></nav>
  <div id="pop" class="pop" hidden><div role="dialog" aria-modal="true"><h3></h3><p></p><button type="button">Mengerti</button></div></div>
  <script id="d2f-state" type="application/json"><?= json_encode($initialState, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
  <script src="assets/js/live.js"></script>
<script src="assets/js/app.js"></script>
  <script src="assets/js/fx.js"></script>
</body>
</html>
