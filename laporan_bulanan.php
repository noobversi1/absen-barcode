<?php
require_once 'auth_check.php';

// Pastikan kolom keterangan tersedia otomatis
$cek_col_ket = $conn->query("SHOW COLUMNS FROM `absensi` LIKE 'keterangan'");
if ($cek_col_ket && $cek_col_ket->num_rows === 0) {
    $conn->query("ALTER TABLE `absensi` ADD COLUMN `keterangan` VARCHAR(255) DEFAULT NULL AFTER `status`");
}

$daftar_bulan = [
    '01' => 'Januari',
    '02' => 'Februari',
    '03' => 'Maret',
    '04' => 'April',
    '05' => 'Mei',
    '06' => 'Juni',
    '07' => 'Juli',
    '08' => 'Agustus',
    '09' => 'September',
    '10' => 'Oktober',
    '11' => 'November',
    '12' => 'Desember'
];

$nama_hari_indo = [
    'Sunday'    => 'Minggu',
    'Monday'    => 'Senin',
    'Tuesday'   => 'Selasa',
    'Wednesday' => 'Rabu',
    'Thursday'  => 'Kamis',
    'Friday'    => 'Jumat',
    'Saturday'  => 'Sabtu'
];

// Parameter pilihan anggota, bulan, dan tahun
$anggota_id = isset($_GET['anggota_id']) ? (int)$_GET['anggota_id'] : (int)($_POST['anggota_id'] ?? 0);
$q_anggota  = trim($_GET['q_anggota'] ?? '');
$bulan      = isset($_GET['bulan']) && isset($daftar_bulan[$_GET['bulan']]) ? $_GET['bulan'] : date('m');
$tahun      = isset($_GET['tahun']) && preg_match('/^\d{4}$/', $_GET['tahun']) ? $_GET['tahun'] : date('Y');
$filter_jbt = $_GET['jabatan'] ?? '';

$pesan      = '';
$tipe_pesan = 'success';

// Proses simpan keterangan langsung dari halaman laporan bulanan
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_keterangan_bulanan'])) {
    $target_id     = (int)($_POST['anggota_id'] ?? 0);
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

    if ($target_id > 0 && $tgl_mulai_k !== '') {
        $start_ts = strtotime($tgl_mulai_k);
        $end_ts   = strtotime($tgl_selesai_k);
        $berhasil = 0;

        for ($ts = $start_ts; $ts <= $end_ts; $ts += 86400) {
            $tgl_loop = date('Y-m-d', $ts);
            $cek = $conn->prepare("SELECT id, jam_datang, status FROM absensi WHERE anggota_id = ? AND tanggal = ? LIMIT 1");
            $cek->bind_param("is", $target_id, $tgl_loop);
            $cek->execute();
            $existing = $cek->get_result()->fetch_assoc();
            $cek->close();

            if ($existing) {
                if (empty($existing['jam_datang']) || $existing['status'] !== 'Hadir') {
                    $upd = $conn->prepare("UPDATE absensi SET status = ?, keterangan = ?, admin_datang = ? WHERE id = ?");
                    $upd->bind_param("sssi", $status_ket, $catatan, $admin_nama, $existing['id']);
                    if ($upd->execute()) $berhasil++;
                    $upd->close();
                }
            } else {
                $ins = $conn->prepare("INSERT INTO absensi (anggota_id, tanggal, jam_datang, admin_datang, jam_pulang, admin_pulang, status, keterangan) VALUES (?, ?, NULL, ?, NULL, NULL, ?, ?)");
                $ins->bind_param("issss", $target_id, $tgl_loop, $admin_nama, $status_ket, $catatan);
                if ($ins->execute()) $berhasil++;
                $ins->close();
            }
        }

        $anggota_id = $target_id;
        $bulan = date('m', $start_ts);
        $tahun = date('Y', $start_ts);
        $pesan = "Keterangan <b>" . e($status_ket) . "</b> berhasil ditambahkan ({$berhasil} hari).";
    } else {
        $tipe_pesan = 'danger';
        $pesan = "Pilih nama siswa/guru/staf terlebih dahulu sebelum menyimpan keterangan.";
    }
}

