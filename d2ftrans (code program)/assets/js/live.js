window.d2fOpsi = (s) => {
  const L = { waiting_approval: 'Menunggu persetujuan', pending_payment: 'Menunggu bayar', confirmed: 'Dikonfirmasi', rented: 'Disewa', completed: 'Selesai', cancelled: 'Dibatalkan' };
  const next = { waiting_approval: ['pending_payment', 'cancelled'], pending_payment: ['cancelled'], confirmed: ['rented', 'cancelled'], rented: ['completed'] };
  return [s, ...(next[s] || [])].map((k) => `<option value="${k}">${L[k]}</option>`).join('');
};
addEventListener('DOMContentLoaded', () => {
  let version = null, items = [];
  const url = 'api/index.php?route=live';
  const bell = document.createElement('button'), box = document.createElement('div');
  bell.type = 'button';
  bell.style.cssText = 'position:fixed;right:14px;bottom:90px;z-index:999;padding:12px;border-radius:99px;background:#101d34;color:#fff';
  box.style.cssText = 'position:fixed;right:14px;bottom:145px;z-index:999;width:min(320px,90vw);max-height:50vh;overflow:auto;padding:12px;border-radius:14px;background:#fff;color:#101d34;box-shadow:0 8px 30px #0004;font-size:13px';
  box.hidden = bell.hidden = true;
  document.body.append(box, bell);
  bell.onclick = async () => {
    box.hidden = !box.hidden;
    box.replaceChildren(...(items.length ? items : [{ message: 'Belum ada notifikasi.', created_at: '' }]).map((n) => {
      const p = document.createElement('p');
      p.textContent = `${n.message} ${n.created_at}`;
      return p;
    }));
    if (!box.hidden) { await fetch(url, { method: 'POST' }); bell.textContent = '🔔 0'; }
  };
  const tick = async () => {
    try {
      const res = await fetch(url);
      bell.hidden = !res.ok;
      if (!res.ok) return;
      const d = await res.json();
      items = d.items;
      bell.textContent = `🔔 ${d.unread}`;
      if (version !== null && d.version !== version) (window.d2fRefresh || (() => {}))();
      version = d.version;
    } catch (e) {}
  };
  tick();
  setInterval(tick, 5000);
});
