<?php
require_once 'auth_check.php';

// Pastikan kolom no_wa di anggota & kolom keterangan di absensi tersedia otomatis
$cek_col_wa = $conn->query("SHOW COLUMNS FROM `anggota` LIKE 'no_wa'");
if ($cek_col_wa && $cek_col_wa->num_rows === 0) {
    $conn->query("ALTER TABLE `anggota` ADD COLUMN `no_wa` VARCHAR(25) DEFAULT NULL AFTER `kelas`");
}
$cek_col_ket = $conn->query("SHOW COLUMNS FROM `absensi` LIKE 'keterangan'");
if ($cek_col_ket && $cek_col_ket->num_rows === 0) {
    $conn->query("ALTER TABLE `absensi` ADD COLUMN `keterangan` VARCHAR(255) DEFAULT NULL AFTER `status`");
}

$pesan      = '';
$tipe_pesan = 'success';

// Proses Simpan Keterangan (Sakit / Izin / Dispensasi)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_keterangan'])) {
    $anggota_id    = (int)($_POST['anggota_id'] ?? 0);
    $status_ket    = $_POST['status_ket'] ?? 'Izin';
    $tgl_mulai_k   = $_POST['tgl_mulai_ket'] ?? '';
    $tgl_selesai_k = $_POST['tgl_selesai_ket'] ?? $tgl_mulai_k;
    $catatan       = trim($_POST['keterangan'] ?? '');
    $admin_nama    = $_SESSION['admin_nama'] ?? 'Admin';

    if (!in_array($status_ket, ['Sakit', 'Izin', 'Dispensasi'])) {
        $status_ket = 'Izin';
    }
    if ($tgl_selesai_k === '' || $tgl_selesai_k < $tgl_mulai_k) {
        $tgl_selesai_k = $tgl_mulai_k;
    }

    if ($anggota_id <= 0 || $tgl_mulai_k === '') {
        $tipe_pesan = 'danger';
        $pesan = 'Pilih nama siswa/guru/staf dari daftar dan tentukan tanggal terlebih dahulu.';
    } else {
        $start_ts     = strtotime($tgl_mulai_k);
        $end_ts       = strtotime($tgl_selesai_k);
        $selisih_hari = (int)round(($end_ts - $start_ts) / 86400);

        if ($selisih_hari > 31) {
            $tipe_pesan = 'danger';
            $pesan = 'Rentang tanggal maksimal 31 hari dalam satu kali input.';
        } else {
            $berhasil = 0;
            $dilewati = 0;

            for ($ts = $start_ts; $ts <= $end_ts; $ts += 86400) {
                $tgl_loop = date('Y-m-d', $ts);

                // Cek apakah sudah ada data absensi pada tanggal tersebut
                $cek = $conn->prepare("SELECT id, jam_datang, status FROM absensi WHERE anggota_id = ? AND tanggal = ? LIMIT 1");
                $cek->bind_param("is", $anggota_id, $tgl_loop);
                $cek->execute();
                $existing = $cek->get_result()->fetch_assoc();
                $cek->close();

                if ($existing) {
                    // Jika sudah scan hadir, jangan timpa otomatis
                    if (!empty($existing['jam_datang']) && $existing['status'] === 'Hadir') {
                        $dilewati++;
                    } else {
                        $upd = $conn->prepare("UPDATE absensi SET status = ?, keterangan = ?, admin_datang = ? WHERE id = ?");
                        $upd->bind_param("sssi", $status_ket, $catatan, $admin_nama, $existing['id']);
                        if ($upd->execute()) {
                            $berhasil++;
                        }
                        $upd->close();
                    }
                } else {
                    $ins = $conn->prepare("INSERT INTO absensi (anggota_id, tanggal, jam_datang, admin_datang, jam_pulang, admin_pulang, status, keterangan) VALUES (?, ?, NULL, ?, NULL, NULL, ?, ?)");
                    $ins->bind_param("issss", $anggota_id, $tgl_loop, $admin_nama, $status_ket, $catatan);
                    if ($ins->execute()) {
                        $berhasil++;
                    }
                    $ins->close();
                }
            }

            if ($berhasil > 0) {
                $pesan = "Keterangan <b>" . e($status_ket) . "</b> berhasil disimpan untuk <b>{$berhasil} hari</b>.";
                if ($dilewati > 0) {
                    $pesan .= " ({$dilewati} hari dilewati karena sudah tercatat hadir melalui scan barcode.)";
                }
            } else {
                $tipe_pesan = 'warning';
                $pesan = "Tidak ada data baru disimpan karena pada tanggal tersebut sudah tercatat hadir melalui scan barcode.";
            }
        }
    }
}

