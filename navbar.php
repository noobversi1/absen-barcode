<?php
$current_page = basename($_SERVER['PHP_SELF']);
?>
<nav class="navbar navbar-expand-lg navbar-dark bg-primary shadow-sm sticky-top">
    <div class="container">
        <a class="navbar-brand fw-bold d-flex align-items-center gap-2" href="index.php">
            <i class="bi bi-upc-scan"></i>
            <span>E-Absensi Barcode</span>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="mainNav">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                <li class="nav-item">
                    <a class="nav-link <?= $current_page === 'index.php' ? 'active fw-semibold' : '' ?>" href="index.php">
                        <i class="bi bi-camera-fill me-1"></i> Scan Kamera
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $current_page === 'rekap.php' ? 'active fw-semibold' : '' ?>" href="rekap.php">
                        <i class="bi bi-file-earmark-spreadsheet me-1"></i> Rekap & Export Excel
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $current_page === 'laporan_bulanan.php' ? 'active fw-semibold' : '' ?>" href="laporan_bulanan.php">
                        <i class="bi bi-file-earmark-pdf-fill me-1"></i> Laporan Bulanan (PDF)
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $current_page === 'anggota.php' ? 'active fw-semibold' : '' ?>" href="anggota.php">
                        <i class="bi bi-people-fill me-1"></i> Data Siswa/Guru
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $current_page === 'cetak_kartu.php' ? 'active fw-semibold' : '' ?>" href="cetak_kartu.php">
                        <i class="bi bi-person-badge me-1"></i> Kartu Barcode
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $current_page === 'admin.php' ? 'active fw-semibold' : '' ?>" href="admin.php">
                        <i class="bi bi-shield-lock-fill me-1"></i> Kelola Admin
                    </a>
                </li>
            </ul>
            <div class="d-flex align-items-center gap-3 text-white">
                <span class="small bg-white bg-opacity-10 px-2 py-1 rounded">
                    <i class="bi bi-person-check-fill me-1"></i> <?= e($_SESSION['admin_nama']) ?>
                </span>
                <a href="logout.php" class="btn btn-sm btn-outline-light" onclick="return confirm('Keluar dari sesi admin?')">
                    <i class="bi bi-box-arrow-right"></i> Logout
                </a>
            </div>
        </div>
    </div>
</nav>
