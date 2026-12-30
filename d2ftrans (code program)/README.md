# D2FTRANS — Aplikasi Web Reservasi & Persewaan Kendaraan (PHP, HTML, CSS, JSON)

Aplikasi web reservasi kendaraan D2FTRANS dibangun ulang secara penuh menggunakan **PHP 8**, **HTML5**, **CSS3**, **JSON REST API**, dan **MySQL/MariaDB** dengan mempertahankan posisi desain dan layout asli.

## Fitur Utama (Sesuai Use Case & Class Diagram)
- **Katalog & Pencarian Armada**: Filter kategori (`Semua`, `Mobil`, `Motor`, `Bus`), pencarian kata kunci (nama, transmisi, plat nomor), serta pengecekan ketersediaan armada berdasarkan tanggal mulai & tanggal kembali.
- **Autentikasi Pelanggan & Admin**: Register, Login, dan Logout menggunakan token sesi (`user_sessions`) dan PHP session.
- **Reservasi & Promo**: Pembuatan reservasi dengan validasi bentrok jadwal, kalkulasi durasi sewa otomatis, dan dukungan kode promo `D2FPERTAMA` (diskon 15% untuk reservasi pertama).
- **Pembayaran & Cetak Bukti**: Pemilihan metode pembayaran (`Transfer Bank`, `Virtual Account`, `QRIS / E-Wallet`), pembatalan reservasi yang belum dibayar, dan cetak bukti pembayaran (`INV-...`).
- **Panel Admin**:
  - **Kelola Kendaraan**: Tambah, ubah, dan hapus/nonaktifkan armada (termasuk plat nomor, foto URL, status ketersediaan, dan tanda Favorit).
  - **Kelola Reservasi**: Pantau seluruh reservasi pelanggan dan perbarui status (`pending_payment`, `confirmed`, `completed`, `cancelled`).

## Cara Menjalankan di XAMPP
1. Jalankan **Apache** dan **MySQL** dari XAMPP Control Panel.
2. Buka `http://localhost/phpmyadmin`, lalu impor file `database.sql` (membuat database `d2ftrans` beserta struktur dan data terbaru).
3. Salin folder `d2ftrans` ini ke `C:\xampp\htdocs\d2ftrans`.
4. Periksa `config.php` (bawaan: host `127.0.0.1`, port `3306`, db `d2ftrans`, user `root`, password kosong).
5. Buka browser ke `http://localhost/d2ftrans/`.

## Akun Demo
- **Admin**: `admin@d2ftrans.test` / `password`
- **Customer**: `kulodimas1734@gmail.com` (atau daftar akun baru melalui tombol **Daftar**)