// Hapus entri absensi / keterangan tertentu
if (isset($_GET['hapus_absen'])) {
    $id_hapus = (int)$_GET['hapus_absen'];
    $del = $conn->prepare("DELETE FROM absensi WHERE id = ?");
    $del->bind_param("i", $id_hapus);
    if ($del->execute()) {
        $pesan = "Data catatan kehadiran/keterangan berhasil dihapus.";
    }
    $del->close();
}

// Fungsi normalisasi nomor HP Indonesia ke format internasional WhatsApp (628xxx)
function formatNomorWA($nomor) {
    $clean = preg_replace('/[^0-9]/', '', (string)$nomor);
    if ($clean === '') return '';
    if (substr($clean, 0, 1) === '0') {
        $clean = '62' . substr($clean, 1);
    } elseif (substr($clean, 0, 1) === '8') {
        $clean = '62' . $clean;
    }
    return $clean;
}

// Fungsi pembuat URL otomatis WhatsApp App / WhatsApp Web
function buatLinkWhatsApp($row) {
    $no_wa = formatNomorWA($row['no_wa'] ?? '');
    if ($no_wa === '') return '';

    $tanggal_indo = formatTanggalIndo($row['tanggal']);
    $status_row   = $row['status'] ?? 'Hadir';
    $catatan_row  = trim($row['keterangan'] ?? '');

    $pesan  = "*INFORMASI KEHADIRAN SEKOLAH*\n";
    $pesan .= "----------------------------------\n";
    $pesan .= "Nama : " . $row['nama'] . "\n";
    $pesan .= "No. Identitas : " . $row['nomor_identitas'] . "\n";
    $pesan .= "Jabatan / Kelas : " . $row['jabatan'] . " (" . $row['kelas'] . ")\n";
    $pesan .= "Tanggal : " . $tanggal_indo . "\n";

    if (in_array($status_row, ['Sakit', 'Izin', 'Dispensasi'])) {
        $pesan .= "Status : Tidak Hadir (" . $status_row . ")\n";
        if ($catatan_row !== '') {
            $pesan .= "Keterangan : " . $catatan_row . "\n";
        }
    } else {
        $jam_datang = !empty($row['jam_datang']) ? $row['jam_datang'] : '-';
        $jam_pulang = !empty($row['jam_pulang']) ? $row['jam_pulang'] : 'Belum Pulang';
        $ket_hadir  = !empty($row['jam_pulang']) ? 'Lengkap (Datang & Pulang)' : 'Sudah Absen Datang';
        $pesan .= "Jam Datang : " . $jam_datang . "\n";
        $pesan .= "Jam Pulang : " . $jam_pulang . "\n";
        $pesan .= "Status : " . $ket_hadir . "\n";
    }

    $pesan .= "----------------------------------\n";
    $pesan .= "Terima kasih.";

    return "https://wa.me/" . $no_wa . "?text=" . rawurlencode($pesan);
}

// Parameter Filter & Pagination
$tgl_awal       = $_GET['tgl_awal'] ?? date('Y-m-d');
$tgl_akhir      = $_GET['tgl_akhir'] ?? date('Y-m-d');
$filter_jabatan = $_GET['jabatan'] ?? '';
$filter_status  = $_GET['status'] ?? '';
$filter_kelas   = trim($_GET['kelas'] ?? '');
$cari           = trim($_GET['cari'] ?? '');
$limit          = isset($_GET['limit']) && in_array((int)$_GET['limit'], [10, 20, 50, 100]) ? (int)$_GET['limit'] : 20;
$page           = isset($_GET['page']) && (int)$_GET['page'] > 0 ? (int)$_GET['page'] : 1;

