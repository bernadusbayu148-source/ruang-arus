# RuangArus — Personal Finance Tracker

Aplikasi pencatatan keuangan pribadi berbasis PHP + MySQL, dirancang untuk shared hosting.

## Fitur MVP

- Dashboard: saldo berjalan, pemasukan, pengeluaran, setoran tabungan, grafik arus kas enam bulan, kategori pengeluaran, transaksi terbaru.
- Transaksi manual: tambah, ubah, dan hapus pemasukan/pengeluaran.
- Cicilan: catat tenor dan nominal bulanan; pembayaran per periode membuat transaksi pengeluaran secara otomatis.
- Target tabungan: target nominal dan tanggal; setiap setoran membuat alokasi tabungan dan memperbarui progres.
- Jurnal harian: catatan bertanggal, suasana hati, tambah, ubah, dan hapus.
- Pengaturan profil dan saldo awal.
- Login satu pemilik, password hashing, session cookie flags, prepared statements, dan CSRF token.

## Kebutuhan server

- PHP 8.1 atau lebih baru.
- MySQL 5.7+ / MariaDB 10.4+.
- Ekstensi PHP `pdo_mysql` dan `mbstring`.
- HTTPS sangat disarankan dan sebaiknya diwajibkan pada domain produksi.

## Menjalankan secara lokal

1. Buat database MySQL kosong.
2. Import `database/schema.sql`.
3. Salin `config/config.example.php` menjadi `config/config.php`, lalu isi host, nama database, username, dan password database.
4. Jalankan server lokal dari folder proyek:

   ```bash
   php -S 127.0.0.1:8000 -t public
   ```

5. Buka `http://127.0.0.1:8000/setup.php` untuk membuat akun pemilik pertama.
6. Setelah akun dibuat, halaman setup otomatis mengarahkan ke login dan tidak bisa membuat akun kedua.

## Deploy ke shared hosting

Cara terbaik adalah menjadikan folder `public/` sebagai document root domain. Letakkan folder `app/`, `config/`, dan `database/` di luar document root.

Pada hosting yang menggunakan `public_html` dan tidak mendukung perubahan document root:

1. Upload isi folder `public/` ke `public_html/`.
2. Letakkan folder `app/`, `config/`, dan `database/` satu tingkat di atas `public_html/` sehingga `public_html/index.php` tetap dapat menemukan `../app/bootstrap.php`.
3. Salin `config/config.example.php` menjadi `config/config.php` dan isi kredensial database hosting.
4. Buat database melalui panel hosting, lalu import `database/schema.sql` melalui phpMyAdmin.
5. Aktifkan SSL/HTTPS, buka `/setup.php`, buat akun pemilik, lalu masuk melalui `/login.php`.
6. Setelah instalasi selesai, disarankan hapus `public/setup.php` dari server produksi.

Jangan upload `config/config.php` ke GitHub. File tersebut sudah masuk `.gitignore`.

## Perhitungan keuangan

- Saldo tersedia = saldo awal + seluruh pemasukan − seluruh pengeluaran − seluruh setoran tabungan.
- Pembayaran cicilan otomatis dicatat sebagai pengeluaran dengan kategori `Cicilan`.
- Setoran ke target disimpan sebagai jenis transaksi `saving`; dana ini mengurangi saldo tersedia tetapi dipisahkan dari pengeluaran konsumsi.
- Untuk mencegah penghitungan ganda, pembayaran cicilan dan setoran tabungan yang dibuat otomatis tidak dapat diedit/dihapus melalui halaman transaksi. Kelola dari fitur asalnya.

## Struktur folder

```text
ruang-arus/
├── app/                 # Bootstrap, helper, dan action handler
├── config/              # Konfigurasi privat (config.php tidak di-commit)
├── database/schema.sql  # Struktur database
└── public/              # Document root: halaman dan aset publik
```

## Catatan keamanan

Ini adalah fondasi MVP untuk penggunaan pribadi. Sebelum dipakai menyimpan data keuangan nyata, gunakan HTTPS, password unik, backup database berkala, batasi akses hosting, dan pastikan `config/` berada di luar document root. Repository GitHub sebaiknya Private. Jangan masukkan data rekening, password, nomor kartu, atau ekspor transaksi asli ke repository.
