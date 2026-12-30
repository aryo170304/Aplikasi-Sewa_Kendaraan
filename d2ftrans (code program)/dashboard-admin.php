<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';

startAppSession();

$currentUser = null;
$vehicles = [];
$reservations = [];

try {
    $pdo = getPdo();
    $currentUser = findUserByToken($pdo, bearerToken());
    if ($currentUser && $currentUser['role'] === 'admin') {
        $vehicles = $pdo->query(
            'SELECT id, name, plate_number, type, seats, transmission, price, image, popular, availability
             FROM vehicles ORDER BY id DESC'
        )->fetchAll();

        $reservations = $pdo->query(
            'SELECT reservations.id, reservations.start_date AS start, reservations.end_date AS end,
                    reservations.pickup_location AS location, reservations.notes, reservations.promo_code,
                    reservations.discount, reservations.total, reservations.status, reservations.created_at,
                    users.name AS customer_name, users.email AS customer_email, users.phone AS customer_phone,
                    vehicles.name AS vehicle_name, vehicles.plate_number, vehicles.type AS vehicle_type,
                    payments.receipt_code, payments.method AS payment_method, payments.paid_at
             FROM reservations
             JOIN users ON users.id = reservations.user_id
             JOIN vehicles ON vehicles.id = reservations.vehicle_id
             LEFT JOIN payments ON payments.reservation_id = reservations.id AND payments.status = "paid"
             ORDER BY reservations.created_at DESC'
        )->fetchAll();
    }
} catch (Throwable $e) {
    // fallback
}

if (!$currentUser || ($currentUser['role'] ?? '') !== 'admin') {
    header('Location: index.php');
    exit;
}

function formatRupiahAdm(float|int|string $value): string
{
    $cleaned = preg_replace('/[^0-9,-]/', '', (string) $value);
    $cleaned = str_replace(',', '.', $cleaned);
    return 'Rp ' . number_format((float) $cleaned, 0, ',', '.');
}

