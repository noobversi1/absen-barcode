<?php
// Mendukung penempatan di root (hash.php) maupun subfolder (hash/index.php)
$config_path = file_exists(__DIR__ . '/config.php')
    ? __DIR__ . '/config.php'
    : __DIR__ . '/../config.php';

if (!file_exists($config_path)) {
    die("File config.php tidak ditemukan. Pastikan file ini berada di dalam folder aplikasi absensi.");
}
require_once $config_path;

// Pastikan tabel admins sudah tersedia saat instalasi pertama
$conn->query("CREATE TABLE IF NOT EXISTS `admins` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `nama_lengkap` VARCHAR(100) NOT NULL,
  `username` VARCHAR(50) NOT NULL UNIQUE,
  `password` VARCHAR(255) NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$pesan = '';
$tipe_pesan = '';
$generated_hash = '';
$setup_selesai = false;

// Fitur hapus file setup ini secara otomatis demi keamanan
if (isset($_POST['hapus_file_setup'])) {
    if (@unlink(__FILE__)) {
        header("Location: login.php");
        exit;
    } else {
        $tipe_pesan = 'warning';
        $pesan = 'Gagal menghapus file secara otomatis karena izin folder. Silakan hapus file <b>hash.php</b> secara manual melalui File Manager / FTP.';
    }
}

// Proses pembuatan akun admin pertama & generate password_hash
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['buat_admin'])) {
    $nama_lengkap = trim($_POST['nama_lengkap'] ?? '');
    $username     = trim($_POST['username'] ?? '');
    $password     = $_POST['password'] ?? '';
    $konfirmasi   = $_POST['konfirmasi_password'] ?? '';
    $hapus_demo   = isset($_POST['hapus_demo']);

    if ($nama_lengkap === '' || $username === '' || $password === '') {
        $tipe_pesan = 'danger';
        $pesan = 'Semua kolom wajib diisi.';
    } elseif (strlen($password) < 6) {
        $tipe_pesan = 'danger';
        $pesan = 'Password minimal harus terdiri dari 6 karakter.';
    } elseif ($password !== $konfirmasi) {
        $tipe_pesan = 'danger';
        $pesan = 'Konfirmasi password tidak cocok.';
    } else {
        // Generate hash password menggunakan algoritma BCRYPT / DEFAULT PHP
        $generated_hash = password_hash($password, PASSWORD_DEFAULT);

        // Hapus akun demo bawaan jika dicentang
        if ($hapus_demo) {
            $conn->query("DELETE FROM admins WHERE username IN ('admin1', 'admin2')");
        }

        // Simpan atau perbarui akun admin ke database
        $stmt = $conn->prepare("INSERT INTO admins (nama_lengkap, username, password) VALUES (?, ?, ?)");
        $stmt->bind_param("sss", $nama_lengkap, $username, $generated_hash);

        if ($stmt->execute()) {
            $tipe_pesan = 'success';
            $pesan = "Akun admin <b>" . e($username) . "</b> berhasil dibuat dan siap digunakan untuk login!";
            $setup_selesai = true;
        } else {
            $tipe_pesan = 'danger';
            $pesan = "Username <b>" . e($username) . "</b> sudah terdaftar di database. Gunakan username lain.";
        }
        $stmt->close();
    }
}

// Cek jumlah admin yang saat ini ada di database
$cek_admin = $conn->query("SELECT COUNT(*) AS total FROM admins")->fetch_assoc();
$total_admin = (int)($cek_admin['total'] ?? 0);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Setup Admin Pertama - Password Hash Generator</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body {
            background: linear-gradient(135deg, #0f172a 0%, #1e3a8a 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.25rem;
        }
        .setup-card {
            max-width: 500px;
            width: 100%;
            border: none;
            border-radius: 1rem;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.35);
        }
    </style>
</head>
<body>

