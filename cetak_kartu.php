<?php
require_once 'auth_check.php';

// Parameter pencarian & pagination
$cari           = trim($_GET['cari'] ?? '');
$filter_jabatan = $_GET['jabatan'] ?? '';
$allowed_limits = [9, 18, 36, 60, 100];
$limit          = isset($_GET['limit']) && in_array((int)$_GET['limit'], $allowed_limits) ? (int)$_GET['limit'] : 18;
$page           = isset($_GET['page']) && (int)$_GET['page'] > 0 ? (int)$_GET['page'] : 1;

// Filter Query
$where_sql = " WHERE 1=1";
$params    = [];
$types     = "";

if ($cari !== '') {
    $where_sql .= " AND (nama LIKE ? OR nomor_identitas LIKE ? OR kelas LIKE ?)";
    $like       = "%$cari%";
    $params[]   = $like;
    $params[]   = $like;
    $params[]   = $like;
    $types     .= "sss";
}
if ($filter_jabatan !== '') {
    $where_sql .= " AND jabatan = ?";
    $params[]   = $filter_jabatan;
    $types     .= "s";
}

// 1. Hitung total keseluruhan kartu sesuai filter
$count_sql  = "SELECT COUNT(*) AS total FROM anggota" . $where_sql;
$stmt_count = $conn->prepare($count_sql);
if ($types !== "") {
    $stmt_count->bind_param($types, ...$params);
}
$stmt_count->execute();
$total_data = (int)($stmt_count->get_result()->fetch_assoc()['total'] ?? 0);
$stmt_count->close();

$total_pages = max(1, (int)ceil($total_data / $limit));
if ($page > $total_pages) {
    $page = $total_pages;
}
$offset = ($page - 1) * $limit;

// 2. Ambil data kartu untuk halaman aktif
$data_sql    = "SELECT * FROM anggota" . $where_sql . " ORDER BY kelas ASC, nama ASC LIMIT ? OFFSET ?";
$data_params = array_merge($params, [$limit, $offset]);
$data_types  = $types . "ii";

$stmt_data = $conn->prepare($data_sql);
$stmt_data->bind_param($data_types, ...$data_params);
$stmt_data->execute();
$daftar = $stmt_data->get_result();