$where_sql = " WHERE a.tanggal BETWEEN ? AND ?";
$params    = [$tgl_awal, $tgl_akhir];
$types     = "ss";

if ($filter_jabatan !== '') {
    $where_sql .= " AND g.jabatan = ?";
    $params[]   = $filter_jabatan;
    $types     .= "s";
}
if ($filter_status !== '') {
    $where_sql .= " AND a.status = ?";
    $params[]   = $filter_status;
    $types     .= "s";
}
if ($filter_kelas !== '') {
    $where_sql .= " AND g.kelas LIKE ?";
    $params[]   = "%$filter_kelas%";
    $types     .= "s";
}
if ($cari !== '') {
    $where_sql .= " AND (g.nama LIKE ? OR g.nomor_identitas LIKE ?)";
    $like       = "%$cari%";
    $params[]   = $like;
    $params[]   = $like;
    $types     .= "ss";
}

// Hitung Total Data untuk Pagination
$count_sql = "SELECT COUNT(*) AS total 
              FROM absensi a 
              JOIN anggota g ON a.anggota_id = g.id" . $where_sql;
$stmt_count = $conn->prepare($count_sql);
$stmt_count->bind_param($types, ...$params);
$stmt_count->execute();
$total_data = (int)($stmt_count->get_result()->fetch_assoc()['total'] ?? 0);
$stmt_count->close();

$total_pages = max(1, (int)ceil($total_data / $limit));
if ($page > $total_pages) {
    $page = $total_pages;
}
$offset = ($page - 1) * $limit;

// Ambil Data Absensi Per Halaman
$sql = "SELECT a.*, g.nomor_identitas, g.nama, g.jabatan, g.kelas, g.no_wa, g.foto 
        FROM absensi a 
        JOIN anggota g ON a.anggota_id = g.id"
        . $where_sql .
        " ORDER BY a.tanggal DESC, a.id DESC LIMIT ? OFFSET ?";

$data_params = array_merge($params, [$limit, $offset]);
$data_types  = $types . "ii";

$stmt = $conn->prepare($sql);
$stmt->bind_param($data_types, ...$data_params);
$stmt->execute();
$data_absensi = $stmt->get_result();

// Ambil daftar anggota untuk pilihan Searchable Combobox pada modal Tambah Keterangan
$daftar_anggota = $conn->query("SELECT id, nomor_identitas, nama, jabatan, kelas FROM anggota ORDER BY jabatan ASC, kelas ASC, nama ASC")->fetch_all(MYSQLI_ASSOC);

$export_query = http_build_query([
    'tgl_awal'  => $tgl_awal,
    'tgl_akhir' => $tgl_akhir,
    'jabatan'   => $filter_jabatan,
    'kelas'     => $filter_kelas
]);