// Fallback pencarian jika user mengetik langsung Nomor Identitas lalu menekan Enter
if ($anggota_id === 0 && $q_anggota !== '') {
    $stmt_cari = $conn->prepare("SELECT id FROM anggota WHERE nomor_identitas = ? OR nama = ? LIMIT 1");
    $stmt_cari->bind_param("ss", $q_anggota, $q_anggota);
    $stmt_cari->execute();
    $found = $stmt_cari->get_result()->fetch_assoc();
    $stmt_cari->close();
    if ($found) {
        $anggota_id = (int)$found['id'];
    }
}

// Ambil daftar seluruh anggota untuk pilihan pencarian & dropdown
$sql_anggota = "SELECT id, nomor_identitas, nama, jabatan, kelas FROM anggota";
$params_ang  = [];
$types_ang   = "";

if ($filter_jbt !== '') {
    $sql_anggota .= " WHERE jabatan = ?";
    $params_ang[] = $filter_jbt;
    $types_ang   .= "s";
}
$sql_anggota .= " ORDER BY jabatan ASC, kelas ASC, nama ASC";

$stmt_ang = $conn->prepare($sql_anggota);
if ($types_ang !== "") {
    $stmt_ang->bind_param($types_ang, ...$params_ang);
}
$stmt_ang->execute();
$daftar_anggota = $stmt_ang->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt_ang->close();

// Ambil data detail orang yang dipilih beserta riwayat absensinya selama 1 bulan
$anggota_terpilih = null;
$teks_terpilih    = '';
$data_harian      = [];
$jumlah_hari      = (int)date('t', strtotime("$tahun-$bulan-01"));
$tgl_mulai        = "$tahun-$bulan-01";
$tgl_selesai      = sprintf("%s-%s-%02d", $tahun, $bulan, $jumlah_hari);

$stat_hadir_lengkap = 0;
$stat_belum_pulang  = 0;
$stat_total_masuk   = 0;
$stat_dengan_ket    = 0;
$stat_sakit         = 0;
$stat_izin          = 0;
$stat_dispensasi    = 0;
$stat_tanpa_ket     = 0;

if ($anggota_id > 0) {
    $stmt_detail = $conn->prepare("SELECT * FROM anggota WHERE id = ? LIMIT 1");
    $stmt_detail->bind_param("i", $anggota_id);
    $stmt_detail->execute();
    $anggota_terpilih = $stmt_detail->get_result()->fetch_assoc();
    $stmt_detail->close();

    if ($anggota_terpilih) {
        $teks_terpilih = $anggota_terpilih['nama'] . ' (' . $anggota_terpilih['nomor_identitas'] . ' - ' . $anggota_terpilih['jabatan'] . ($anggota_terpilih['kelas'] !== '-' ? ' / ' . $anggota_terpilih['kelas'] : '') . ')';

        $stmt_abs = $conn->prepare("SELECT * FROM absensi WHERE anggota_id = ? AND tanggal BETWEEN ? AND ? ORDER BY tanggal ASC");
        $stmt_abs->bind_param("iss", $anggota_id, $tgl_mulai, $tgl_selesai);
        $stmt_abs->execute();
        $res_abs = $stmt_abs->get_result();

        while ($row = $res_abs->fetch_assoc()) {
            $data_harian[$row['tanggal']] = $row;
        }
        $stmt_abs->close();

        // Hitung ringkasan kehadiran selama 1 bulan
        for ($d = 1; $d <= $jumlah_hari; $d++) {
            $tgl_cek  = sprintf("%s-%s-%02d", $tahun, $bulan, $d);
            $hari_eng = date('l', strtotime($tgl_cek));
            $rec      = $data_harian[$tgl_cek] ?? null;

            if ($rec) {
                $st_rec = $rec['status'] ?? 'Hadir';
                if (in_array($st_rec, ['Sakit', 'Izin', 'Dispensasi'])) {
                    $stat_dengan_ket++;
                    if ($st_rec === 'Sakit') $stat_sakit++;
                    elseif ($st_rec === 'Izin') $stat_izin++;
                    elseif ($st_rec === 'Dispensasi') $stat_dispensasi++;
                } else {
                    $stat_total_masuk++;
                    if (!empty($rec['jam_pulang'])) {
                        $stat_hadir_lengkap++;
                    } else {
                        $stat_belum_pulang++;
                    }
                }
            } else {
                if ($hari_eng !== 'Sunday' && $tgl_cek <= date('Y-m-d')) {
                    $stat_tanpa_ket++;
                }
            }
        }
    }
}

