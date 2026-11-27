# 📱 E-Absensi Barcode Sekolah (PHP & MySQL)

![PHP](https://img.shields.io/badge/PHP-8.x-777BB4?style=flat-square&logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-MariaDB-4479A1?style=flat-square&logo=mysql&logoColor=white)
![Bootstrap](https://img.shields.io/badge/Bootstrap-5.3-7952B3?style=flat-square&logo=bootstrap&logoColor=white)
![License](https://img.shields.io/badge/License-MIT-green?style=flat-square)

Aplikasi **E-Absensi Barcode Sekolah** berbasis **PHP Native** dan **MySQL** yang dirancang untuk mencatat kehadiran siswa, guru, dan staf secara *real-time* menggunakan pemindaian kartu identitas ber-barcode melalui kamera HP sekolah maupun *barcode scanner* USB.

---

## ✨ Fitur Utama

### 1. Pemindaian Barcode Real-Time (`index.php`)
- **Kamera HP & Scanner USB:** Menggunakan `html5-qrcode` yang mendukung kamera depan/belakang smartphone untuk membaca **Barcode 1D** (`Code 128`, `Code 39`, `EAN`) maupun **QR Code**, serta input manual / *scanner* USB.
- **Tampilan Identitas Instan:** Saat barcode dipindai, layar langsung menampilkan **Foto Profil, Nama Lengkap, Nomor Identitas (NIS/NISN/NIP), Jabatan, Kelas, Tanggal, Jam Datang, dan Jam Pulang** disertai notifikasi suara (*beep*).
- **3 Mode Pemindaian:**
  - **Otomatis:** Scan pertama dicatat sebagai *Absen Datang*, scan kedua dicatat sebagai *Absen Pulang* (dilengkapi jeda pengaman 30 detik untuk mencegah *double-scan*).
  - **Absen Datang:** Mengunci pemindaian khusus untuk jam kedatangan.
  - **Absen Pulang:** Mengunci pemindaian khusus untuk jam kepulangan (siswa/guru tidak dapat absen pulang sebelum tercatat absen datang pada hari tersebut).
- **Sinkronisasi Otomatis:** Jika siswa yang pagi harinya telah diinput berstatus *Sakit/Izin* ternyata hadir dan memindai kartunya, status otomatis diperbarui menjadi *Hadir* tanpa data ganda.

### 2. Rekapitulasi, Notifikasi WhatsApp & Export Excel (`rekap.php`, `export_excel.php`)
- **Filter & Pagination:** Menyaring riwayat kehadiran berdasarkan rentang tanggal, jabatan (`Siswa`/`Guru`/`Staf`), kelas, dan pencarian nama/nomor identitas dengan pembagian halaman (`10 / 20 / 50 / 100` baris).
- **Input Keterangan Ketidakhadiran:** Admin dapat mencatat keterangan **Sakit**, **Izin**, atau **Dispensasi** beserta catatan alasan untuk satu hari maupun beberapa hari sekaligus.
- **Kirim Laporan ke WhatsApp (`Kirim WA`):** Tombol pintas untuk membuka aplikasi WhatsApp atau WhatsApp Web secara otomatis dengan format nomor tujuan (`08...` dikonversi ke `628...`) dan pesan rincian kehadiran siap kirim.
- **Export ke Microsoft Excel (`.xls`):** Mengunduh laporan kehadiran sesuai filter aktif lengkap dengan jam datang, jam pulang, keterangan izin/sakit, serta nama admin petugas.

### 3. Laporan Kehadiran Bulanan Perorangan PDF (`laporan_bulanan.php`)
- **Rekap 1 Bulan Penuh:** Menampilkan rincian kehadiran harian dari tanggal 1 hingga akhir bulan untuk satu siswa, guru, atau staf yang dipilih.
- **Ringkasan Statistik Otomatis:** Menghitung jumlah **Hadir Lengkap**, **Belum Absen Pulang**, **Total Hari Masuk**, **Tidak Hadir Dengan Keterangan** (rincian *Sakit*, *Izin*, *Dispensasi*), serta **Tanpa Keterangan (Alpa)**.
- **Siap Unduh PDF & Cetak A4/Folio:** Dilengkapi kop laporan, foto profil, kolom tanda tangan, dan tombol unduh `.pdf` langsung menggunakan `html2pdf.js`.

### 4. Manajemen Data Anggota & Cetak Kartu Barcode (`anggota.php`, `cetak_kartu.php`)
- **CRUD Data Siswa, Guru & Staf:** Kelola data identitas, kelas, nomor WhatsApp, dan foto profil.
- **Import Data Massal (`.xlsx` & `.csv`):** Import ratusan data sekaligus menggunakan template bawaan (`template_anggota.php`) tanpa perlu menginstal Composer/library tambahan, lengkap dengan opsi pembaruan data saat kenaikan kelas.
- **Upload Foto Satuan & Massal:** Unggah banyak foto sekaligus ke folder `uploads/`; file foto yang dinamai sesuai Nomor Identitas (misal: `2026101.jpg`) akan tertaut otomatis ke data anggota terkait.
- **Generator Kartu Barcode:** Mencetak kartu identitas sekolah lengkap dengan foto dan barcode `CODE128` (`JsBarcode`).

### 5. Keamanan Multi-Admin (`login.php`, `admin.php`, `hash.php`)
- Mendukung banyak akun petugas/admin (misalnya *Admin Gerbang Utama* dan *Admin Piket*) dengan enkripsi `password_hash()`.
- Setiap transaksi absensi mencatat nama admin yang bertugas.
- Dilindungi *Prepared Statements* (anti *SQL Injection*), sanitasi output `htmlspecialchars` (anti *XSS*), proteksi sesi (`HttpOnly`, `SameSite`, *idle timeout*), serta utilitas setup admin awal (`hash.php`).

---

## 📂 Struktur Direktori

```text
absensi-sekolah/
├── database.sql          # Skema database MySQL & data sampel awal
├── config.php            # Konfigurasi koneksi database, zona waktu & keamanan sesi
├── auth_check.php        # Middleware validasi sesi login admin
├── login.php             # Halaman login multi-admin
├── logout.php            # Keluar dan hapus sesi admin
├── hash.php              # Utilitas pembuatan akun admin pertama (hapus setelah selesai)
├── .htaccess             # Aturan rewrite URL (/hash)
├── navbar.php            # Navigasi responsif (Desktop & Mobile)
├── index.php             # Halaman utama pemindai kamera barcode & hasil scan
├── proses_absen.php      # Endpoint AJAX pencatatan jam datang & jam pulang
├── anggota.php           # Manajemen data anggota, import Excel/CSV & upload foto
├── template_anggota.php  # Generator template file .xlsx & .csv untuk import massal
├── cetak_kartu.php       # Generator & cetak kartu identitas ber-barcode
├── rekap.php             # Laporan harian, input Sakit/Izin, pagination & Kirim WA
├── export_excel.php      # Generator unduhan laporan format Excel (.xls)
├── laporan_bulanan.php   # Laporan kehadiran bulanan perorangan & export PDF
├── admin.php             # Pengelolaan akun multi-admin
└── uploads/              # Folder penyimpanan foto profil anggota