function urlHalamanRekap($target_page, $tgl_awal, $tgl_akhir, $filter_jabatan, $filter_status, $filter_kelas, $cari, $limit) {
    return '?' . http_build_query([
        'tgl_awal'  => $tgl_awal,
        'tgl_akhir' => $tgl_akhir,
        'jabatan'   => $filter_jabatan,
        'status'    => $filter_status,
        'kelas'     => $filter_kelas,
        'cari'      => $cari,
        'limit'     => $limit,
        'page'      => $target_page
    ]);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rekap &amp; Export Excel Absensi</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        /* Gaya kolom pencarian terpadu (Searchable Combobox) */
        .searchable-dropdown-list {
            max-height: 240px;
            overflow-y: auto;
            z-index: 1060;
            background: #ffffff;
        }
        .searchable-dropdown-list .list-group-item.active-highlight {
            background-color: #e0e7ff;
            color: #1e3a8a;
            border-color: #c7d2fe;
        }
    </style>
</head>
<body class="bg-light d-flex flex-column min-vh-100">
<?php include 'navbar.php'; ?>

<div class="container py-4">
    <?php if ($pesan !== ''): ?>
        <div class="alert alert-<?= $tipe_pesan ?> alert-dismissible fade show">
            <?= $pesan ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <div>
            <h4 class="fw-bold mb-0">Laporan Kehadiran &amp; Keterangan</h4>
            <p class="text-muted small mb-0">Kelola kehadiran, input keterangan Sakit/Izin, kirim WhatsApp, atau cetak laporan.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-warning fw-semibold text-dark" data-bs-toggle="modal" data-bs-target="#modalKeterangan">
                <i class="bi bi-journal-plus me-1"></i> Tambah Keterangan (Sakit/Izin)
            </button>
            <a href="export_excel.php?<?= e($export_query) ?>" class="btn btn-success fw-semibold">
                <i class="bi bi-file-earmark-excel-fill me-1"></i> Export Excel (.xls)
            </a>
        </div>
    </div>

    <!-- Form Filter -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-md-2 col-6">
                    <label class="form-label small fw-semibold">Dari Tanggal</label>
                    <input type="date" name="tgl_awal" class="form-control form-control-sm" value="<?= e($tgl_awal) ?>">
                </div>
                <div class="col-md-2 col-6">
                    <label class="form-label small fw-semibold">Sampai Tanggal</label>
                    <input type="date" name="tgl_akhir" class="form-control form-control-sm" value="<?= e($tgl_akhir) ?>">
                </div>
                <div class="col-md-2 col-6">
                    <label class="form-label small fw-semibold">Jabatan</label>
                    <select name="jabatan" class="form-select form-select-sm">
                        <option value="">Semua Jabatan</option>
                        <option value="Siswa" <?= $filter_jabatan === 'Siswa' ? 'selected' : '' ?>>Siswa</option>
                        <option value="Guru" <?= $filter_jabatan === 'Guru' ? 'selected' : '' ?>>Guru</option>
                        <option value="Staf" <?= $filter_jabatan === 'Staf' ? 'selected' : '' ?>>Staf</option>
                    </select>
                </div>
                <div class="col-md-2 col-6">
                    <label class="form-label small fw-semibold">Status</label>
                    <select name="status" class="form-select form-select-sm">
                        <option value="">Semua Status</option>
                        <option value="Hadir" <?= $filter_status === 'Hadir' ? 'selected' : '' ?>>Hadir</option>
                        <option value="Sakit" <?= $filter_status === 'Sakit' ? 'selected' : '' ?>>Sakit</option>
                        <option value="Izin" <?= $filter_status === 'Izin' ? 'selected' : '' ?>>Izin</option>
                        <option value="Dispensasi" <?= $filter_status === 'Dispensasi' ? 'selected' : '' ?>>Dispensasi</option>
                    </select>
                </div>
                <div class="col-md-2 col-6">
                    <label class="form-label small fw-semibold">Cari Nama / ID / Kelas</label>
                    <input type="text" name="cari" class="form-control form-control-sm" placeholder="Nama / NIS..." value="<?= e($cari) ?>">
                </div>
                <div class="col-md-1 col-3">
                    <label class="form-label small fw-semibold">Baris</label>
                    <select name="limit" class="form-select form-select-sm">
                        <?php foreach ([10, 20, 50, 100] as $opt): ?>
                            <option value="<?= $opt ?>" <?= $limit === $opt ? 'selected' : '' ?>><?= $opt ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-1 col-3 d-grid">
                    <button type="submit" class="btn btn-primary btn-sm fw-semibold">
                        <i class="bi bi-funnel-fill"></i> Filter
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Tabel Data -->
    <div class="card border-0 shadow-sm">
        <div class="card-body table-responsive p-0">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-primary">
                    <tr>
                        <th class="ps-3">No</th>
                        <th>Foto</th>
                        <th>Tanggal</th>
                        <th>No. Identitas</th>
                        <th>Nama</th>
                        <th>Jabatan / Kelas</th>
                        <th>Jam Datang</th>
                        <th>Jam Pulang</th>
                        <th>Status &amp; Keterangan</th>
                        <th>Admin</th>
                        <th class="pe-3 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($data_absensi->num_rows > 0): $no = $offset + 1; ?>
                    <?php while ($row = $data_absensi->fetch_assoc()): 
                        $foto = !empty($row['foto']) && file_exists(__DIR__ . '/uploads/' . $row['foto'])
                            ? 'uploads/' . $row['foto']
                            : 'uploads/default.svg';
                        $wa_link = buatLinkWhatsApp($row);
                        $st = $row['status'] ?? 'Hadir';
                        $is_ket = in_array($st, ['Sakit', 'Izin', 'Dispensasi']);
                        $hapus_url = '?' . http_build_query([
                            'hapus_absen' => $row['id'],
                            'tgl_awal'    => $tgl_awal,
                            'tgl_akhir'   => $tgl_akhir,
                            'jabatan'     => $filter_jabatan,
                            'status'      => $filter_status,
                            'kelas'       => $filter_kelas,
                            'cari'        => $cari,
                            'limit'       => $limit,
                            'page'        => $page
                        ]);
                    ?>
                    <tr class="<?= $is_ket ? 'table-warning' : '' ?>">
                        <td class="ps-3"><?= $no++ ?></td>
                        <td><img src="<?= e($foto) ?>" width="42" height="48" class="rounded object-fit-cover border" alt="Foto"></td>
                        <td class="text-nowrap"><?= formatTanggalAngka($row['tanggal']) ?></td>
                        <td class="fw-semibold"><?= e($row['nomor_identitas']) ?></td>
                        <td class="fw-semibold"><?= e($row['nama']) ?></td>
                        <td>
                            <span class="badge bg-secondary"><?= e($row['jabatan']) ?></span>
                            <div class="small text-muted"><?= e($row['kelas']) ?></div>
                        </td>
                        <td>
                            <?php if ($is_ket): ?>
                                <span class="text-muted">-</span>
                            <?php else: ?>
                                <span class="badge bg-success"><?= e($row['jam_datang'] ?? '-') ?></span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($is_ket): ?>
                                <span class="text-muted">-</span>
                            <?php elseif (!empty($row['jam_pulang'])): ?>
                                <span class="badge bg-info text-dark"><?= e($row['jam_pulang']) ?></span>
                            <?php else: ?>
                                <span class="badge bg-warning text-dark">Belum Pulang</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($st === 'Sakit'): ?>
                                <span class="badge bg-danger">Sakit</span>
                            <?php elseif ($st === 'Izin'): ?>
                                <span class="badge bg-warning text-dark">Izin</span>
                            <?php elseif ($st === 'Dispensasi'): ?>
                                <span class="badge bg-primary">Dispensasi</span>
                            <?php else: ?>
                                <span class="badge bg-success-subtle text-success border border-success-subtle">Hadir</span>
                            <?php endif; ?>

                            <?php if (!empty($row['keterangan'])): ?>
                                <div class="small text-dark mt-1"><i class="bi bi-chat-left-text me-1"></i><?= e($row['keterangan']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="small text-muted text-nowrap">
                            <?php if ($is_ket): ?>
                                Input: <?= e($row['admin_datang'] ?? '-') ?>
                            <?php else: ?>
                                Datang: <?= e($row['admin_datang'] ?? '-') ?><br>
                                Pulang: <?= e($row['admin_pulang'] ?? '-') ?>
                            <?php endif; ?>
                        </td>
                        <td class="pe-3 text-center text-nowrap">
                            <div class="d-inline-flex gap-1">
                                <?php if ($wa_link !== ''): ?>
                                    <a href="<?= e($wa_link) ?>"
                                       target="_blank"
                                       rel="noopener noreferrer"
                                       class="btn btn-sm btn-success fw-semibold"
                                       title="Kirim laporan ke WhatsApp <?= e($row['no_wa']) ?>">
                                        <i class="bi bi-whatsapp"></i> WA
                                    </a>
                                <?php else: ?>
                                    <a href="anggota.php?cari=<?= urlencode($row['nomor_identitas']) ?>"
                                       class="btn btn-sm btn-outline-secondary"
                                       title="Nomor WA belum diisi">
                                        <i class="bi bi-whatsapp"></i>
                                    </a>
                                <?php endif; ?>

                                <a href="<?= e($hapus_url) ?>"
                                   class="btn btn-sm btn-outline-danger"
                                   title="Hapus catatan ini"
                                   onclick="return confirm('Hapus catatan kehadiran/keterangan ini?')">
                                    <i class="bi bi-trash"></i>
                                </a>
                            </div>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="11" class="text-center py-4 text-muted">Tidak ada data absensi atau keterangan pada rentang tanggal yang dipilih.</td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Navigasi Pagination -->
        <?php if ($total_pages > 1): ?>
        <div class="card-footer bg-white d-flex flex-wrap justify-content-between align-items-center gap-2 py-3">
            <div class="small text-muted">
                Menampilkan <b><?= $offset + 1 ?></b> – <b><?= min($offset + $limit, $total_data) ?></b> dari <b><?= $total_data ?></b> data
            </div>
            <nav aria-label="Navigasi halaman rekap">
                <ul class="pagination pagination-sm mb-0">
                    <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= e(urlHalamanRekap($page - 1, $tgl_awal, $tgl_akhir, $filter_jabatan, $filter_status, $filter_kelas, $cari, $limit)) ?>">&laquo;</a>
                    </li>
                    <?php
                    $start_page = max(1, $page - 2);
                    $end_page   = min($total_pages, $page + 2);

                    if ($start_page > 1) {
                        echo '<li class="page-item"><a class="page-link" href="' . e(urlHalamanRekap(1, $tgl_awal, $tgl_akhir, $filter_jabatan, $filter_status, $filter_kelas, $cari, $limit)) . '">1</a></li>';
                        if ($start_page > 2) {
                            echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                        }
                    }

                    for ($i = $start_page; $i <= $end_page; $i++):
                    ?>
                        <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                            <a class="page-link" href="<?= e(urlHalamanRekap($i, $tgl_awal, $tgl_akhir, $filter_jabatan, $filter_status, $filter_kelas, $cari, $limit)) ?>"><?= $i ?></a>
                        </li>
                    <?php
                    endfor;

                    if ($end_page < $total_pages) {
                        if ($end_page < $total_pages - 1) {
                            echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                        }
                        echo '<li class="page-item"><a class="page-link" href="' . e(urlHalamanRekap($total_pages, $tgl_awal, $tgl_akhir, $filter_jabatan, $filter_status, $filter_kelas, $cari, $limit)) . '">' . $total_pages . '</a></li>';
                    }
                    ?>
                    <li class="page-item <?= $page >= $total_pages ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= e(urlHalamanRekap($page + 1, $tgl_awal, $tgl_akhir, $filter_jabatan, $filter_status, $filter_kelas, $cari, $limit)) ?>">&raquo;</a>
                    </li>
                </ul>
            </nav>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Modal Tambah Keterangan (Satu Kolom Pencarian + Pilihan Terpadu) -->
<div class="modal fade" id="modalKeterangan" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form method="POST" id="formModalKeterangan">
                <input type="hidden" name="simpan_keterangan" value="1">
                <div class="modal-header bg-warning bg-opacity-25">
                    <h5 class="modal-title fw-bold">
                        <i class="bi bi-journal-plus text-warning me-1"></i> Tambah Keterangan Tidak Hadir
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Cari / Pilih Nama Siswa / Guru / Staf <span class="text-danger">*</span></label>
                        <div class="position-relative" id="comboboxRekapAnggota">
                            <input type="hidden" name="anggota_id" id="rekapAnggotaId" value="">
                            <div class="input-group">
                                <span class="input-group-text bg-white"><i class="bi bi-search text-primary"></i></span>
                                <input type="text"
                                       id="rekapAnggotaInput"
                                       class="form-control"
                                       placeholder="Ketik nama, NIS/NIP, atau klik untuk memilih..."
                                       autocomplete="off"
                                       required>
                                <button type="button"
                                        id="rekapAnggotaClear"
                                        class="btn btn-outline-secondary d-none"
                                        title="Hapus pilihan">
                                    <i class="bi bi-x-lg"></i>
                                </button>
                            </div>

                            <div id="rekapAnggotaList" class="list-group position-absolute w-100 shadow border mt-1 d-none searchable-dropdown-list">
                                <?php foreach ($daftar_anggota as $ang):
                                    $label_lengkap = $ang['nama'] . ' (' . $ang['nomor_identitas'] . ' - ' . $ang['jabatan'] . ($ang['kelas'] !== '-' ? ' / ' . $ang['kelas'] : '') . ')';
                                ?>
                                    <button type="button"
                                            class="list-group-item list-group-item-action py-2 px-3 small combobox-item"
                                            data-id="<?= $ang['id'] ?>"
                                            data-noid="<?= e(strtolower($ang['nomor_identitas'])) ?>"
                                            data-nama="<?= e(strtolower($ang['nama'])) ?>"
                                            data-search="<?= e(strtolower($ang['nama'] . ' ' . $ang['nomor_identitas'] . ' ' . $ang['jabatan'] . ' ' . $ang['kelas'])) ?>"
                                            data-label="<?= e($label_lengkap) ?>">
                                        <div class="d-flex justify-content-between align-items-center">
                                            <span class="fw-semibold"><?= e($ang['nama']) ?></span>
                                            <span class="badge bg-secondary"><?= e($ang['jabatan']) ?><?= $ang['kelas'] !== '-' ? ' • ' . e($ang['kelas']) : '' ?></span>
                                        </div>
                                        <div class="text-muted" style="font-size: 0.75rem;">ID: <code><?= e($ang['nomor_identitas']) ?></code></div>
                                    </button>
                                <?php endforeach; ?>
                                <div class="list-group-item text-center text-muted small py-2 d-none combobox-empty">
                                    Data nama atau nomor identitas tidak ditemukan.
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Jenis Keterangan</label>
                        <div class="btn-group w-100" role="group">
                            <input type="radio" class="btn-check" name="status_ket" id="ketSakit" value="Sakit" checked>
                            <label class="btn btn-outline-danger" for="ketSakit"><i class="bi bi-bandaid me-1"></i> Sakit</label>

                            <input type="radio" class="btn-check" name="status_ket" id="ketIzin" value="Izin">
                            <label class="btn btn-outline-warning text-dark" for="ketIzin"><i class="bi bi-envelope-paper me-1"></i> Izin</label>

                            <input type="radio" class="btn-check" name="status_ket" id="ketDispen" value="Dispensasi">
                            <label class="btn btn-outline-primary" for="ketDispen"><i class="bi bi-award me-1"></i> Dispensasi</label>
                        </div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Dari Tanggal</label>
                            <input type="date" name="tgl_mulai_ket" class="form-control" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Sampai Tanggal</label>
                            <input type="date" name="tgl_selesai_ket" class="form-control" value="<?= date('Y-m-d') ?>" required>
                            <small class="text-muted" style="font-size: 0.72rem;">Samakan tanggal jika hanya 1 hari.</small>
                        </div>
                    </div>

                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Alasan / Catatan Keterangan (Opsional)</label>
                        <textarea name="keterangan" class="form-control" rows="2" placeholder="Contoh: Demam (surat dokter), Izin acara keluarga, Tugas lomba..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary fw-semibold">
                        <i class="bi bi-save me-1"></i> Simpan Keterangan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php if (file_exists(__DIR__ . '/footer.php')) include 'footer.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Kolom Pencarian & Pilihan Terpadu (Searchable Combobox)
(function () {
    const wrapper     = document.getElementById('comboboxRekapAnggota');
    const hiddenInput = document.getElementById('rekapAnggotaId');
    const textInput   = document.getElementById('rekapAnggotaInput');
    const clearBtn    = document.getElementById('rekapAnggotaClear');
    const listBox     = document.getElementById('rekapAnggotaList');
    const form        = document.getElementById('formModalKeterangan');

    if (!wrapper || !hiddenInput || !textInput || !listBox) return;

    const items    = Array.from(listBox.querySelectorAll('.combobox-item'));
    const emptyMsg = listBox.querySelector('.combobox-empty');
    let highlightIndex = -1;

    function getVisibleItems() {
        return items.filter(el => !el.classList.contains('d-none'));
    }

    function updateHighlight() {
        const visible = getVisibleItems();
        items.forEach(el => el.classList.remove('active-highlight'));
        if (highlightIndex >= 0 && highlightIndex < visible.length) {
            visible[highlightIndex].classList.add('active-highlight');
            visible[highlightIndex].scrollIntoView({ block: 'nearest' });
        }
    }

    function filterList(showAll = false) {
        const keyword = showAll ? '' : textInput.value.trim().toLowerCase();
        let countVisible = 0;

        items.forEach(item => {
            const hay = item.dataset.search || '';
            if (keyword === '' || hay.includes(keyword)) {
                item.classList.remove('d-none');
                countVisible++;
            } else {
                item.classList.add('d-none');
            }
        });

        if (emptyMsg) {
            emptyMsg.classList.toggle('d-none', countVisible > 0);
        }
        highlightIndex = countVisible > 0 ? 0 : -1;
        updateHighlight();
    }

    function openList(showAll = false) {
        filterList(showAll);
        listBox.classList.remove('d-none');
    }

    function closeList() {
        listBox.classList.add('d-none');
        highlightIndex = -1;
    }

    function selectItem(item) {
        hiddenInput.value = item.dataset.id;
        textInput.value   = item.dataset.label;
        clearBtn.classList.remove('d-none');
        closeList();
    }

    textInput.addEventListener('focus', () => openList(hiddenInput.value !== ''));
    textInput.addEventListener('click', () => openList(hiddenInput.value !== ''));

    textInput.addEventListener('input', () => {
        hiddenInput.value = '';
        clearBtn.classList.toggle('d-none', textInput.value.trim() === '');
        openList(false);
    });

    textInput.addEventListener('keydown', (e) => {
        const visible = getVisibleItems();
        if (e.key === 'ArrowDown') {
            e.preventDefault();
            if (listBox.classList.contains('d-none')) {
                openList(false);
            } else if (visible.length > 0) {
                highlightIndex = (highlightIndex + 1) % visible.length;
                updateHighlight();
            }
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            if (visible.length > 0) {
                highlightIndex = (highlightIndex - 1 + visible.length) % visible.length;
                updateHighlight();
            }
        } else if (e.key === 'Enter') {
            if (!listBox.classList.contains('d-none') && highlightIndex >= 0 && visible[highlightIndex]) {
                e.preventDefault();
                selectItem(visible[highlightIndex]);
            }
        } else if (e.key === 'Escape') {
            closeList();
        }
    });

    items.forEach(item => {
        item.addEventListener('click', () => selectItem(item));
    });

    clearBtn.addEventListener('click', () => {
        hiddenInput.value = '';
        textInput.value   = '';
        clearBtn.classList.add('d-none');
        textInput.focus();
        openList(true);
    });

    document.addEventListener('click', (e) => {
        if (!wrapper.contains(e.target)) {
            closeList();
        }
    });

    form.addEventListener('submit', (e) => {
        if (hiddenInput.value === '') {
            const rawVal     = textInput.value.trim().toLowerCase();
            const exactMatch = items.find(el => el.dataset.noid === rawVal || el.dataset.nama === rawVal);
            const visible    = getVisibleItems();

            if (exactMatch) {
                selectItem(exactMatch);
            } else if (rawVal !== '' && visible.length === 1) {
                selectItem(visible[0]);
            } else {
                e.preventDefault();
                alert('Silakan pilih salah satu nama siswa/guru/staf dari daftar yang muncul.');
                textInput.focus();
                openList(false);
            }
        }
    });
})();
</script>
</body>
</html>
