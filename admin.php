<?php
require_once 'auth_check.php';

$pesan = '';
$tipe = 'success';

// Tambah Admin Baru
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah_admin'])) {
    $nama_lengkap = trim($_POST['nama_lengkap'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($nama_lengkap !== '' && $username !== '' && strlen($password) >= 5) {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $conn->prepare("INSERT INTO admins (nama_lengkap, username, password) VALUES (?, ?, ?)");
        $stmt->bind_param("sss", $nama_lengkap, $username, $hash);
        if ($stmt->execute()) {
            $pesan = "Akun admin baru berhasil dibuat!";
        } else {
            $tipe = 'danger';
            $pesan = "Username sudah digunakan oleh admin lain.";
        }
        $stmt->close();
    } else {
        $tipe = 'danger';
        $pesan = "Lengkapi semua data (password minimal 5 karakter).";
    }
}

// Hapus Admin (tidak bisa menghapus akun sendiri yang sedang login)
if (isset($_GET['hapus'])) {
    $id_del = (int)$_GET['hapus'];
    if ($id_del === (int)$_SESSION['admin_id']) {
        $tipe = 'danger';
        $pesan = "Tidak dapat menghapus akun admin yang sedang Anda gunakan login.";
    } else {
        $del = $conn->prepare("DELETE FROM admins WHERE id = ?");
        $del->bind_param("i", $id_del);
        $del->execute();
        $del->close();
        $pesan = "Akun admin berhasil dihapus.";
    }
}

$admins = $conn->query("SELECT id, nama_lengkap, username, created_at FROM admins ORDER BY id ASC");
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Multi-Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
</head>
<body class="bg-light d-flex flex-column min-vh-100">
<?php include 'navbar.php'; ?>

<div class="container py-4">
    <?php if ($pesan): ?>
        <div class="alert alert-<?= $tipe ?> alert-dismissible fade show">
            <?= e($pesan) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="row g-4">
        <div class="col-md-5">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white fw-bold py-3">
                    <i class="bi bi-shield-plus text-primary me-1"></i> Tambah Admin Petugas Baru
                </div>
                <div class="card-body">
                    <form method="POST">
                        <input type="hidden" name="tambah_admin" value="1">
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Nama Petugas / Admin</label>
                            <input type="text" name="nama_lengkap" class="form-control" placeholder="Contoh: Admin Gerbang Timur" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Username Login</label>
                            <input type="text" name="username" class="form-control" placeholder="Contoh: admin3" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Password</label>
                            <input type="password" name="password" class="form-control" placeholder="Minimal 5 karakter" required>
                        </div>
                        <button type="submit" class="btn btn-primary w-100 fw-semibold">Buat Akun Admin</button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-md-7">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white fw-bold py-3">
                    <i class="bi bi-people-fill text-primary me-1"></i> Daftar Admin Terdaftar
                </div>
                <div class="card-body table-responsive">
                    <table class="table table-hover align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>No</th>
                                <th>Nama Admin</th>
                                <th>Username</th>
                                <th>Dibuat</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php $no = 1; while ($a = $admins->fetch_assoc()): ?>
                            <tr>
                                <td><?= $no++ ?></td>
                                <td class="fw-semibold">
                                    <?= e($a['nama_lengkap']) ?>
                                    <?php if ($a['id'] == $_SESSION['admin_id']): ?>
                                        <span class="badge bg-success ms-1">Aktif (Anda)</span>
                                    <?php endif; ?>
                                </td>
                                <td><code><?= e($a['username']) ?></code></td>
                                <td class="small text-muted"><?= e($a['created_at']) ?></td>
                                <td>
                                    <?php if ($a['id'] != $_SESSION['admin_id']): ?>
                                        <a href="?hapus=<?= $a['id'] ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Hapus admin ini?')">
                                            <i class="bi bi-trash"></i>
                                        </a>
                                    <?php else: ?>
                                        <span class="text-muted small">-</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
<?php include 'footer.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
