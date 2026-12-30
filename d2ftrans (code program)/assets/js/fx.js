(() => {
  const $ = (s) => document.querySelector(s);
  const pop = $('#pop');
  const show = (title, text) => { pop.querySelector('h3').textContent = title; pop.querySelector('p').textContent = text; pop.hidden = false; };
  pop.onclick = (e) => { if (e.target === pop || e.target.tagName === 'BUTTON') pop.hidden = true; };
  addEventListener('keydown', (e) => { if (e.key === 'Escape') pop.hidden = true; });
  document.querySelectorAll('.promo').forEach((b) => (b.onclick = () => show(b.dataset.title, b.dataset.text)));

  const go = (id) => $(id).scrollIntoView({ behavior: 'smooth' });
  document.querySelectorAll('[data-go]').forEach((b) => (b.onclick = () => {
    const k = b.dataset.go;
    if (k === 'home') return scrollTo({ top: 0, behavior: 'smooth' });
    if (k === 'help') return show('Butuh bantuan?', 'Pilih kendaraan, isi tanggal, lalu bayar. Status pesanan ada di menu Pesanan.');
    if (k === 'orders' || k === 'account') {
      // Belum login: buka form masuk. Sudah login: buka dashboard pelanggan.
      const login = $('#btnLoginOpen');
      if (login.classList.contains('hidden')) return (location.href = 'dashboard-customer.php');
      return login.click();
    }
    $(`#categoryFilterRow [data-category="${k}"]`).click();
    go('#kendaraan');
  }));

  document.addEventListener('pointerdown', (e) => {
    const b = e.target.closest('button');
    if (!b) return;
    const r = b.getBoundingClientRect(), dot = document.createElement('span');
    dot.className = 'ripple';
    dot.style.left = `${e.clientX - r.left}px`; dot.style.top = `${e.clientY - r.top}px`;
    b.appendChild(dot); setTimeout(() => dot.remove(), 600);
  });

  const io = new IntersectionObserver((list) => list.forEach((x) => {
    if (x.isIntersecting) { x.target.classList.add('in'); io.unobserve(x.target); }
  }), { threshold: 0.08 });
  const watch = () => document.querySelectorAll('.services button,.strip,.vehicle-card,.step-card,.search-panel').forEach((el) => {
    if (!el.classList.contains('reveal')) { el.classList.add('reveal'); io.observe(el); }
  });
  watch();
  new MutationObserver(watch).observe($('#vehicleGrid'), { childList: true });

  addEventListener('scroll', function once() {
    if (scrollY < 600 || !$('#pop').hidden || $('#btnLoginOpen').classList.contains('hidden') || $('#registerForm, #loginForm')) return;
    removeEventListener('scroll', once);
    if (!sessionStorage.getItem('d2f-promo')) {
      sessionStorage.setItem('d2f-promo', '1');
      show('Diskon 15% 🎉', 'Pakai kode D2FPERTAMA untuk reservasi pertama Anda.');
    }
  }, { passive: true });
})();