function urlHalamanKartu($target_page, $cari, $filter_jabatan, $limit) {
    return '?' . http_build_query([
        'cari'    => $cari,
        'jabatan' => $filter_jabatan,
        'limit'   => $limit,
        'page'    => $target_page
    ]);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cetak Kartu Barcode Siswa / Guru</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script>
    <style>
        .id-card {
            border: 2px solid #1e3a8a;
            border-radius: 12px;
            overflow: hidden;
            background: #fff;
            break-inside: avoid;
            page-break-inside: avoid;
        }
        .id-header {
            background: #1e3a8a;
            color: #fff;
            padding: 8px 12px;
            font-weight: bold;
            font-size: 0.9rem;
            text-align: center;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        @media print {
            @page {
                margin: 10mm;
            }
            .no-print {
                display: none !important;
            }
            body {
                background: #fff !important;
            }
            .container {
                max-width: 100% !important;
                width: 100% !important;
                padding: 0 !important;
                margin: 0 !important;
            }
        }
    </style>
</head>
<body class="bg-light d-flex flex-column min-vh-100">
<div class="no-print">
    <?php include 'navbar.php'; ?>
</div>

<div class="container py-4">
    <!-- Header & Tombol Cetak -->
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2 no-print">
        <div>
            <h4 class="fw-bold mb-0">Kartu Identitas &amp; Barcode</h4>
            <p class="text-muted small mb-0">
                Total ditemukan: <b><?= $total_data ?></b> kartu. Cetak halaman aktif atau scan langsung dari layar menggunakan kamera HP sekolah.
            </p>
        </div>
        <button onclick="window.print()" class="btn btn-primary fw-semibold" <?= $total_data === 0 ? 'disabled' : '' ?>>
            <i class="bi bi-printer-fill me-1"></i> Cetak Halaman Ini (<?= $daftar->num_rows ?> Kartu)
        </button>
    </div>

    <!-- Form Pencarian & Filter -->
    <div class="card border-0 shadow-sm mb-4 no-print">
        <div class="card-body">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-md-5">
                    <label class="form-label small fw-semibold">Cari Nama / No. Identitas / Kelas</label>
                    <input type="text" name="cari" class="form-control form-control-sm" placeholder="Contoh: Ahmad, 2026001, atau XII IPA 1..." value="<?= e($cari) ?>">
                </div>
                <div class="col-md-3 col-6">
                    <label class="form-label small fw-semibold">Jabatan</label>
                    <select name="jabatan" class="form-select form-select-sm">
                        <option value="">Semua Jabatan</option>
                        <option value="Siswa" <?= $filter_jabatan === 'Siswa' ? 'selected' : '' ?>>Siswa</option>
                        <option value="Guru" <?= $filter_jabatan === 'Guru' ? 'selected' : '' ?>>Guru</option>
                        <option value="Staf" <?= $filter_jabatan === 'Staf' ? 'selected' : '' ?>>Staf</option>
                    </select>
                </div>
                <div class="col-md-2 col-6">
                    <label class="form-label small fw-semibold">Kartu / Halaman</label>
                    <select name="limit" class="form-select form-select-sm">
                        <?php foreach ($allowed_limits as $opt): ?>
                            <option value="<?= $opt ?>" <?= $limit === $opt ? 'selected' : '' ?>><?= $opt ?> kartu</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2 d-flex gap-1">
                    <button type="submit" class="btn btn-primary btn-sm fw-semibold w-100">
                        <i class="bi bi-search me-1"></i> Cari
                    </button>
                    <?php if ($cari !== '' || $filter_jabatan !== ''): ?>
                        <a href="cetak_kartu.php" class="btn btn-outline-secondary btn-sm" title="Reset Filter">
                            <i class="bi bi-arrow-counterclockwise"></i>
                        </a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>

    <!-- Grid Kartu Barcode -->
    <?php if ($daftar->num_rows > 0): ?>
        <div class="row g-3">
            <?php while ($row = $daftar->fetch_assoc()): 
                $foto = !empty($row['foto']) && file_exists(__DIR__ . '/uploads/' . $row['foto']) ? 'uploads/' . $row['foto'] : 'uploads/default.svg';
            ?>
            <div class="col-md-4 col-sm-6">
                <div class="id-card shadow-sm p-0">
                    <div class="id-header">KARTU IDENTITAS SEKOLAH</div>
                    <div class="p-3 text-center">
                        <img src="<?= e($foto) ?>" width="80" height="95" class="rounded border object-fit-cover mb-2">
                        <h6 class="fw-bold mb-0"><?= e($row['nama']) ?></h6>
                        <div class="small text-muted mb-2"><?= e($row['jabatan']) ?> | Kelas: <?= e($row['kelas']) ?></div>
                        <svg class="barcode"
                             jsbarcode-format="CODE128"
                             jsbarcode-value="<?= e($row['nomor_identitas']) ?>"
                             jsbarcode-width="2"
                             jsbarcode-height="48"
                             jsbarcode-fontSize="13">
                        </svg>
                    </div>
                </div>
            </div>
            <?php endwhile; ?>
        </div>
    <?php else: ?>
        <div class="card border-0 shadow-sm">
            <div class="card-body text-center py-5 text-muted">
                <i class="bi bi-person-badge fs-1 d-block mb-2"></i>
                Tidak ada data kartu siswa/guru yang sesuai dengan pencarian.
            </div>
        </div>
    <?php endif; ?>

    <!-- Navigasi Pagination -->
    <?php if ($total_pages > 1): ?>
    <div class="card border-0 shadow-sm mt-4 no-print">
        <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-2 py-3">
            <div class="small text-muted">
                Menampilkan <b><?= $offset + 1 ?></b> – <b><?= min($offset + $limit, $total_data) ?></b> dari <b><?= $total_data ?></b> kartu (Halaman <?= $page ?> dari <?= $total_pages ?>)
            </div>
            <nav aria-label="Navigasi halaman kartu">
                <ul class="pagination pagination-sm mb-0">
                    <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= e(urlHalamanKartu($page - 1, $cari, $filter_jabatan, $limit)) ?>">&laquo; Sebelumnya</a>
                    </li>

                    <?php
                    $start_page = max(1, $page - 2);
                    $end_page   = min($total_pages, $page + 2);

                    if ($start_page > 1) {
                        echo '<li class="page-item"><a class="page-link" href="' . e(urlHalamanKartu(1, $cari, $filter_jabatan, $limit)) . '">1</a></li>';
                        if ($start_page > 2) {
                            echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                        }
                    }

                    for ($i = $start_page; $i <= $end_page; $i++):
                    ?>
                        <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                            <a class="page-link" href="<?= e(urlHalamanKartu($i, $cari, $filter_jabatan, $limit)) ?>"><?= $i ?></a>
                        </li>
                    <?php
                    endfor;

                    if ($end_page < $total_pages) {
                        if ($end_page < $total_pages - 1) {
                            echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                        }
                        echo '<li class="page-item"><a class="page-link" href="' . e(urlHalamanKartu($total_pages, $cari, $filter_jabatan, $limit)) . '">' . $total_pages . '</a></li>';
                    }
                    ?>

                    <li class="page-item <?= $page >= $total_pages ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= e(urlHalamanKartu($page + 1, $cari, $filter_jabatan, $limit)) ?>">Berikutnya &raquo;</a>
                    </li>
                </ul>
            </nav>
        </div>
    </div>
    <?php endif; ?>
</div>

<script>
    if (document.querySelectorAll('.barcode').length > 0) {
        JsBarcode(".barcode").init();
    }
</script>
<?php include 'footer.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