function ea(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

$totalVehicles = count($vehicles);
$availableVehicles = count(array_filter($vehicles, static fn($v) => $v['availability'] === 'available'));
$totalReservations = count($reservations);
$confirmedRevenue = array_reduce($reservations, static function ($carry, $r) {
    return in_array($r['status'], ['confirmed', 'rented', 'completed'], true) ? $carry + (float) $r['total'] : $carry;
}, 0.0);

$pageState = [
    'apiBase' => 'api/index.php',
    'user' => $currentUser,
    'vehicles' => array_map(static function ($v) {
        $v['id'] = (int) $v['id'];
        $v['seats'] = (int) $v['seats'];
        $v['price'] = (float) $v['price'];
        $v['popular'] = !empty($v['popular']);
        return $v;
    }, $vehicles),
    'reservations' => $reservations,
];
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Dashboard Admin — D2FTRANS</title>
  <link rel="icon" type="image/png" href="assets/img/favicon.png" />
  <link rel="stylesheet" href="assets/css/style.css" />
<script src="assets/js/live.js"></script>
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
      <a class="brand" href="index.php" aria-label="D2FTRANS beranda">
        <span class="brand-mark">D2F</span>
        <span>TRANS</span>
      </a>
      <nav id="mainNav">
        <a href="index.php#beranda">Beranda</a>
        <a href="index.php#kendaraan">Katalog Publik</a>
        <a href="dashboard-customer.php">Dashboard Pelanggan</a>
        <a href="dashboard-admin.php" class="nav-active">Dashboard Admin</a>
      </nav>
      <div class="header-actions">
        <span class="user-pill admin-pill">Admin: <?= ea($currentUser['name']) ?></span>
        <button id="btnDashLogout" class="logout-button" type="button">Keluar</button>
        <button id="btnMobileMenu" aria-label="Buka menu" class="menu-button" type="button">
          <span></span>
          <span></span>
        </button>
      </div>
    </header>

    <main class="dashboard-main section-pad">
      <div class="dashboard-header">
        <div>
          <p class="eyebrow">DASHBOARD ADMIN</p>
          <h1>Manajemen Armada &amp; Reservasi</h1>
          <p class="dashboard-sub">Tambah, ubah, dan hapus data kendaraan serta kelola status reservasi pelanggan.</p>
        </div>
        <div class="dash-filter-pills" id="adminMainTabs">
          <button class="active" data-tab="vehicles" type="button">Kelola Data Kendaraan</button>
          <button data-tab="reservations" type="button">Kelola Reservasi &amp; Pembayaran</button>
        </div>
      </div>

      <p style="padding:12px"><a href="jadwal.php"><b>📅 Persetujuan pesanan &amp; jadwal kendaraan</b></a></p>
      <section class="stats-grid" aria-label="Statistik admin">
        <div class="stat-card">
          <span>Total Armada</span>
          <strong id="statTotalVehicles"><?= $totalVehicles ?></strong>
        </div>
        <div class="stat-card">
          <span>Armada Tersedia</span>
          <strong id="statAvailVehicles" class="text-green"><?= $availableVehicles ?></strong>
        </div>
        <div class="stat-card">
          <span>Total Reservasi</span>
          <strong id="statTotalRes"><?= $totalReservations ?></strong>
        </div>
        <div class="stat-card">
          <span>Pendapatan Terkonfirmasi</span>
          <strong id="statRevenue" class="text-orange"><?= formatRupiahAdm($confirmedRevenue) ?></strong>
        </div>
      </section>

      <section id="panelVehicles" class="dash-panel">
        <div class="admin-layout">
          <form class="stack-form admin-form" id="adminVehicleForm">
            <h3 id="formHeading">Tambah kendaraan</h3>
            <label>Nama kendaraan<input name="name" required placeholder="Contoh: Innova Zenix" /></label>
            <label>Plat nomor<input name="plate_number" placeholder="Contoh: D 1234 ABC" /></label>
            <div class="form-grid">
              <label>Jenis
                <select name="type">
                  <option value="Mobil">Mobil</option>
                  <option value="Motor">Motor</option>
                  <option value="Bus">Bus</option>
                </select>
              </label>
              <label>Kapasitas<input min="1" name="seats" required type="number" placeholder="7" /></label>
            </div>
            <div class="form-grid">
              <label>Transmisi
                <select name="transmission">
                  <option value="Otomatis">Otomatis</option>
                  <option value="Manual">Manual</option>
                </select>
              </label>
              <label>Ketersediaan
                <select name="availability">
                  <option value="available">Tersedia</option>
                  <option value="unavailable">Tidak tersedia</option>
                </select>
              </label>
            </div>
            <label>Harga per hari<input min="1" name="price" required type="number" placeholder="450000" /></label>
            <label>URL Foto<input name="image" placeholder="https://..." /></label>
            <label class="inline-check"><input name="popular" type="checkbox" /> Tandai sebagai Favorit</label>
            <button class="primary-button" id="btnSubmitVehicle" type="submit">Tambah armada</button>
            <button class="secondary-button hidden" id="btnCancelEdit" type="button">Batal mengubah</button>
          </form>

          <div>
            <div class="dash-panel-head" style="margin-bottom: 14px;">
              <div>
                <h2>Daftar Armada Kendaraan</h2>
                <p>Klik Ubah untuk memperbarui data atau Hapus untuk menghapus armada.</p>
              </div>
              <input id="adminVehicleSearch" class="dash-search-input" type="search" placeholder="Cari kendaraan / plat..." />
            </div>
            <div id="adminVehicleList" class="admin-list" style="max-height: 560px;"></div>
          </div>
        </div>
      </section>

      <section id="panelReservations" class="dash-panel hidden">
        <div class="dash-panel-head">
          <div>
            <h2>Daftar Semua Reservasi Pelanggan</h2>
            <p>Ubah status reservasi atau lihat bukti pembayaran pelanggan.</p>
          </div>
          <div class="dash-filter-pills" id="adminResFilter">
            <button class="active" data-status="all" type="button">Semua</button>
            <button data-status="waiting_approval" type="button">Menunggu Persetujuan</button>
            <button data-status="pending_payment" type="button">Menunggu Bayar</button>
            <button data-status="confirmed" type="button">Dikonfirmasi</button>
            <button data-status="rented" type="button">Disewa</button>
            <button data-status="completed" type="button">Selesai</button>
            <button data-status="cancelled" type="button">Dibatalkan</button>
          </div>
        </div>
        <div id="adminReservationList" class="admin-res-list"></div>
      </section>
    </main>
  </div>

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

  <script id="d2f-admin-state" type="application/json"><?= json_encode($pageState, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
  <script>
    (() => {
      const stateEl = document.getElementById('d2f-admin-state');
      const data = stateEl ? JSON.parse(stateEl.textContent) : {};
      const state = {
        apiBase: data.apiBase || 'api/index.php',
        vehicles: data.vehicles || [],
        reservations: data.reservations || [],
        editingId: null,
        vehicleSearch: '',
        resFilter: 'all',
      };

      function formatRupiah(v) {
        const cleaned = String(v ?? '').replace(/[^0-9,-]/g, '').replace(',', '.');
        const num = Number(cleaned) || 0;
        return 'Rp ' + num.toLocaleString('id-ID', { maximumFractionDigits: 0 });
      }

      function esc(v) {
        return String(v ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
      }

      // Helper baru: baca input TANPA FormData, biar nggak error lagi
      function getField(form, name) {
        const el = form.querySelector('[name="' + name + '"]');
        return el ? el.value : '';
      }

      let toastTimer = null;
      function showNotice(msg) {
        const toast = document.getElementById('toast');
        document.getElementById('toastMessage').textContent = msg;
        toast.classList.remove('hidden');
        if (toastTimer) clearTimeout(toastTimer);
        toastTimer = setTimeout(() => toast.classList.add('hidden'), 3000);
      }

      async function apiRequest(route, options = {}) {
        const { authenticated = true, ...fetchOpts } = options;
        const token = sessionStorage.getItem('d2f-token');
        const [pathPart, queryPart] = route.split('?');
        const url = `${state.apiBase}?route=${encodeURIComponent(pathPart.replace(/^\/+/, ''))}${queryPart ? '&' + queryPart : ''}`;
        const res = await fetch(url, {
          ...fetchOpts,
          headers: {
            'Content-Type': 'application/json',
            ...(authenticated && token ? { Authorization: `Bearer ${token}` } : {}),
            ...(fetchOpts.headers || {}),
          },
        });
        const payload = await res.json().catch(() => ({ message: 'Respons server tidak dapat dibaca.' }));
        if (!res.ok) throw new Error(payload.message || 'Permintaan gagal diproses.');
        return payload;
      }

      function updateStats() {
        document.getElementById('statTotalVehicles').textContent = state.vehicles.length;
        document.getElementById('statAvailVehicles').textContent = state.vehicles.filter((v) => v.availability === 'available').length;
        document.getElementById('statTotalRes').textContent = state.reservations.length;
        const rev = state.reservations.reduce((acc, r) => (['confirmed', 'rented', 'completed'].includes(r.status) ? acc + Number(r.total) : acc), 0);
        document.getElementById('statRevenue').textContent = formatRupiah(rev);
      }

      function renderVehicles() {
        const listEl = document.getElementById('adminVehicleList');
        const kw = state.vehicleSearch.trim().toLowerCase();
        const filtered = state.vehicles.filter((v) =>
          !kw || v.name.toLowerCase().includes(kw) || (v.plate_number || '').toLowerCase().includes(kw) || v.type.toLowerCase().includes(kw)
        );

        if (filtered.length === 0) {
          listEl.innerHTML = '<p style="color:#7a838e;font-size:13px;padding:16px 0;">Tidak ada kendaraan yang cocok.</p>';
          return;
        }

        listEl.innerHTML = filtered.map((v) => `
          <div>
            <img alt="${esc(v.name)}" src="${esc(v.image)}" />
            <div>
              <strong>${esc(v.name)} ${v.availability === 'unavailable' ? '<span style="color:#c54b46;">(Nonaktif)</span>' : ''}</strong>
              <span>${esc(v.type)} • ${v.seats} kursi • ${esc(v.transmission)} • ${formatRupiah(v.price)} ${v.plate_number ? '• ' + esc(v.plate_number) : ''}</span>
            </div>
            <button data-edit-id="${v.id}" type="button">Ubah</button>
            <button class="danger" data-delete-id="${v.id}" type="button">Hapus</button>
          </div>
        `).join('');

        document.querySelectorAll('[data-edit-id]').forEach((btn) => {
          btn.onclick = () => startEdit(Number(btn.dataset.editId));
        });
        document.querySelectorAll('[data-delete-id]').forEach((btn) => {
          btn.onclick = () => deleteVehicle(Number(btn.dataset.deleteId));
        });
      }

      function startEdit(id) {
        const v = state.vehicles.find((item) => item.id === id);
        if (!v) return;
        state.editingId = id;
        const form = document.getElementById('adminVehicleForm');
        if (!form) return;
        // Pakai getField juga biar konsisten, nggak pake form.name langsung
        const setVal = (name, val) => {
          const el = form.querySelector('[name="' + name + '"]');
          if (el) {
            if (el.type === 'checkbox') el.checked = Boolean(val);
            else el.value = val ?? '';
          }
        };
        setVal('name', v.name);
        setVal('plate_number', v.plate_number || '');
        setVal('type', v.type);
        setVal('seats', v.seats);
        setVal('transmission', v.transmission);
        setVal('availability', v.availability || 'available');
        setVal('price', v.price);
        setVal('image', v.image || '');
        setVal('popular', v.popular);
        document.getElementById('formHeading').textContent = 'Ubah kendaraan';
        document.getElementById('btnSubmitVehicle').textContent = 'Simpan perubahan';
        document.getElementById('btnCancelEdit').classList.remove('hidden');
      }

      function resetForm() {
        state.editingId = null;
        const form = document.getElementById('adminVehicleForm');
        if (form) form.reset();
        document.getElementById('formHeading').textContent = 'Tambah kendaraan';
        document.getElementById('btnSubmitVehicle').textContent = 'Tambah armada';
        document.getElementById('btnCancelEdit').classList.add('hidden');
      }

      async function reloadVehicles() {
        const res = await apiRequest('vehicles?include_unavailable=1');
        state.vehicles = (res.vehicles || []).map((v) => ({
          ...v,
          id: Number(v.id),
          seats: Number(v.seats),
          price: Number(v.price),
          popular: Boolean(Number(v.popular)),
        }));
        renderVehicles();
        updateStats();
      }

      async function deleteVehicle(id) {
        if (!confirm('Yakin mau hapus kendaraan ini?')) return;
        try {
          const res = await apiRequest(`vehicles/${id}`, { method: 'DELETE' });
          showNotice(res.message);
          if (state.editingId === id) resetForm();
          await reloadVehicles();
        } catch (err) {
          showNotice(err.message);
        }
      }

      function renderReservations() {
        const listEl = document.getElementById('adminReservationList');
        const filtered = state.reservations.filter((r) => state.resFilter === 'all' || r.status === state.resFilter);
        if (filtered.length === 0) {
          listEl.innerHTML = '<p style="color:#7a838e;font-size:13px;padding:16px 0;">Belum ada reservasi pada kategori ini.</p>';
          return;
        }

        listEl.innerHTML = filtered.map((r) => `
          <article class="admin-res-row">
            <div>
              <strong>${esc(r.id)} — ${esc(r.vehicle_name)} ${r.plate_number ? '(' + esc(r.plate_number) + ')' : ''}</strong>
              <span>Pelanggan: ${esc(r.customer_name)} • ${esc(r.customer_phone)} • ${esc(r.customer_email)}</span>
              <span>${esc(r.location)} • ${esc(r.start)} s/d ${esc(r.end)} • Total: ${formatRupiah(r.total)} ${r.receipt_code ? '• Invoice: ' + esc(r.receipt_code) : ''}</span>
            </div>
            <div class="admin-res-controls">
              <select data-status-id="${esc(r.id)}">${d2fOpsi(r.status)}</select>
              ${['confirmed','rented','completed'].includes(r.status) ? `<button class="mini-btn" data-receipt-id="${esc(r.id)}" type="button">Bukti</button>` : ''}
            </div>
          </article>
        `).join('');

        document.querySelectorAll('[data-status-id]').forEach((sel) => {
          sel.onchange = async () => {
            try {
              const res = await apiRequest(`reservations/${sel.dataset.statusId}/status`, {
                method: 'PUT',
                body: JSON.stringify({ status: sel.value }),
              });
              showNotice(res.message);
              const target = state.reservations.find((r) => r.id === sel.dataset.statusId);
              if (target) target.status = sel.value;
              renderReservations();
              updateStats();
            } catch (err) {
              renderReservations();
              showNotice(err.message);
            }
          };
        });

        document.querySelectorAll('[data-receipt-id]').forEach((btn) => {
          btn.onclick = () => openReceiptModal(btn.dataset.receiptId);
        });
      }

      async function openReceiptModal(id) {
        try {
          const res = await apiRequest(`payments/${id}/receipt`);
          const rec = res.receipt;
          document.getElementById('modalTitle').textContent = 'Bukti Pembayaran';
          document.getElementById('modalSubtitle').textContent = `Kode Invoice: ${rec.receipt_code || '-'}`;
          document.getElementById('modalBody').innerHTML = `
            <div id="receiptModal">
              <div class="receipt-box">
                <div class="receipt-row"><span>ID Reservasi</span><strong>${esc(rec.reservation_id)}</strong></div>
                <div class="receipt-row"><span>Pelanggan</span><strong>${esc(rec.customer_name)} (${esc(rec.customer_phone)})</strong></div>
                <div class="receipt-row"><span>Kendaraan</span><strong>${esc(rec.vehicle_name)} (${esc(rec.plate_number || '-')})</strong></div>
                <div class="receipt-row"><span>Periode Sewa</span><strong>${esc(rec.start_date)} s/d ${esc(rec.end_date)}</strong></div>
                <div class="receipt-row"><span>Lokasi Ambil</span><strong>${esc(rec.pickup_location)}</strong></div>
                <div class="receipt-row"><span>Metode Bayar</span><strong>${esc(rec.method || '-')}</strong></div>
                <div class="receipt-row"><span>Total Dibayar</span><strong>${formatRupiah(rec.total)}</strong></div>
                <div class="receipt-row"><span>Waktu Bayar</span><strong>${esc(rec.paid_at || '-')}</strong></div>
              </div>
              <div class="form-grid no-print">
                <button class="secondary-button" id="btnCloseRec" type="button">Tutup</button>
                <button class="primary-button" id="btnPrintRec" type="button">Cetak Bukti</button>
              </div>
            </div>
          `;
          document.getElementById('modalBackdrop').classList.remove('hidden');
          document.getElementById('btnCloseRec').onclick = () => document.getElementById('modalBackdrop').classList.add('hidden');
          document.getElementById('btnPrintRec').onclick = () => { location.href = 'struk.php?id=' + encodeURIComponent(id); };
        } catch (err) {
          showNotice(err.message);
        }
      }

      // === REVISI FINAL: TANPA FormData, TANPA e.target ===
      const adminForm = document.getElementById('adminVehicleForm');
      if (adminForm) {
        adminForm.onsubmit = async (e) => {
          e.preventDefault();
          const form = adminForm;
          const btn = document.getElementById('btnSubmitVehicle');
          const popularEl = form.querySelector('input[name="popular"]');

          const payload = {
            name: String(getField(form, 'name') || '').trim(),
            plate_number: String(getField(form, 'plate_number') || '').trim().toUpperCase(),
            type: getField(form, 'type'),
            seats: Number(String(getField(form, 'seats') || '').replace(/[^0-9]/g, '')),
            transmission: getField(form, 'transmission'),
            availability: getField(form, 'availability'),
            price: Number(String(getField(form, 'price') || '').replace(/[^0-9]/g, '')),
            image: String(getField(form, 'image') || '').trim(),
            popular: popularEl ? popularEl.checked : false,
          };

          if (!payload.name) return showNotice('Nama kendaraan wajib diisi.');
          if (!payload.seats || payload.seats < 1) return showNotice('Kapasitas harus diisi minimal 1.');
          if (!payload.price || payload.price < 1) return showNotice('Harga harus diisi minimal 1.');

          const oldText = btn ? btn.textContent : '';
          if (btn) {
            btn.disabled = true;
            btn.textContent = 'Menyimpan...';
          }

          try {
            const res = await apiRequest(state.editingId ? `vehicles/${state.editingId}` : 'vehicles', {
              method: state.editingId ? 'PUT' : 'POST',
              body: JSON.stringify(payload),
            });
            showNotice(res.message);
            resetForm();
            await reloadVehicles();
          } catch (err) {
            showNotice(err.message);
            console.error('ADMIN FORM ERROR:', err);
          } finally {
            if (btn) {
              btn.disabled = false;
              if (state.editingId === null) {
                btn.textContent = 'Tambah armada';
              } else {
                btn.textContent = oldText || 'Simpan perubahan';
              }
            }
          }
        };
      }

      document.getElementById('btnCancelEdit').onclick = resetForm;
      document.getElementById('adminVehicleSearch').oninput = (e) => {
        state.vehicleSearch = e.target.value;
        renderVehicles();
      };

      document.querySelectorAll('#adminMainTabs button').forEach((btn) => {
        btn.onclick = () => {
          document.querySelectorAll('#adminMainTabs button').forEach((b) => b.classList.remove('active'));
          btn.classList.add('active');
          const tab = btn.dataset.tab;
          document.getElementById('panelVehicles').classList.toggle('hidden', tab !== 'vehicles');
          document.getElementById('panelReservations').classList.toggle('hidden', tab !== 'reservations');
        };
      });

      document.querySelectorAll('#adminResFilter button').forEach((btn) => {
        btn.onclick = () => {
          document.querySelectorAll('#adminResFilter button').forEach((b) => b.classList.remove('active'));
          btn.classList.add('active');
          state.resFilter = btn.dataset.status || 'all';
          renderReservations();
        };
      });

      document.getElementById('btnMobileMenu').onclick = () => {
        document.getElementById('mainNav').classList.toggle('nav-open');
      };
      document.getElementById('modalCloseBtn').onclick = () => document.getElementById('modalBackdrop').classList.add('hidden');
      document.getElementById('modalBackdrop').onmousedown = (e) => {
        if (e.target.id === 'modalBackdrop') document.getElementById('modalBackdrop').classList.add('hidden');
      };
      document.getElementById('btnDashLogout').onclick = async () => {
        try { await apiRequest('logout', { method: 'POST' }); } catch {}
        sessionStorage.removeItem('d2f-token');
        sessionStorage.removeItem('d2f-user');
        window.location.href = 'index.php';
      };

      window.d2fRefresh = async () => {
        state.reservations = (await apiRequest('reservations?scope=all')).reservations;
        renderReservations();
        updateStats();
      };
      renderVehicles();
      renderReservations();
      updateStats();
    })();
  </script>
</body>
</html>