// Konversi foto profil ke Base64 agar tampil sempurna saat di-render ke PDF maupun dicetak
$foto_src = 'uploads/default.svg';
if ($anggota_terpilih) {
    $foto_file = (!empty($anggota_terpilih['foto']) && file_exists(__DIR__ . '/uploads/' . $anggota_terpilih['foto']))
        ? __DIR__ . '/uploads/' . $anggota_terpilih['foto']
        : __DIR__ . '/uploads/default.svg';

    if (file_exists($foto_file)) {
        $ext  = strtolower(pathinfo($foto_file, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'svg'   => 'image/svg+xml',
            'png'   => 'image/png',
            'webp'  => 'image/webp',
            default => 'image/jpeg',
        };
        $raw = @file_get_contents($foto_file);
        if ($raw !== false) {
            $foto_src = 'data:' . $mime . ';base64,' . base64_encode($raw);
        }
    }
}

$nama_file_pdf = 'Laporan_Kehadiran_Folio_' .
    ($anggota_terpilih ? preg_replace('/[^A-Za-z0-9_\-]/', '_', $anggota_terpilih['nama']) : 'Perorangan') .
    '_' . $daftar_bulan[$bulan] . '_' . $tahun . '.pdf';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cetak Laporan Kehadiran Bulanan (Folio / PDF)</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <style>
        body {
            background-color: #f1f5f9;
        }
        /* Dropdown pencarian nama / ID */
        .searchable-dropdown-list {
            max-height: 260px;
            overflow-y: auto;
            z-index: 1055;
            background: #ffffff;
        }
        .searchable-dropdown-list .list-group-item.active-highlight {
            background-color: #e0e7ff;
            color: #1e3a8a;
            border-color: #c7d2fe;
        }
        /* Lembar Kertas Folio / F4 (215mm x 330mm) */
        .folio-sheet {
            background: #ffffff;
            width: 100%;
            max-width: 215mm;
            margin: 0 auto;
            padding: 13mm 15mm;
            box-shadow: 0 10px 25px rgba(15, 23, 42, 0.08);
            border-radius: 6px;
            color: #0f172a;
            font-family: Arial, Helvetica, sans-serif;
        }
        .kop-surat {
            border-bottom: 3px double #1e3a8a;
            padding-bottom: 10px;
            margin-bottom: 14px;
            text-align: center;
        }
        .kop-surat h4 {
            font-weight: 800;
            color: #1e3a8a;
            letter-spacing: 0.5px;
            margin-bottom: 2px;
            font-size: 15pt;
        }
        .kop-surat p {
            margin: 0;
            font-size: 10pt;
            color: #475569;
        }
        .profil-foto-pdf {
            width: 82px;
            height: 98px;
            object-fit: cover;
            border: 1.5px solid #94a3b8;
            border-radius: 4px;
        }
        .tabel-identitas td {
            padding: 2px 6px;
            font-size: 9.5pt;
            vertical-align: top;
        }
        .ringkasan-box {
            border: 1px solid #cbd5e1;
            border-radius: 4px;
            padding: 6px 8px;
            text-align: center;
            background: #f8fafc;
            height: 100%;
        }
        .ringkasan-box .angka {
            font-size: 13pt;
            font-weight: 700;
            line-height: 1.2;
        }
        .ringkasan-box .label {
            font-size: 8pt;
            font-weight: 600;
            color: #334155;
        }
        .ringkasan-box .sub-info {
            font-size: 7.2pt;
            color: #64748b;
            margin-top: 2px;
        }
        .tabel-laporan {
            width: 100%;
            border-collapse: collapse;
            font-size: 9pt;
        }
        .tabel-laporan th {
            background-color: #1e3a8a !important;
            color: #ffffff !important;
            border: 1px solid #1e3a8a;
            padding: 5.5px 6px;
            text-align: center;
            font-weight: 700;
        }
        .tabel-laporan td {
            border: 1px solid #cbd5e1;
            padding: 4px 6px;
        }
        .row-minggu {
            background-color: #fef2f2 !important;
            color: #991b1b;
        }
        .row-keterangan {
            background-color: #fffbeb !important;
        }
        .ttd-area {
            margin-top: 22px;
            font-size: 9.5pt;
            page-break-inside: avoid;
        }
        /* Ukuran Kertas Folio / F4 (215mm x 330mm) untuk Print Browser */
        @page {
            size: 215mm 330mm;
            margin: 10mm;
        }
        @media print {
            .no-print {
                display: none !important;
            }
            body {
                background: #ffffff !important;
                margin: 0 !important;
                padding: 0 !important;
            }
            .container {
                max-width: 100% !important;
                width: 100% !important;
                padding: 0 !important;
                margin: 0 !important;
            }
            .folio-sheet {
                box-shadow: none !important;
                border-radius: 0 !important;
                padding: 3mm 5mm !important;
                max-width: 100% !important;
            }
            * {
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
        }
    </style>
</head>
<body class="bg-light d-flex flex-column min-vh-100">

<div class="no-print">
    <?php include 'navbar.php'; ?>
</div>

<div class="container py-4">
    <?php if ($pesan !== ''): ?>
        <div class="alert alert-<?= $tipe_pesan ?> alert-dismissible fade show no-print">
            <?= $pesan ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Header & Tombol Aksi -->
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2 no-print">
        <div>
            <h4 class="fw-bold mb-0"><i class="bi bi-file-earmark-pdf-fill text-danger me-1"></i> Laporan Kehadiran Bulanan</h4>
            <p class="text-muted small mb-0">Ketik nama / nomor identitas atau pilih dari daftar, lalu tentukan bulan laporan.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <?php if ($anggota_terpilih): ?>
            <button type="button" onclick="window.print()" class="btn btn-primary fw-semibold">
                <i class="bi bi-printer-fill me-1"></i> Cetak / Simpan PDF
            </button>
            <?php endif; ?>
        </div>
    </div>

    <!-- Form Filter Pemilihan Orang & Bulan -->
    <div class="card border-0 shadow-sm mb-4 no-print">
        <div class="card-body">
            <form method="GET" id="formFilterLaporan" class="row g-2 align-items-end">
                <div class="col-md-2 col-6">
                    <label class="form-label small fw-semibold">Filter Jabatan</label>
                    <select name="jabatan" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="">Semua Jabatan</option>
                        <option value="Siswa" <?= $filter_jbt === 'Siswa' ? 'selected' : '' ?>>Siswa</option>
                        <option value="Guru" <?= $filter_jbt === 'Guru' ? 'selected' : '' ?>>Guru</option>
                        <option value="Staf" <?= $filter_jbt === 'Staf' ? 'selected' : '' ?>>Staf</option>
                    </select>
                </div>

                <!-- Kolom Ketik Cari / Pilih Nama Siswa, Guru, atau Staf -->
                <div class="col-md-5 col-12">
                    <label class="form-label small fw-semibold">Pilih / Cari Nama atau No. ID <span class="text-danger">*</span></label>
                    <div class="position-relative" id="comboboxFilterAnggota">
                        <input type="hidden" name="anggota_id" id="filterAnggotaId" value="<?= $anggota_id > 0 ? $anggota_id : '' ?>">
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-white"><i class="bi bi-search text-primary"></i></span>
                            <input type="text"
                                   id="filterAnggotaInput"
                                   name="q_anggota"
                                   class="form-control"
                                   placeholder="Ketik nama, NIS/NIP, atau klik untuk memilih..."
                                   value="<?= e($teks_terpilih) ?>"
                                   autocomplete="off"
                                   required>
                            <button type="button"
                                    id="filterAnggotaClear"
                                    class="btn btn-outline-secondary <?= $anggota_id > 0 ? '' : 'd-none' ?>"
                                    title="Hapus pilihan">
                                <i class="bi bi-x-lg"></i>
                            </button>
                        </div>

                        <div id="filterAnggotaList" class="list-group position-absolute w-100 shadow border mt-1 d-none searchable-dropdown-list">
                            <?php foreach ($daftar_anggota as $ang):
                                $label_lengkap = $ang['nama'] . ' (' . $ang['nomor_identitas'] . ' - ' . $ang['jabatan'] . ($ang['kelas'] !== '-' ? ' / ' . $ang['kelas'] : '') . ')';
                            ?>
                                <button type="button"
                                        class="list-group-item list-group-item-action py-2 px-3 small combobox-item <?= $anggota_id === (int)$ang['id'] ? 'fw-bold bg-primary-subtle' : '' ?>"
                                        data-id="<?= $ang['id'] ?>"
                                        data-noid="<?= e(strtolower($ang['nomor_identitas'])) ?>"
                                        data-nama="<?= e(strtolower($ang['nama'])) ?>"
                                        data-search="<?= e(strtolower($ang['nama'] . ' ' . $ang['nomor_identitas'] . ' ' . $ang['jabatan'] . ' ' . $ang['kelas'])) ?>"
                                        data-label="<?= e($label_lengkap) ?>">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <span><?= e($ang['nama']) ?></span>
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

                <div class="col-md-2 col-6">
                    <label class="form-label small fw-semibold">Bulan</label>
                    <select name="bulan" class="form-select form-select-sm">
                        <?php foreach ($daftar_bulan as $kode_bln => $nama_bln): ?>
                            <option value="<?= $kode_bln ?>" <?= $bulan === $kode_bln ? 'selected' : '' ?>><?= $nama_bln ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-1 col-6">
                    <label class="form-label small fw-semibold">Tahun</label>
                    <select name="tahun" class="form-select form-select-sm">
                        <?php
                        $tahun_sekarang = (int)date('Y');
                        for ($th = $tahun_sekarang - 2; $th <= $tahun_sekarang + 1; $th++):
                        ?>
                            <option value="<?= $th ?>" <?= (int)$tahun === $th ? 'selected' : '' ?>><?= $th ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
                <div class="col-md-2 d-grid">
                    <button type="submit" class="btn btn-success btn-sm fw-semibold">
                        <i class="bi bi-file-text me-1"></i> Tampilkan Laporan
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Area Pratinjau & Cetak PDF Ukuran Folio (215mm x 330mm) -->
    <?php if ($anggota_terpilih): ?>
        <div id="areaLaporanPDF" class="folio-sheet">
            <div class="kop-surat">
                <h4>LAPORAN KEHADIRAN BULANAN SEKOLAH</h4>
                <p>Periode Bulan: <strong><?= e($daftar_bulan[$bulan]) ?> <?= e($tahun) ?></strong></p>
            </div>

            <!-- Identitas Orang yang Dipilih -->
            <div class="row g-2 align-items-center mb-3">
                <div class="col-auto">
                    <img src="<?= $foto_src ?>" alt="Foto Profil" class="profil-foto-pdf">
                </div>
                <div class="col">
                    <table class="tabel-identitas w-100">
                        <tr>
                            <td style="width: 145px;"><strong>Nama Lengkap</strong></td>
                            <td style="width: 10px;">:</td>
                            <td class="fw-bold"><?= e($anggota_terpilih['nama']) ?></td>
                        </tr>
                        <tr>
                            <td><strong>Nomor Identitas</strong></td>
                            <td>:</td>
                            <td><?= e($anggota_terpilih['nomor_identitas']) ?></td>
                        </tr>
                        <tr>
                            <td><strong>Jabatan</strong></td>
                            <td>:</td>
                            <td><?= e($anggota_terpilih['jabatan']) ?></td>
                        </tr>
                        <tr>
                            <td><strong>Kelas</strong></td>
                            <td>:</td>
                            <td><?= e($anggota_terpilih['kelas']) ?></td>
                        </tr>
                        <tr>
                            <td><strong>Periode Laporan</strong></td>
                            <td>:</td>
                            <td>01 <?= e($daftar_bulan[$bulan]) ?> <?= e($tahun) ?> s/d <?= $jumlah_hari ?> <?= e($daftar_bulan[$bulan]) ?> <?= e($tahun) ?></td>
                        </tr>
                    </table>
                </div>
            </div>

            <!-- Ringkasan Statistik 1 Bulan -->
            <div class="row g-2 mb-3">
                <div class="col-3">
                    <div class="ringkasan-box">
                        <div class="angka text-success"><?= $stat_hadir_lengkap ?></div>
                        <div class="label">Hadir Lengkap</div>
                        <div class="sub-info">Datang &amp; Pulang</div>
                    </div>
                </div>
                <div class="col-3">
                    <div class="ringkasan-box">
                        <div class="angka text-primary"><?= $stat_total_masuk ?></div>
                        <div class="label">Total Hari Masuk</div>
                        <div class="sub-info">Belum Pulang: <?= $stat_belum_pulang ?></div>
                    </div>
                </div>
                <div class="col-3">
                    <div class="ringkasan-box" style="background-color: #fffbeb; border-color: #fcd34d;">
                        <div class="angka" style="color: #b45309;"><?= $stat_dengan_ket ?></div>
                        <div class="label">Tidak Hadir (Ket.)</div>
                        <div class="sub-info">Sakit: <?= $stat_sakit ?> | Izin: <?= $stat_izin ?><?= $stat_dispensasi > 0 ? " | Disp: $stat_dispensasi" : '' ?></div>
                    </div>
                </div>
                <div class="col-3">
                    <div class="ringkasan-box" style="background-color: #fef2f2; border-color: #fecaca;">
                        <div class="angka text-danger"><?= $stat_tanpa_ket ?></div>
                        <div class="label">Tanpa Keterangan</div>
                        <div class="sub-info">Alpa (Hari Kerja)</div>
                    </div>
                </div>
            </div>

            <!-- Tabel Kehadiran 1 Bulan Penuh -->
            <table class="tabel-laporan">
                <thead>
                    <tr>
                        <th style="width: 5%;">No</th>
                        <th style="width: 11%;">Hari</th>
                        <th style="width: 20%;">Tanggal</th>
                        <th style="width: 12%;">Datang</th>
                        <th style="width: 12%;">Pulang</th>
                        <th style="width: 16%;">Status</th>
                        <th style="width: 24%;">Keterangan / Petugas</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    for ($hari = 1; $hari <= $jumlah_hari; $hari++):
                        $tgl_str   = sprintf("%s-%s-%02d", $tahun, $bulan, $hari);
                        $hari_eng  = date('l', strtotime($tgl_str));
                        $hari_id   = $nama_hari_indo[$hari_eng] ?? $hari_eng;
                        $is_minggu = ($hari_eng === 'Sunday');
                        $rec       = $data_harian[$tgl_str] ?? null;
                        $st_rec    = $rec['status'] ?? 'Hadir';
                        $is_ket    = ($rec && in_array($st_rec, ['Sakit', 'Izin', 'Dispensasi']));
                    ?>
                    <tr class="<?= $is_minggu ? 'row-minggu' : ($is_ket ? 'row-keterangan' : '') ?>">
                        <td class="text-center"><?= $hari ?></td>
                        <td><?= $hari_id ?></td>
                        <td><?= formatTanggalIndo($tgl_str) ?></td>
                        <td class="text-center fw-semibold">
                            <?= (!$is_ket && $rec && !empty($rec['jam_datang'])) ? e($rec['jam_datang']) : '-' ?>
                        </td>
                        <td class="text-center fw-semibold">
                            <?php
                            if ($is_ket) {
                                echo '-';
                            } elseif ($rec) {
                                echo !empty($rec['jam_pulang']) ? e($rec['jam_pulang']) : 'Belum Pulang';
                            } else {
                                echo '-';
                            }
                            ?>
                        </td>
                        <td class="text-center">
                            <?php if ($is_ket): ?>
                                <?php if ($st_rec === 'Sakit'): ?>
                                    <span style="color:#dc2626; font-weight:bold;">Sakit</span>
                                <?php elseif ($st_rec === 'Izin'): ?>
                                    <span style="color:#b45309; font-weight:bold;">Izin</span>
                                <?php else: ?>
                                    <span style="color:#1d4ed8; font-weight:bold;">Dispensasi</span>
                                <?php endif; ?>
                            <?php elseif ($rec && !empty($rec['jam_pulang'])): ?>
                                <span style="color:#15803d; font-weight:bold;">Hadir Lengkap</span>
                            <?php elseif ($rec): ?>
                                <span style="color:#b45309; font-weight:bold;">Belum Pulang</span>
                            <?php elseif ($is_minggu): ?>
                                <span>Libur / Minggu</span>
                            <?php elseif ($tgl_str > date('Y-m-d')): ?>
                                <span style="color:#94a3b8;">-</span>
                            <?php else: ?>
                                <span style="color:#dc2626;">Tanpa Keterangan</span>
                            <?php endif; ?>
                        </td>
                        <td style="font-size: 8pt;">
                            <?php if ($is_ket): ?>
                                <?= !empty($rec['keterangan']) ? e($rec['keterangan']) : 'Tidak hadir (' . e($st_rec) . ')' ?>
                                <span style="color:#64748b;">(<?= e($rec['admin_datang'] ?? '-') ?>)</span>
                            <?php elseif ($rec): ?>
                                <span style="color:#475569;">Petugas: <?= e($rec['admin_datang'] ?? '-') ?></span>
                            <?php else: ?>
                                <span class="text-muted">-</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endfor; ?>
                </tbody>
            </table>

            <!-- Area Tanda Tangan -->
            <div class="row ttd-area">
                <div class="col-6 text-center">
                    <div>Mengetahui,</div>
                    <div>Kepala Sekolah</div>
                    <div style="height: 55px;"></div>
                    <div>( ........................................ )</div>
                </div>
                <div class="col-6 text-center">
                    <div>Dicetak pada: <?= formatTanggalIndo(date('Y-m-d')) ?></div>
                    <div>Wali Kelas</div>
                    <div style="height: 55px;"></div>
                    <div class="fw-bold">( ........................................ )</div>
                </div>
            </div>
        </div>
    <?php else: ?>
        <div class="card border-0 shadow-sm text-center py-5">
            <div class="card-body">
                <i class="bi bi-person-lines-fill fs-1 text-primary d-block mb-2"></i>
                <h5 class="fw-bold">Pilih Nama dan Bulan Terlebih Dahulu</h5>
                <p class="text-muted mb-0">Ketik nama atau nomor identitas pada kolom pencarian di atas, pilih dari daftar, lalu klik <b>Tampilkan Laporan</b>.</p>
            </div>
        </div>
    <?php endif; ?>
</div>

<div class="no-print mt-auto">
    <?php if (file_exists(__DIR__ . '/footer.php')) include 'footer.php'; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Inisialisasi Searchable Combobox (Ketik Nama/ID atau Klik Dropdown)
function initSearchableCombobox(wrapperId, hiddenInputId, textInputId, clearBtnId, listId, formId) {
    const wrapper     = document.getElementById(wrapperId);
    const hiddenInput = document.getElementById(hiddenInputId);
    const textInput   = document.getElementById(textInputId);
    const clearBtn    = document.getElementById(clearBtnId);
    const listBox     = document.getElementById(listId);
    const form        = document.getElementById(formId);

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
        if (clearBtn) clearBtn.classList.remove('d-none');
        closeList();
    }

    textInput.addEventListener('focus', () => openList(hiddenInput.value !== ''));
    textInput.addEventListener('click', () => openList(hiddenInput.value !== ''));

    textInput.addEventListener('input', () => {
        hiddenInput.value = '';
        if (clearBtn) {
            clearBtn.classList.toggle('d-none', textInput.value.trim() === '');
        }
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

    if (clearBtn) {
        clearBtn.addEventListener('click', () => {
            hiddenInput.value = '';
            textInput.value   = '';
            clearBtn.classList.add('d-none');
            textInput.focus();
            openList(true);
        });
    }

    document.addEventListener('click', (e) => {
        if (!wrapper.contains(e.target)) {
            closeList();
        }
    });

    if (form) {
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
    }
}

initSearchableCombobox('comboboxFilterAnggota', 'filterAnggotaId', 'filterAnggotaInput', 'filterAnggotaClear', 'filterAnggotaList', 'formFilterLaporan');
initSearchableCombobox('comboboxModalAnggota', 'modalAnggotaId', 'modalAnggotaInput', 'modalAnggotaClear', 'modalAnggotaList', 'formModalKeterangan');
</script>
</body>
</html>
