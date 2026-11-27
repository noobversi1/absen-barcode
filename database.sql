-- Database: db_absensi
CREATE DATABASE IF NOT EXISTS `db_absensi` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `db_absensi`;

-- Tabel Multi-Admin
CREATE TABLE IF NOT EXISTS `admins` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `nama_lengkap` VARCHAR(100) NOT NULL,
  `username` VARCHAR(50) NOT NULL UNIQUE,
  `password` VARCHAR(255) NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Password default untuk kedua admin di bawah adalah: admin123
INSERT INTO `admins` (`nama_lengkap`, `username`, `password`) VALUES
('Admin Gerbang Utama', 'admin1', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'),
('Admin Piket Sekolah', 'admin2', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi')
ON DUPLICATE KEY UPDATE username=username;

-- Tabel Anggota (Siswa / Guru / Staf)
CREATE TABLE IF NOT EXISTS `anggota` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `nomor_identitas` VARCHAR(50) NOT NULL UNIQUE,
  `nama` VARCHAR(100) NOT NULL,
  `jabatan` VARCHAR(50) NOT NULL DEFAULT 'Siswa',
  `kelas` VARCHAR(50) NOT NULL DEFAULT '-',
  `foto` VARCHAR(255) NOT NULL DEFAULT 'default.svg',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Data Contoh untuk Uji Coba Scan Barcode
INSERT INTO `anggota` (`nomor_identitas`, `nama`, `jabatan`, `kelas`, `foto`) VALUES
('2026001', 'Ahmad Fauzan', 'Siswa', 'XII IPA 1', 'siswa1.svg'),
('2026002', 'Siti Nurhaliza', 'Siswa', 'XI IPS 2', 'siswa2.svg'),
('1985041201', 'Budi Santoso, S.Pd.', 'Guru', '-', 'guru1.svg')
ON DUPLICATE KEY UPDATE nomor_identitas=nomor_identitas;

-- Tabel Absensi Harian (Datang & Pulang)
CREATE TABLE IF NOT EXISTS `absensi` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `anggota_id` INT NOT NULL,
  `tanggal` DATE NOT NULL,
  `jam_datang` TIME DEFAULT NULL,
  `admin_datang` VARCHAR(100) DEFAULT NULL,
  `jam_pulang` TIME DEFAULT NULL,
  `admin_pulang` VARCHAR(100) DEFAULT NULL,
  `status` VARCHAR(30) NOT NULL DEFAULT 'Hadir',
  UNIQUE KEY `unik_absen_harian` (`anggota_id`, `tanggal`),
  CONSTRAINT `fk_absensi_anggota` FOREIGN KEY (`anggota_id`) REFERENCES `anggota`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;
