(() => {
  const stateEl = document.getElementById('d2f-state');
  const initialState = stateEl ? JSON.parse(stateEl.textContent) : {};

  if (!initialState.user) { sessionStorage.removeItem('d2f-token'); sessionStorage.removeItem('d2f-user'); }

  const state = {
    apiBase: initialState.apiBase || 'api/index.php',
    today: initialState.today || new Date().toISOString().slice(0, 10),
    tomorrow: initialState.tomorrow || new Date(Date.now() + 86400000).toISOString().slice(0, 10),
    user: initialState.user || null,
    vehicles: initialState.vehicles || [],
    reservations: [],
    adminReservations: [],
    category: 'Semua',
    keyword: '',
    location: 'Bandung',
    start: initialState.today || new Date().toISOString().slice(0, 10),
    end: initialState.tomorrow || new Date(Date.now() + 86400000).toISOString().slice(0, 10),
    selectedVehicle: null,
    editingVehicle: null,
    pendingReservationId: '',
    pendingReservationTotal: 0,
    adminTab: 'vehicles',
  };

  function getStoredUser() {
    try {
      const raw = sessionStorage.getItem('d2f-user');
      return raw ? JSON.parse(raw) : null;
    } catch {
      return null;
    }
  }

  function saveSession(token, user) {
    sessionStorage.setItem('d2f-token', token);
    sessionStorage.setItem('d2f-user', JSON.stringify(user));
    state.user = user;
    syncHeader();
  }

  function clearSession() {
    sessionStorage.removeItem('d2f-token');
    sessionStorage.removeItem('d2f-user');
    state.user = null;
    state.reservations = [];
    syncHeader();
  }

  // === REVISI 1: formatRupiah anti Rp 0 ===
  function formatRupiah(value) {
    const cleaned = String(value ?? '')
      .replace(/[^0-9,-]/g, '')
      .replace(',', '.');
    const num = Number(cleaned) || 0;
    return 'Rp ' + num.toLocaleString('id-ID', { maximumFractionDigits: 0 });
  }

  function escapeHtml(value) {
    return String(value ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  let toastTimer = null;
  function showNotice(message) {
    const toast = document.getElementById('toast');
    const msgEl = document.getElementById('toastMessage');
    if (!toast || !msgEl) return;
    msgEl.textContent = message;
    toast.classList.remove('hidden');
    if (toastTimer) clearTimeout(toastTimer);
    toastTimer = setTimeout(() => toast.classList.add('hidden'), 3000);
  }

  async function apiRequest(route, options = {}) {
    const { authenticated = false, ...fetchOpts } = options;
    const token = sessionStorage.getItem('d2f-token');
    const separator = route.includes('?') ? '&' : '?';
    const [pathPart, queryPart] = route.split('?');
    const cleanRoute = pathPart.replace(/^\/+/, '');
    const url = `${state.apiBase}?route=${encodeURIComponent(cleanRoute)}${queryPart ? '&' + queryPart : ''}`;

    const headers = {
      'Content-Type': 'application/json',
      ...(authenticated && token ? { Authorization: `Bearer ${token}` } : {}),
      ...(fetchOpts.headers || {}),
    };

    const response = await fetch(url, { ...fetchOpts, headers });
    const payload = await response.json().catch(() => ({
      message: 'Respons server tidak dapat dibaca.',
    }));

    if (!response.ok) {
      throw new Error(payload.message || 'Permintaan gagal diproses.');
    }
    return payload;
  }

  function syncHeader() {
    const btnAdmin = document.getElementById('btnAdminPanel');
    const btnLogin = document.getElementById('btnLoginOpen');
    const btnPrimaryLabel = document.getElementById('btnPrimaryAuthLabel');
    const btnLogout = document.getElementById('btnLogout');

    if (state.user) {
      btnLogin.classList.add('hidden');
      btnLogout.classList.remove('hidden');
      btnPrimaryLabel.textContent = 'Dashboard Saya';
      if (state.user.role === 'admin') {
        btnAdmin.classList.remove('hidden');
      } else {
        btnAdmin.classList.add('hidden');
      }
    } else {
      btnLogin.classList.remove('hidden');
      btnLogout.classList.add('hidden');
      btnAdmin.classList.add('hidden');
      btnPrimaryLabel.textContent = 'Daftar';
    }
  }

  async function loadVehicles(checkDates = false) {
    try {
      const params = new URLSearchParams();
      if (state.category && state.category !== 'Semua') params.set('type', state.category);
      if (state.keyword.trim()) params.set('q', state.keyword.trim());
      if (checkDates && state.start && state.end) {
        params.set('start', state.start);
        params.set('end', state.end);
      }
      const query = params.toString();
      const result = await apiRequest(`vehicles${query ? '?' + query : ''}`);
      state.vehicles = (result.vehicles || []).map((v) => ({
        ...v,
        id: Number(v.id),
        seats: Number(v.seats),
        price: Number(v.price),
        popular: Boolean(Number(v.popular)),
        is_booked: Boolean(v.is_booked),
      }));
      renderVehicleGrid();
    } catch (error) {
      renderVehicleGrid();
    }
  }

  function renderVehicleGrid() {
    const grid = document.getElementById('vehicleGrid');
    if (!grid) return;

    const list = state.vehicles.filter((v) => {
      const catOk = state.category === 'Semua' || v.type === state.category;
      const kw = state.keyword.trim().toLowerCase();
      const kwOk =
        !kw ||
        v.name.toLowerCase().includes(kw) ||
        v.transmission.toLowerCase().includes(kw) ||
        (v.plate_number || '').toLowerCase().includes(kw);
      return catOk && kwOk;
    });

    if (list.length === 0) {
      grid.innerHTML = `
        <div class="empty-state" style="grid-column: 1 / -1;">
          <h3>Armada tidak ditemukan</h3>
          <p>Coba ubah kategori atau kata kunci pencarian Anda.</p>
        </div>
      `;
      return;
    }

    grid.innerHTML = list
      .map(
        (v) => `
      <article class="vehicle-card" data-vehicle-id="${v.id}">
        <div class="vehicle-image-wrap">
          <img alt="${escapeHtml(v.name)}" src="${escapeHtml(v.image)}" />
          <span class="vehicle-type">${escapeHtml(v.type)}</span>
          ${v.popular ? '<span class="popular-badge">Favorit</span>' : ''}
          ${v.is_booked ? '<span class="vehicle-booked-badge">Terpesan pada tanggal ini</span>' : ''}
        </div>
        <div class="vehicle-body">
          <div class="vehicle-title">
            <h3>${escapeHtml(v.name)}</h3>
            <div class="rating">★ <span>4.9</span></div>
          </div>
          <div class="vehicle-specs">
            <span>${v.seats} kursi</span>
            <span>${escapeHtml(v.transmission)}</span>
            <span>${v.plate_number ? escapeHtml(v.plate_number) : 'Termasuk asuransi'}</span>
          </div>
          <div class="vehicle-footer">
            <div>
              <span>Mulai dari</span>
              <strong>${formatRupiah(v.price)}</strong>
              <small>/ hari</small>
            </div>
            <button class="btn-select-vehicle" data-id="${v.id}" type="button" ${v.is_booked ? 'disabled' : ''}>
              ${v.is_booked ? 'Terpesan' : 'Pilih'}
            </button>
          </div>
        </div>
      </article>
    `,
      )
      .join('');
  }

  async function loadReservations() {
    if (!state.user) return [];
    const result = await apiRequest('reservations', { authenticated: true });
    state.reservations = result.reservations || [];
    return state.reservations;
  }

  function openModal(title, subtitle, bodyHtml, wide = false) {
    const backdrop = document.getElementById('modalBackdrop');
    const card = document.getElementById('modalCard');
    document.getElementById('modalTitle').textContent = title;
    document.getElementById('modalSubtitle').textContent = subtitle || '';
    document.getElementById('modalBody').innerHTML = bodyHtml;
    card.classList.toggle('modal-wide', Boolean(wide));
    backdrop.classList.remove('hidden');
  }

  function closeModal() {
    document.getElementById('modalBackdrop').classList.add('hidden');
    state.editingVehicle = null;
  }

  function openLoginModal() {
    openModal(
      'Selamat datang',
      'Masuk untuk melanjutkan reservasi Anda.',
      `
      <form class="stack-form" id="loginForm">
        <label>Email<input name="email" required type="email" placeholder="nama@email.com" /></label>
        <label>Password<input name="password" required minlength="6" type="password" placeholder="Minimal 6 karakter" /></label>
        <button class="primary-button" type="submit">Masuk ke akun</button>
        <p class="form-note">Belum punya akun? <button type="button" id="switchToRegister">Daftar gratis</button></p>
      </form>
      `,
    );

    document.getElementById('switchToRegister').onclick = openRegisterModal;
    document.getElementById('loginForm').onsubmit = async (e) => {
      e.preventDefault();
      const fd = new FormData(e.target);
      const formData = {
        email: String(fd.get('email') || '').trim().toLowerCase(),
        password: String(fd.get('password') || ''),
      };
      const btn = e.target.querySelector('button[type="submit"]');
      if (btn) { btn.disabled = true; btn.textContent = 'Masuk...'; }
      try {
        const result = await apiRequest('login', {
          method: 'POST',
          body: JSON.stringify(formData),
        });
        saveSession(result.token, result.user);
        if (state.selectedVehicle) {
          openBookingModal(state.selectedVehicle);
        } else {
          window.location.href = result.user.role === 'admin' ? 'dashboard-admin.php' : 'dashboard-customer.php';
        }
      } catch (error) {
        showNotice(error.message);
        if (btn) { btn.disabled = false; btn.textContent = 'Masuk ke akun'; }
      }
    };
  }

  function openRegisterModal() {
    openModal(
      'Buat akun baru',
      'Daftar terlebih dahulu sebelum melakukan reservasi.',
      `
      <form class="stack-form" id="registerForm">
        <label>Nama lengkap<input name="name" required placeholder="Nama lengkap" /></label>
        <label>Nomor telepon<input name="phone" required placeholder="08xxxxxxxxxx" /></label>
        <label>Email<input name="email" required type="email" placeholder="nama@email.com" /></label>
        <label>Password<input name="password" required minlength="6" type="password" placeholder="Minimal 6 karakter" /></label>
        <button class="primary-button" type="submit">Daftar sekarang</button>
        <p class="form-note">Sudah punya akun? <button type="button" id="switchToLogin">Masuk di sini</button></p>
      </form>
      `,
    );

    document.getElementById('switchToLogin').onclick = openLoginModal;
    document.getElementById('registerForm').onsubmit = async (e) => {
      e.preventDefault();
      const fd = new FormData(e.target);
      const formData = {
        name: String(fd.get('name') || '').trim(),
        phone: String(fd.get('phone') || '').trim(),
        email: String(fd.get('email') || '').trim().toLowerCase(),
        password: String(fd.get('password') || ''),
      };
      const btn = e.target.querySelector('button[type="submit"]');
      if (btn) { btn.disabled = true; btn.textContent = 'Mendaftar...'; }
      try {
        const result = await apiRequest('register', {
          method: 'POST',
          body: JSON.stringify(formData),
        });
        showNotice(result.message);
        openLoginModal();
      } catch (error) {
        showNotice(error.message);
        if (btn) { btn.disabled = false; btn.textContent = 'Daftar sekarang'; }
      }
    };
  }

  function calcDays(startStr, endStr) {
    const s = new Date(startStr);
    const e = new Date(endStr);
    const diff = Math.round((e - s) / 86400000);
    return Math.max(1, Number.isFinite(diff) ? diff : 1);
  }

  function openBookingModal(vehicle) {
    state.selectedVehicle = vehicle;
    if (!state.user) {
      openRegisterModal();
      return;
    }

    const renderBookingSummary = () => {
      const startVal = document.getElementById('bookStart').value;
      const endVal = document.getElementById('bookEnd').value;
      const promoVal = (document.getElementById('bookPromo').value || '').trim().toUpperCase();
      const days = calcDays(startVal, endVal);
      const subtotal = vehicle.price * days;
      const discount = promoVal === 'D2FPERTAMA' ? Math.round(subtotal * 0.15) : 0;
      const total = Math.max(0, subtotal - discount);

      document.getElementById('bookDurationText').textContent = `${days} hari × ${formatRupiah(vehicle.price)}`;
      document.getElementById('bookTotalText').textContent = formatRupiah(total);
      const discEl = document.getElementById('bookDiscountLine');
      if (discount > 0) {
        discEl.classList.remove('hidden');
        document.getElementById('bookDiscountText').textContent = `-${formatRupiah(discount)}`;
      } else {
        discEl.classList.add('hidden');
      }
    };

    openModal(
      'Konfirmasi reservasi',
      'Periksa detail perjalanan sebelum melanjutkan.',
      `
      <div class="selected-vehicle">
        <img alt="${escapeHtml(vehicle.name)}" src="${escapeHtml(vehicle.image)}" />
        <div>
          <span>${escapeHtml(vehicle.type)}</span>
          <strong>${escapeHtml(vehicle.name)}</strong>
          <small>${vehicle.seats} kursi • ${escapeHtml(vehicle.transmission)}${vehicle.plate_number ? ' • ' + escapeHtml(vehicle.plate_number) : ''}</small>
        </div>
      </div>
      <form class="stack-form" id="bookingForm">
        <div class="form-grid">
          <label>Tanggal mulai<input id="bookStart" name="start" required min="${state.today}" type="date" value="${state.start}" /></label>
          <label>Tanggal kembali<input id="bookEnd" name="end" required min="${state.start}" type="date" value="${state.end}" /></label>
        </div>
        <label>Lokasi pengambilan
          <select id="bookLocation" name="location">
            ${['Bandung', 'Jakarta', 'Yogyakarta', 'Surabaya', 'Bali']
              .map((loc) => `<option value="${loc}" ${loc === state.location ? 'selected' : ''}>${loc}</option>`)
              .join('')}
          </select>
        </label>
        <label>Kode promo (opsional)<input id="bookPromo" name="promo_code" placeholder="Masukkan D2FPERTAMA untuk diskon 15%" /></label>
        <label>Catatan perjalanan<textarea name="notes" placeholder="Opsional: alamat pengantaran atau kebutuhan khusus"></textarea></label>
        <div class="price-summary">
          <span id="bookDurationText">1 hari</span>
          <strong id="bookTotalText">${formatRupiah(vehicle.price)}</strong>
        </div>
        <div id="bookDiscountLine" class="promo-discount-line hidden">
          <span>Diskon Promo (15%)</span>
          <span id="bookDiscountText">-Rp 0</span>
        </div>
        <button class="primary-button" type="submit">Lanjut pembayaran</button>
      </form>
      `,
    );

    renderBookingSummary();
    document.getElementById('bookStart').onchange = (e) => {
      state.start = e.target.value;
      document.getElementById('bookEnd').min = state.start;
      if (document.getElementById('bookEnd').value < state.start) {
        document.getElementById('bookEnd').value = state.start;
        state.end = state.start;
      }
      renderBookingSummary();
    };
    document.getElementById('bookEnd').onchange = (e) => {
      state.end = e.target.value;
      renderBookingSummary();
    };
    document.getElementById('bookPromo').oninput = renderBookingSummary;

    document.getElementById('bookingForm').onsubmit = async (e) => {
      e.preventDefault();
      const fd = new FormData(e.target);
      const btn = e.target.querySelector('button[type="submit"]');
      if (btn) { btn.disabled = true; btn.textContent = 'Memproses...'; }
      try {
        const result = await apiRequest('reservations', {
          method: 'POST',
          authenticated: true,
          body: JSON.stringify({
            vehicle_id: vehicle.id,
            start: fd.get('start'),
            end: fd.get('end'),
            location: fd.get('location'),
            promo_code: String(fd.get('promo_code') || '').trim().toUpperCase(),
            notes: String(fd.get('notes') || '').trim(),
          }),
        });
        state.pendingReservationId = result.reservation_id;
        state.pendingReservationTotal = Number(result.total);
        state.selectedVehicle = null;
        await loadReservations();
        openPaymentModal(result.reservation_id, result.total);
      } catch (error) {
        showNotice(error.message);
        if (btn) { btn.disabled = false; btn.textContent = 'Lanjut pembayaran'; }
      }
    };
  }

  function openPaymentModal(reservationId, totalAmount) {
    location.href = 'dashboard-customer.php'; // bayar hanya setelah disetujui admin
    return;
    state.pendingReservationId = reservationId;
    state.pendingReservationTotal = Number(totalAmount);

    openModal(
      'Pembayaran',
      `Selesaikan pembayaran untuk ${reservationId}.`,
      `
      <div class="payment-options">
        <label><input checked name="payment" type="radio" value="Transfer Bank" /><span>Transfer Bank<small>BCA, Mandiri, BNI</small></span></label>
        <label><input name="payment" type="radio" value="Virtual Account" /><span>Virtual Account<small>Konfirmasi otomatis</small></span></label>
        <label><input name="payment" type="radio" value="QRIS / E-Wallet" /><span>QRIS / E-Wallet<small>GoPay, OVO, DANA</small></span></label>
      </div>
      <div class="price-summary total">
        <span>Total pembayaran</span>
        <strong>${formatRupiah(totalAmount)}</strong>
      </div>
      <label class="demo-fail"><input id="simFail" type="checkbox" /> Simulasikan pembayaran gagal (demo)</label>
      <button class="primary-button" id="btnCompletePayment" type="button">Bayar sekarang</button>
      <p class="secure-note">Pembayaran aman • Data Anda terlindungi</p>
      `,
    );

    document.getElementById('btnCompletePayment').onclick = async () => {
      const btn = document.getElementById('btnCompletePayment');
      const checked = document.querySelector('input[name="payment"]:checked');
      const method = checked ? checked.value : 'Transfer Bank';
      if (btn) { btn.disabled = true; btn.textContent = 'Memproses...'; }
      try {
        const result = await apiRequest('payments', {
          method: 'POST',
          authenticated: true,
          body: JSON.stringify({
            reservation_id: state.pendingReservationId,
            method,
            simulate_fail: document.getElementById('simFail').checked,
          }),
        });
        showNotice(result.message);
        await openOrdersModal();
      } catch (error) {
        showNotice(error.message);
        if (btn) { btn.disabled = false; btn.textContent = 'Bayar sekarang'; }
      }
    };
  }

  function statusBadgeInfo(status) {
    switch (status) {
      case 'waiting_approval':
        return { label: 'Menunggu persetujuan', cls: '' };
      case 'confirmed':
        return { label: 'Dikonfirmasi', cls: 'confirmed' };
      case 'rented':
        return { label: 'Disewa', cls: 'confirmed' };
      case 'completed':
        return { label: 'Selesai', cls: 'completed' };
      case 'cancelled':
        return { label: 'Dibatalkan', cls: 'cancelled' };
      default:
        return { label: 'Menunggu pembayaran', cls: '' };
    }
  }

  async function openOrdersModal() {
    if (!state.user) {
      openLoginModal();
      return;
    }

    try {
      await loadReservations();
    } catch (error) {
      showNotice(error.message);
      return;
    }

    if (state.reservations.length === 0) {
      openModal(
        'Reservasi saya',
        'Lihat status perjalanan dan bukti reservasi.',
        `
        <div class="empty-state">
          <h3>Belum ada reservasi</h3>
          <p>Pilih kendaraan untuk memulai perjalanan Anda.</p>
          <button class="primary-button" id="btnEmptySearch" type="button">Cari kendaraan</button>
        </div>
        `,
        true,
      );
      document.getElementById('btnEmptySearch').onclick = () => {
        closeModal();
        document.getElementById('kendaraan').scrollIntoView({ behavior: 'smooth' });
      };
      return;
    }

    const rowsHtml = state.reservations
      .map((r) => {
        const badge = statusBadgeInfo(r.status);
        return `
        <article>
          <img alt="${escapeHtml(r.vehicle_name)}" src="${escapeHtml(r.image)}" />
          <div class="order-main">
            <span class="order-id">${escapeHtml(r.id)}</span>
            <h3>${escapeHtml(r.vehicle_name)}</h3>
            <p>${escapeHtml(r.location)} • ${escapeHtml(r.start)} — ${escapeHtml(r.end)}</p>
          </div>
          <div class="order-status">
            <span class="status-badge ${badge.cls}">${badge.label}</span>
            <strong>${formatRupiah(r.total)}</strong>
            <div class="order-actions">
              ${r.status === 'pending_payment' ? `<button class="mini-btn pay" data-pay-id="${escapeHtml(r.id)}" data-pay-total="${r.total}" type="button">Bayar</button>` : ''}
              ${['waiting_approval', 'pending_payment'].includes(r.status) ? `<button class="mini-btn danger" data-cancel-id="${escapeHtml(r.id)}" type="button">Batalkan</button>` : ''}
              ${['confirmed','rented','completed'].includes(r.status) ? `<button class="mini-btn" data-receipt-id="${escapeHtml(r.id)}" type="button">Cetak Bukti</button>` : ''}
            </div>
          </div>
        </article>
        `;
      })
      .join('');

    openModal(
      'Reservasi saya',
      'Lihat status perjalanan dan bukti reservasi.',
      `
      <div class="account-bar">
        <span>Masuk sebagai <strong>${escapeHtml(state.user.name)}</strong></span>
        <button id="btnModalLogout" type="button">Keluar akun</button>
      </div>
      <div class="order-list">${rowsHtml}</div>
      `,
      true,
    );

    document.getElementById('btnModalLogout').onclick = logout;
    document.querySelectorAll('[data-pay-id]').forEach((btn) => {
      btn.onclick = () => openPaymentModal(btn.dataset.payId, Number(btn.dataset.payTotal));
    });
    document.querySelectorAll('[data-cancel-id]').forEach((btn) => {
      btn.onclick = async () => {
        if (!confirm('Yakin mau batalkan reservasi ini?')) return;
        try {
          const res = await apiRequest(`reservations/${btn.dataset.cancelId}/cancel`, {
            method: 'POST',
            authenticated: true,
          });
          showNotice(res.message);
          await openOrdersModal();
        } catch (error) {
          showNotice(error.message);
        }
      };
    });
    document.querySelectorAll('[data-receipt-id]').forEach((btn) => {
      btn.onclick = () => openReceiptModal(btn.dataset.receiptId);
    });
  }

  async function openReceiptModal(reservationId) {
    try {
      const result = await apiRequest(`payments/${reservationId}/receipt`, { authenticated: true });
      const rec = result.receipt;
      openModal(
        'Bukti Pembayaran',
        `Kode Invoice: ${rec.receipt_code || '-'}`,
        `
        <div id="receiptModal">
          <div class="receipt-box">
            <div class="receipt-row"><span>ID Reservasi</span><strong>${escapeHtml(rec.reservation_id)}</strong></div>
            <div class="receipt-row"><span>Pelanggan</span><strong>${escapeHtml(rec.customer_name)} (${escapeHtml(rec.customer_phone)})</strong></div>
            <div class="receipt-row"><span>Kendaraan</span><strong>${escapeHtml(rec.vehicle_name)} (${escapeHtml(rec.plate_number || '-')})</strong></div>
            <div class="receipt-row"><span>Periode Sewa</span><strong>${escapeHtml(rec.start_date)} s/d ${escapeHtml(rec.end_date)}</strong></div>
            <div class="receipt-row"><span>Lokasi Ambil</span><strong>${escapeHtml(rec.pickup_location)}</strong></div>
            <div class="receipt-row"><span>Metode Bayar</span><strong>${escapeHtml(rec.method || '-')}</strong></div>
            ${Number(rec.discount) > 0 ? `<div class="receipt-row"><span>Diskon (${escapeHtml(rec.promo_code)})</span><strong>-${formatRupiah(rec.discount)}</strong></div>` : ''}
            <div class="receipt-row"><span>Total Dibayar</span><strong>${formatRupiah(rec.total)}</strong></div>
            <div class="receipt-row"><span>Waktu Bayar</span><strong>${escapeHtml(rec.paid_at || '-')}</strong></div>
          </div>
          <div class="form-grid no-print">
            <button class="secondary-button" id="btnBackToOrders" type="button">Kembali</button>
            <button class="primary-button" id="btnPrintReceipt" type="button">Cetak Bukti</button>
          </div>
        </div>
        `,
      );
      document.getElementById('btnBackToOrders').onclick = openOrdersModal;
      document.getElementById('btnPrintReceipt').onclick = () => { location.href = 'struk.php?id=' + encodeURIComponent(reservationId); };
    } catch (error) {
      showNotice(error.message);
    }
  }

  async function openAdminModal() {
    if (!state.user || state.user.role !== 'admin') return;

    let adminVehicles = state.vehicles;
    try {
      const res = await apiRequest('vehicles?include_unavailable=1');
      adminVehicles = (res.vehicles || []).map((v) => ({
        ...v,
        id: Number(v.id),
        seats: Number(v.seats),
        price: Number(v.price),
        popular: Boolean(Number(v.popular)),
      }));
    } catch {
      // fallback
    }

    if (state.adminTab === 'reservations') {
      try {
        const res = await apiRequest('reservations?scope=all', { authenticated: true });
        state.adminReservations = res.reservations || [];
      } catch (error) {
        showNotice(error.message);
      }
    }

    const editing = state.editingVehicle;
    const tabsHtml = `
      <div class="admin-tabs">
        <button id="tabAdminVehicles" class="${state.adminTab === 'vehicles' ? 'active' : ''}" type="button">Kelola Kendaraan</button>
        <button id="tabAdminReservations" class="${state.adminTab === 'reservations' ? 'active' : ''}" type="button">Kelola Reservasi</button>
      </div>
    `;

    let contentHtml = '';
    if (state.adminTab === 'vehicles') {
      contentHtml = `
        <div class="admin-layout">
          <form class="stack-form admin-form" id="adminVehicleForm">
            <h3>${editing ? 'Ubah kendaraan' : 'Tambah kendaraan'}</h3>
            <label>Nama kendaraan<input name="name" required value="${escapeHtml(editing?.name || '')}" placeholder="Contoh: Innova Zenix" /></label>
            <label>Plat nomor<input name="plate_number" value="${escapeHtml(editing?.plate_number || '')}" placeholder="Contoh: D 1234 ABC" /></label>
            <div class="form-grid">
              <label>Jenis
                <select name="type">
                  <option ${editing?.type === 'Mobil' ? 'selected' : ''}>Mobil</option>
                  <option ${editing?.type === 'Motor' ? 'selected' : ''}>Motor</option>
                  <option ${editing?.type === 'Bus' ? 'selected' : ''}>Bus</option>
                </select>
              </label>
              <label>Kapasitas<input min="1" name="seats" required type="number" value="${editing?.seats || ''}" /></label>
            </div>
            <div class="form-grid">
              <label>Transmisi
                <select name="transmission">
                  <option ${editing?.transmission === 'Otomatis' ? 'selected' : ''}>Otomatis</option>
                  <option ${editing?.transmission === 'Manual' ? 'selected' : ''}>Manual</option>
                </select>
              </label>
              <label>Ketersediaan
                <select name="availability">
                  <option value="available" ${(!editing || editing.availability === 'available') ? 'selected' : ''}>Tersedia</option>
                  <option value="unavailable" ${editing?.availability === 'unavailable' ? 'selected' : ''}>Tidak tersedia</option>
                </select>
              </label>
            </div>
            <label>Harga per hari<input min="1" name="price" required type="number" value="${editing?.price || ''}" /></label>
            <label>URL Foto<input name="image" value="${escapeHtml(editing?.image || '')}" placeholder="https://..." /></label>
            <label class="inline-check"><input name="popular" type="checkbox" ${editing?.popular ? 'checked' : ''} /> Tandai sebagai Favorit</label>
            <button class="primary-button" type="submit">${editing ? 'Simpan perubahan' : 'Tambah armada'}</button>
            ${editing ? '<button class="secondary-button" id="btnCancelEdit" type="button">Batal mengubah</button>' : ''}
          </form>
          <div class="admin-list">
            ${adminVehicles
              .map(
                (v) => `
              <div>
                <img alt="${escapeHtml(v.name)}" src="${escapeHtml(v.image)}" />
                <div>
                  <strong>${escapeHtml(v.name)} ${v.availability === 'unavailable' ? '(Nonaktif)' : ''}</strong>
                  <span>${escapeHtml(v.type)} • ${formatRupiah(v.price)} ${v.plate_number ? '• ' + escapeHtml(v.plate_number) : ''}</span>
                </div>
                <button data-edit-id="${v.id}" type="button">Ubah</button>
                <button class="danger" data-delete-id="${v.id}" type="button">Hapus</button>
              </div>
            `,
              )
              .join('')}
          </div>
        </div>
      `;
    } else {
      contentHtml = `
        <div class="admin-list" style="max-height: 480px;">
          ${
            state.adminReservations.length === 0
              ? '<p style="color:#7a838e;font-size:13px;">Belum ada data reservasi.</p>'
              : state.adminReservations
                  .map(
                    (r) => `
                <article class="admin-res-row">
                  <div>
                    <strong>${escapeHtml(r.id)} — ${escapeHtml(r.vehicle_name)}</strong>
                    <span>Pelanggan: ${escapeHtml(r.customer_name)} (${escapeHtml(r.customer_phone)})</span>
                    <span>${escapeHtml(r.location)} • ${escapeHtml(r.start)} s/d ${escapeHtml(r.end)} • ${formatRupiah(r.total)}</span>
                  </div>
                  <div class="admin-res-controls">
                    <select data-status-id="${escapeHtml(r.id)}">${d2fOpsi(r.status)}</select>
                  </div>
                </article>
              `,
                  )
                  .join('')
          }
        </div>
      `;
    }

    openModal('Kelola kendaraan', 'Tambah, ubah, dan hapus data armada D2FTRANS.', tabsHtml + contentHtml, true);

    document.getElementById('tabAdminVehicles').onclick = () => {
      state.adminTab = 'vehicles';
      openAdminModal();
    };
    document.getElementById('tabAdminReservations').onclick = () => {
      state.adminTab = 'reservations';
      openAdminModal();
    };

    if (state.adminTab === 'vehicles') {
      const form = document.getElementById('adminVehicleForm');
      // === REVISI 2: adminVehicleForm FULL ===
      form.onsubmit = async (e) => {
        e.preventDefault();
        const fd = new FormData(form);
        const submitBtn = form.querySelector('button[type="submit"]');

        const payload = {
          name: String(fd.get('name') || '').trim(),
          plate_number: String(fd.get('plate_number') || '').trim().toUpperCase(),
          type: fd.get('type'),
          seats: Number(String(fd.get('seats') || '').replace(/[^0-9]/g, '')),
          transmission: fd.get('transmission'),
          availability: fd.get('availability'),
          price: Number(String(fd.get('price') || '').replace(/[^0-9]/g, '')),
          image: String(fd.get('image') || '').trim() || (editing ? editing.image : ''),
          popular: form.querySelector('[name="popular"]').checked,
        };

        if (!payload.name) return showNotice('Nama kendaraan wajib diisi.');
        if (!payload.seats || payload.seats < 1) return showNotice('Kapasitas harus diisi minimal 1.');
        if (!payload.price || payload.price < 1) return showNotice('Harga harus diisi minimal 1.');

        if (submitBtn) {
          submitBtn.disabled = true;
          submitBtn.dataset.oldText = submitBtn.textContent;
          submitBtn.textContent = 'Menyimpan...';
        }

        try {
          const res = await apiRequest(editing ? `vehicles/${editing.id}` : 'vehicles', {
            method: editing ? 'PUT' : 'POST',
            authenticated: true,
            body: JSON.stringify(payload),
          });
          state.editingVehicle = null;
          await loadVehicles();
          showNotice(res.message);
          await openAdminModal();
        } catch (error) {
          showNotice(error.message);
        } finally {
          if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.textContent = submitBtn.dataset.oldText || 'Simpan';
          }
        }
      };

      const cancelBtn = document.getElementById('btnCancelEdit');
      if (cancelBtn) {
        cancelBtn.onclick = () => {
          state.editingVehicle = null;
          openAdminModal();
        };
      }

      document.querySelectorAll('[data-edit-id]').forEach((btn) => {
        btn.onclick = () => {
          const found = adminVehicles.find((v) => v.id === Number(btn.dataset.editId));
          if (found) {
            state.editingVehicle = found;
            openAdminModal();
          }
        };
      });

      document.querySelectorAll('[data-delete-id]').forEach((btn) => {
        btn.onclick = async () => {
          if (!confirm('Yakin mau hapus kendaraan ini?')) return;
          try {
            const res = await apiRequest(`vehicles/${btn.dataset.deleteId}`, {
              method: 'DELETE',
              authenticated: true,
            });
            await loadVehicles();
            showNotice(res.message);
            await openAdminModal();
          } catch (error) {
            showNotice(error.message);
          }
        };
      });
    } else {
      document.querySelectorAll('[data-status-id]').forEach((selectEl) => {
        selectEl.onchange = async () => {
          try {
            const res = await apiRequest(`reservations/${selectEl.dataset.statusId}/status`, {
              method: 'PUT',
              authenticated: true,
              body: JSON.stringify({ status: selectEl.value }),
            });
            selectEl.innerHTML = d2fOpsi(selectEl.value);
            showNotice(res.message);
          } catch (error) {
            selectEl.selectedIndex = 0;
            showNotice(error.message);
          }
        };
      });
    }
  }

  async function logout() {
    try {
      await apiRequest('logout', { method: 'POST', authenticated: true });
    } catch {
      // tetap bersihkan sesi lokal
    }
    clearSession();
    closeModal();
    showNotice('Anda telah keluar dari akun.');
  }

  // Event bindings
  syncHeader();
  loadVehicles(false);

  document.getElementById('btnMobileMenu').onclick = () => {
    document.getElementById('mainNav').classList.toggle('nav-open');
  };
  document.querySelectorAll('#mainNav a').forEach((link) => {
    link.onclick = () => document.getElementById('mainNav').classList.remove('nav-open');
  });

  document.getElementById('btnLoginOpen').onclick = openLoginModal;
  document.getElementById('btnPrimaryAuth').onclick = () => {
    if (state.user) {
      window.location.href = 'dashboard-customer.php';
    } else {
      openRegisterModal();
    }
  };
  document.getElementById('btnLogout').onclick = logout;
  document.getElementById('btnFooterOrders').onclick = () => {
    if (state.user) {
      window.location.href = 'dashboard-customer.php';
    } else {
      openLoginModal();
    }
  };
  document.getElementById('btnPromoCta').onclick = () =>
    document.getElementById('kendaraan').scrollIntoView({ behavior: 'smooth' });

  document.getElementById('modalCloseBtn').onclick = closeModal;
  document.getElementById('modalBackdrop').onmousedown = (e) => {
    if (e.target.id === 'modalBackdrop') closeModal();
  };

  document.getElementById('searchLocation').onchange = (e) => {
    state.location = e.target.value;
  };
  document.getElementById('searchStart').onchange = (e) => {
    state.start = e.target.value;
    document.getElementById('searchEnd').min = state.start;
    if (document.getElementById('searchEnd').value < state.start) {
      document.getElementById('searchEnd').value = state.start;
      state.end = state.start;
    }
  };
  document.getElementById('searchEnd').onchange = (e) => {
    state.end = e.target.value;
  };

  document.getElementById('btnSearchVehicles').onclick = async () => {
    await loadVehicles(true);
    document.getElementById('kendaraan').scrollIntoView({ behavior: 'smooth' });
  };

  document.querySelectorAll('#categoryFilterRow button').forEach((btn) => {
    btn.onclick = () => {
      document.querySelectorAll('#categoryFilterRow button').forEach((b) => b.classList.remove('active'));
      btn.classList.add('active');
      state.category = btn.dataset.category || 'Semua';
      renderVehicleGrid();
    };
  });

  document.getElementById('catalogSearchInput').oninput = (e) => {
    state.keyword = e.target.value;
    renderVehicleGrid();
  };

  document.getElementById('vehicleGrid').onclick = (e) => {
    const btn = e.target.closest('.btn-select-vehicle');
    if (!btn || btn.disabled) return;
    const id = Number(btn.dataset.id);
    const vehicle = state.vehicles.find((v) => v.id === id);
    if (vehicle) openBookingModal(vehicle);
  };
})();