<div class="card setup-card p-4">
    <div class="text-center mb-4">
        <div class="bg-primary bg-opacity-10 text-primary rounded-circle d-inline-flex align-items-center justify-content-center mb-3" style="width: 64px; height: 64px;">
            <i class="bi bi-shield-lock-fill fs-2"></i>
        </div>
        <h4 class="fw-bold mb-1">Instalasi Awal Admin</h4>
        <p class="text-muted small mb-0">Buat akun administrator pertama dengan enkripsi <code>password_hash()</code></p>
    </div>

    <?php if ($total_admin > 0 && !$setup_selesai): ?>
        <div class="alert alert-info py-2 small">
            <i class="bi bi-info-circle-fill me-1"></i>
            Saat ini terdapat <b><?= $total_admin ?> akun admin</b> di database. Anda tetap dapat menambahkan akun admin utama baru di bawah ini.
        </div>
    <?php endif; ?>

    <?php if ($pesan !== ''): ?>
        <div class="alert alert-<?= $tipe_pesan ?> small">
            <?= $pesan ?>
        </div>
    <?php endif; ?>

    <?php if ($generated_hash !== ''): ?>
        <div class="mb-3 p-3 bg-light border rounded">
            <label class="form-label small fw-bold text-secondary mb-1">Hasil Enkripsi <code>password_hash</code>:</label>
            <input type="text" class="form-control form-control-sm font-monospace bg-white" value="<?= e($generated_hash) ?>" readonly onclick="this.select()">
            <small class="text-muted" style="font-size: 0.75rem;">Hash di atas sudah otomatis tersimpan ke tabel <code>admins</code>.</small>
        </div>
    <?php endif; ?>

    <?php if ($setup_selesai): ?>
        <div class="alert alert-warning small">
            <i class="bi bi-exclamation-triangle-fill me-1"></i>
            <strong>Penting Demi Keamanan:</strong> Hapus file setup ini setelah instalasi selesai agar tidak ada orang lain yang dapat membuat akun admin baru melalui URL <code>/hash</code>.
        </div>

        <div class="d-grid gap-2">
            <form method="POST" onsubmit="return confirm('Hapus file hash.php sekarang dan lanjut ke halaman Login?')">
                <button type="submit" name="hapus_file_setup" class="btn btn-danger w-100 fw-semibold">
                    <i class="bi bi-trash-fill me-1"></i> Hapus File Setup &amp; Lanjut Login
                </button>
            </form>
            <a href="login.php" class="btn btn-outline-primary fw-semibold">
                <i class="bi bi-box-arrow-in-right me-1"></i> Ke Halaman Login Tanpa Menghapus
            </a>
        </div>
    <?php else: ?>
        <form method="POST" autocomplete="off">
            <div class="mb-3">
                <label class="form-label small fw-semibold">Nama Lengkap Admin</label>
                <input type="text" name="nama_lengkap" class="form-control" placeholder="Contoh: Administrator Utama" value="<?= e($_POST['nama_lengkap'] ?? '') ?>" required>
            </div>

            <div class="mb-3">
                <label class="form-label small fw-semibold">Username Login</label>
                <input type="text" name="username" class="form-control" placeholder="Contoh: admin_sekolah" value="<?= e($_POST['username'] ?? '') ?>" required>
            </div>

            <div class="mb-3">
                <label class="form-label small fw-semibold">Password</label>
                <input type="password" name="password" class="form-control" placeholder="Minimal 6 karakter" required>
            </div>

            <div class="mb-3">
                <label class="form-label small fw-semibold">Ulangi Password</label>
                <input type="password" name="konfirmasi_password" class="form-control" placeholder="Ketik ulang password" required>
            </div>

            <div class="form-check mb-4">
                <input class="form-check-input" type="checkbox" name="hapus_demo" id="hapusDemo" checked>
                <label class="form-check-label small text-muted" for="hapusDemo">
                    Hapus akun demo bawaan (<code>admin1</code> &amp; <code>admin2</code>) jika ada
                </label>
            </div>

            <button type="submit" name="buat_admin" class="btn btn-primary w-100 py-2 fw-semibold">
                <i class="bi bi-check-circle-fill me-1"></i> Generate Hash &amp; Simpan Admin
            </button>
        </form>
    <?php endif; ?>
</div>

</body>
</html>
