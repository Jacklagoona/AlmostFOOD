ALMOSTFOOD — HTML + PHP + MySQL (sudah menyatu)
================================================

Tampilan memakai pembeli.html dan admin.html. Semua data (menu, stok, banner, akun pembeli,
pesanan, foto) sekarang disimpan di MySQL lewat api.php — bukan localStorage lagi.
Jadi admin & pembeli bisa dibuka dari browser/perangkat berbeda dan datanya sama.

CARA MENJALANKAN (XAMPP / Laragon / MAMP)
1. Salin folder ini ke htdocs, misalnya  htdocs/almostfood
2. Nyalakan Apache dan MySQL.
3. Buka phpMyAdmin -> tab Import -> pilih schema.sql -> Go.
   (membuat database `almostfood`, 8 menu contoh, 3 banner, 1 akun admin)
4. Cek config.php. Default XAMPP (user root, password kosong) sudah cocok.
5. Buka:
   Pembeli : http://localhost/almostfood/pembeli.html
   Admin   : http://localhost/almostfood/admin.html

LOGIN ADMIN AWAL
   Email   : admin@hematbite.local
   Sandi   : hematbite123
   GANTI segera lewat terminal di folder proyek:
   php create_admin.php emailbaru@contoh.com 'SandiBaruMinimal8Karakter'
   (lalu hapus admin lama langsung di tabel `admins` bila tidak dipakai)

TANPA APACHE (PHP built-in server)
   php -S 127.0.0.1:8000   lalu buka http://127.0.0.1:8000/pembeli.html
   MySQL tetap harus menyala dan database sudah diimpor.

PENTING
- Jangan membuka file lewat file:// atau Live Server — PHP harus dijalankan oleh Apache/php -S.
- Akun pembeli dibuat dari form "Masuk > Buat akun" (kata sandi di-hash di server).
- Pesanan hanya bisa dibuat setelah pembeli login. Harga & stok selalu dicek ulang di server
  (transaksi + SELECT ... FOR UPDATE), jadi stok tidak bisa terjual ganda.
- Admin membatalkan pesanan -> stok otomatis kembali. Pesanan batal tidak bisa diaktifkan lagi.
- Foto menu/banner yang diunggah admin disimpan di folder uploads/ (pastikan folder bisa ditulis).
- QRIS/transfer masih simulasi; pembayaran transfer diverifikasi manual oleh admin.
- Jika memakai password MySQL, ubah DB_PASS di config.php.

STRUKTUR
  pembeli.html   halaman pembeli      admin.html   panel admin
  api.php        endpoint JSON        config.php   koneksi DB
  schema.sql     skema + data awal    create_admin.php  buat/ganti admin (CLI)
  images/        gambar bawaan        uploads/     foto unggahan admin
