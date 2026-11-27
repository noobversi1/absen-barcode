<?php
require_once 'auth_check.php';

// Pastikan kolom no_wa tersedia di tabel anggota
$cek_col = $conn->query("SHOW COLUMNS FROM `anggota` LIKE 'no_wa'");
if ($cek_col && $cek_col->num_rows === 0) {
    $conn->query("ALTER TABLE `anggota` ADD COLUMN `no_wa` VARCHAR(25) DEFAULT NULL AFTER `kelas`");
}

$upload_folder = 'uploads';
$upload_dir    = __DIR__ . '/' . $upload_folder;

if (!is_dir($upload_dir)) {
    @mkdir($upload_dir, 0755, true);
}

$pesan      = '';
$tipe_pesan = 'success';

$cari           = trim($_GET['cari'] ?? '');
$filter_jabatan = $_GET['jabatan'] ?? '';
$limit          = isset($_GET['limit']) && in_array((int)$_GET['limit'], [10, 20, 50, 100]) ? (int)$_GET['limit'] : 20;
$page           = isset($_GET['page']) && (int)$_GET['page'] > 0 ? (int)$_GET['page'] : 1;

$foto_bawaan = ['default.svg', 'siswa1.svg', 'siswa2.svg', 'guru1.svg'];

function validasiGambar($tmp_path, $original_name) {
    $ext     = strtolower(pathinfo($original_name, PATHINFO_EXTENSION));
    $allowed = ['jpg', 'jpeg', 'png', 'webp'];
    if (!in_array($ext, $allowed)) {
        return false;
    }
    if (@getimagesize($tmp_path) === false) {
        return false;
    }
    return $ext;
}

function hapusFotoLama($nama_file, $upload_dir, $foto_bawaan) {
    if (!empty($nama_file) && !in_array($nama_file, $foto_bawaan)) {
        $path = $upload_dir . '/' . basename($nama_file);
        if (file_exists($path)) {
            @unlink($path);
        }
    }
}

function bacaFileImport($filepath, $ext) {
    $rows = [];

    if ($ext === 'csv') {
        $raw = file_get_contents($filepath);
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw);

        $first_line = strtok($raw, "\r\n");
        $delimiter  = (substr_count((string)$first_line, ';') > substr_count((string)$first_line, ',')) ? ';' : ',';

        $stream = fopen('php://memory', 'r+');
        fwrite($stream, $raw);
        rewind($stream);

        while (($data = fgetcsv($stream, 0, $delimiter)) !== false) {
            $rows[] = $data;
        }
        fclose($stream);
        return $rows;
    }

    if ($ext === 'xlsx') {
        if (!class_exists('ZipArchive')) {
            throw new Exception("Ekstensi PHP ZipArchive tidak aktif di server. Simpan file sebagai .CSV lalu unggah kembali.");
        }

        $zip = new ZipArchive();
        if ($zip->open($filepath) !== true) {
            throw new Exception("File .xlsx tidak dapat dibuka atau rusak.");
        }

        $shared_strings = [];
        $ss_xml = $zip->getFromName('xl/sharedStrings.xml');
        if ($ss_xml !== false) {
            $xml_ss = @simplexml_load_string($ss_xml);
            if ($xml_ss && isset($xml_ss->si)) {
                foreach ($xml_ss->si as $si) {
                    if (isset($si->t)) {
                        $shared_strings[] = (string)$si->t;
                    } elseif (isset($si->r)) {
                        $text = '';
                        foreach ($si->r as $run) {
                            $text .= (string)$run->t;
                        }
                        $shared_strings[] = $text;
                    } else {
                        $shared_strings[] = '';
                    }
                }
            }
        }

        $sheet_xml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        if ($sheet_xml === false) {
            throw new Exception("Sheet pertama tidak ditemukan di dalam file Excel.");
        }

        $xml_sheet = @simplexml_load_string($sheet_xml);
        if (!$xml_sheet || !isset($xml_sheet->sheetData->row)) {
            return [];
        }

        foreach ($xml_sheet->sheetData->row as $row) {
            $row_cells = [];
            $max_col   = 0;

            foreach ($row->c as $c) {
                $ref         = (string)$c['r'];
                $col_letters = preg_replace('/[0-9]+/', '', $ref);
                $col_idx     = 0;
                $len         = strlen($col_letters);
                for ($i = 0; $i < $len; $i++) {
                    $col_idx = $col_idx * 26 + (ord($col_letters[$i]) - 64);
                }
                $col_idx = max(0, $col_idx - 1);
                if ($col_idx > $max_col) {
                    $max_col = $col_idx;
                }

                $type = (string)$c['t'];
                $val  = '';
                if ($type === 's') {
                    $idx = (int)$c->v;
                    $val = $shared_strings[$idx] ?? '';
                } elseif ($type === 'inlineStr') {
                    if (isset($c->is->t)) {
                        $val = (string)$c->is->t;
                    } elseif (isset($c->is->r)) {
                        foreach ($c->is->r as $run) {
                            $val .= (string)$run->t;
                        }
                    }
                } else {
                    $val = (string)$c->v;
                }

                $row_cells[$col_idx] = trim($val);
            }

            $ordered_row = [];
            for ($k = 0; $k <= $max_col; $k++) {
                $ordered_row[] = $row_cells[$k] ?? '';
            }
            $rows[] = $ordered_row;
        }

        return $rows;
    }

    throw new Exception("Format file tidak didukung. Gunakan file .xlsx atau .csv.");
}

function cariFotoDefault($nomor_identitas, $upload_dir) {
    $safe_id = preg_replace('/[^a-zA-Z0-9_-]/', '', $nomor_identitas);
    if ($safe_id !== '') {
        foreach (['jpg', 'jpeg', 'png', 'webp'] as $ext) {
            if (file_exists($upload_dir . '/' . $safe_id . '.' . $ext)) {
                return $safe_id . '.' . $ext;
            }
        }
    }
    return 'default.svg';
}

// 1. EDIT DATA & NOMOR WHATSAPP ANGGOTA
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_anggota'])) {
    $edit_id         = (int)($_POST['edit_id'] ?? 0);
    $nomor_identitas = trim($_POST['nomor_identitas'] ?? '');
    $nama            = trim($_POST['nama'] ?? '');
    $jabatan         = trim($_POST['jabatan'] ?? 'Siswa');
    $kelas           = trim($_POST['kelas'] ?? '-');
    $no_wa           = trim($_POST['no_wa'] ?? '');
    if ($kelas === '') $kelas = '-';

    if ($edit_id > 0 && $nomor_identitas !== '' && $nama !== '') {
        $upd = $conn->prepare("UPDATE anggota SET nomor_identitas = ?, nama = ?, jabatan = ?, kelas = ?, no_wa = ? WHERE id = ?");
        $upd->bind_param("sssssi", $nomor_identitas, $nama, $jabatan, $kelas, $no_wa, $edit_id);
        if ($upd->execute()) {
            $pesan = "Data <b>" . e($nama) . "</b> berhasil diperbarui!";
        } else {
            $tipe_pesan = 'danger';
            $pesan = "Gagal memperbarui data: Nomor Identitas sudah digunakan oleh anggota lain.";
        }
        $upd->close();
    }
}

// 2. UPLOAD / GANTI FOTO PER ANGGOTA
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_foto_satuan'])) {
    $anggota_id = (int)($_POST['anggota_id'] ?? 0);

    $stmt_get = $conn->prepare("SELECT id, nomor_identitas, nama, foto FROM anggota WHERE id = ? LIMIT 1");
    $stmt_get->bind_param("i", $anggota_id);
    $stmt_get->execute();
    $target_anggota = $stmt_get->get_result()->fetch_assoc();
    $stmt_get->close();

    if (!$target_anggota) {
        $tipe_pesan = 'danger';
        $pesan = 'Data siswa/guru tidak ditemukan.';
    } elseif (!isset($_FILES['foto_baru']) || $_FILES['foto_baru']['error'] !== UPLOAD_ERR_OK) {
        $tipe_pesan = 'danger';
        $pesan = 'Silakan pilih file foto terlebih dahulu.';
    } else {
        $ext = validasiGambar($_FILES['foto_baru']['tmp_name'], $_FILES['foto_baru']['name']);
        if ($ext === false) {
            $tipe_pesan = 'danger';
            $pesan = 'Format file tidak valid! Hanya diperbolehkan gambar JPG, JPEG, PNG, atau WEBP.';
        } else {
            $safe_id   = preg_replace('/[^a-zA-Z0-9_-]/', '', $target_anggota['nomor_identitas']);
            $foto_baru = ($safe_id !== '' ? $safe_id : 'foto_' . $anggota_id) . '_' . time() . '.' . $ext;

            if (move_uploaded_file($_FILES['foto_baru']['tmp_name'], $upload_dir . '/' . $foto_baru)) {
                hapusFotoLama($target_anggota['foto'], $upload_dir, $foto_bawaan);

                $upd = $conn->prepare("UPDATE anggota SET foto = ? WHERE id = ?");
                $upd->bind_param("si", $foto_baru, $anggota_id);
                $upd->execute();
                $upd->close();

                $tipe_pesan = 'success';
                $pesan = 'Foto untuk <b>' . e($target_anggota['nama']) . '</b> berhasil diunggah ke folder <code>' . e($upload_folder) . '/</code>!';
            } else {
                $tipe_pesan = 'danger';
                $pesan = 'Gagal menyimpan file ke folder <code>' . e($upload_folder) . '/</code>.';
            }
        }
    }
}

// 3. UPLOAD FOTO MASSAL
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_foto_massal'])) {
    if (!isset($_FILES['foto_massal']) || empty($_FILES['foto_massal']['name'][0])) {
        $tipe_pesan = 'danger';
        $pesan = 'Pilih minimal satu file foto untuk diunggah.';
    } else {
        $total_files     = count($_FILES['foto_massal']['name']);
        $berhasil_link   = 0;
        $berhasil_simpan = 0;
        $gagal_upload    = 0;

        $stmt_cek_id = $conn->prepare("SELECT id, foto FROM anggota WHERE nomor_identitas = ? LIMIT 1");
        $stmt_upd_id = $conn->prepare("UPDATE anggota SET foto = ? WHERE id = ?");

        for ($i = 0; $i < $total_files; $i++) {
            if ($_FILES['foto_massal']['error'][$i] !== UPLOAD_ERR_OK) {
                $gagal_upload++;
                continue;
            }

            $orig_name = $_FILES['foto_massal']['name'][$i];
            $tmp_name  = $_FILES['foto_massal']['tmp_name'][$i];
            $ext       = validasiGambar($tmp_name, $orig_name);

            if ($ext === false) {
                $gagal_upload++;
                continue;
            }

            $base_name = pathinfo($orig_name, PATHINFO_FILENAME);
            $safe_base = preg_replace('/[^a-zA-Z0-9_-]/', '', $base_name);
            if ($safe_base === '') {
                $safe_base = 'foto_' . time() . '_' . $i;
            }

            $final_filename = $safe_base . '.' . $ext;
            $dest_path      = $upload_dir . '/' . $final_filename;

            foreach (['jpg', 'jpeg', 'png', 'webp'] as $old_ext) {
                if ($old_ext !== $ext && file_exists($upload_dir . '/' . $safe_base . '.' . $old_ext)) {
                    @unlink($upload_dir . '/' . $safe_base . '.' . $old_ext);
                }
            }

            if (move_uploaded_file($tmp_name, $dest_path)) {
                $stmt_cek_id->bind_param("s", $base_name);
                $stmt_cek_id->execute();
                $res_anggota = $stmt_cek_id->get_result()->fetch_assoc();

                if ($res_anggota) {
                    if ($res_anggota['foto'] !== $final_filename) {
                        hapusFotoLama($res_anggota['foto'], $upload_dir, $foto_bawaan);
                    }
                    $stmt_upd_id->bind_param("si", $final_filename, $res_anggota['id']);
                    $stmt_upd_id->execute();
                    $berhasil_link++;
                } else {
                    $berhasil_simpan++;
                }
            } else {
                $gagal_upload++;
            }
        }

        $stmt_cek_id->close();
        $stmt_upd_id->close();

        $tipe_pesan = ($berhasil_link > 0 || $berhasil_simpan > 0) ? 'success' : 'danger';
        $pesan = "<strong>Hasil Upload Foto:</strong> "
               . "<span class='badge bg-success'>{$berhasil_link} Terpasang ke Siswa/Guru</span> "
               . "<span class='badge bg-info text-dark'>{$berhasil_simpan} Tersimpan di Folder</span> "
               . "<span class='badge bg-danger'>{$gagal_upload} Gagal</span>";
    }
}

// 4. HAPUS ANGGOTA
if (isset($_GET['hapus'])) {
    $id_hapus = (int)$_GET['hapus'];

    $stmt_f = $conn->prepare("SELECT foto FROM anggota WHERE id = ? LIMIT 1");
    $stmt_f->bind_param("i", $id_hapus);
    $stmt_f->execute();
    $row_f = $stmt_f->get_result()->fetch_assoc();
    $stmt_f->close();

    $del = $conn->prepare("DELETE FROM anggota WHERE id = ?");
    $del->bind_param("i", $id_hapus);
    if ($del->execute()) {
        if ($row_f) {
            hapusFotoLama($row_f['foto'], $upload_dir, $foto_bawaan);
        }
        $pesan = "Data anggota berhasil dihapus.";
    }
    $del->close();
}

// 5. IMPORT MASSAL EXCEL / CSV (MENDUKUNG KOLOM KE-5: no_wa)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['import_massal'])) {
    $mode_duplikat = $_POST['mode_duplikat'] ?? 'skip';

    if (!isset($_FILES['file_import']) || $_FILES['file_import']['error'] !== UPLOAD_ERR_OK) {
        $tipe_pesan = 'danger';
        $pesan = 'Silakan pilih file Excel (.xlsx) atau CSV (.csv) terlebih dahulu.';
    } else {
        $ext = strtolower(pathinfo($_FILES['file_import']['name'], PATHINFO_EXTENSION));
        if ($ext === 'xls') {
            $tipe_pesan = 'danger';
            $pesan = 'Format <b>.xls</b> tidak didukung langsung. Simpan file sebagai <b>.xlsx</b> atau <b>.csv</b>.';
        } elseif (!in_array($ext, ['xlsx', 'csv'])) {
            $tipe_pesan = 'danger';
            $pesan = 'Format file harus <b>.xlsx</b> atau <b>.csv</b>.';
        } else {
            try {
                $rows = bacaFileImport($_FILES['file_import']['tmp_name'], $ext);

                $jml_baru     = 0;
                $jml_update   = 0;
                $jml_dilewati = 0;
                $jml_gagal    = 0;

                $stmt_cek    = $conn->prepare("SELECT id FROM anggota WHERE nomor_identitas = ? LIMIT 1");
                $stmt_insert = $conn->prepare("INSERT INTO anggota (nomor_identitas, nama, jabatan, kelas, no_wa, foto) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt_update = $conn->prepare("UPDATE anggota SET nama = ?, jabatan = ?, kelas = ?, no_wa = COALESCE(NULLIF(?, ''), no_wa) WHERE nomor_identitas = ?");

                foreach ($rows as $idx => $row) {
                    $nomor_identitas = trim((string)($row[0] ?? ''));
                    $nama            = trim((string)($row[1] ?? ''));
                    $jabatan_raw     = trim((string)($row[2] ?? ''));
                    $kelas           = trim((string)($row[3] ?? ''));
                    $no_wa           = trim((string)($row[4] ?? ''));

                    if ($idx === 0 && in_array(strtolower($nomor_identitas), ['nomor_identitas', 'no_identitas', 'nis', 'nisn', 'nip', 'id'])) {
                        continue;
                    }
                    if ($nomor_identitas === '' && $nama === '') {
                        continue;
                    }
                    if ($nomor_identitas === '' || $nama === '') {
                        $jml_gagal++;
                        continue;
                    }

                    $jabatan = ($jabatan_raw !== '') ? ucwords(strtolower($jabatan_raw)) : 'Siswa';
                    if (strtolower($jabatan) === 'staff') $jabatan = 'Staf';
                    if ($kelas === '') $kelas = '-';

                    $stmt_cek->bind_param("s", $nomor_identitas);
                    $stmt_cek->execute();
                    $sudah_ada = $stmt_cek->get_result()->num_rows > 0;

                    if ($sudah_ada) {
                        if ($mode_duplikat === 'update') {
                            $stmt_update->bind_param("sssss", $nama, $jabatan, $kelas, $no_wa, $nomor_identitas);
                            if ($stmt_update->execute()) $jml_update++;
                            else $jml_gagal++;
                        } else {
                            $jml_dilewati++;
                        }
                    } else {
                        $foto_default = cariFotoDefault($nomor_identitas, $upload_dir);
                        $stmt_insert->bind_param("ssssss", $nomor_identitas, $nama, $jabatan, $kelas, $no_wa, $foto_default);
                        if ($stmt_insert->execute()) $jml_baru++;
                        else $jml_gagal++;
                    }
                }

                $stmt_cek->close();
                $stmt_insert->close();
                $stmt_update->close();

                $tipe_pesan = ($jml_baru > 0 || $jml_update > 0) ? 'success' : 'warning';
                $pesan = "<strong>Proses Import Selesai:</strong> "
                       . "<span class='badge bg-success'>{$jml_baru} Ditambahkan</span> "
                       . "<span class='badge bg-info text-dark'>{$jml_update} Diperbarui</span> "
                       . "<span class='badge bg-secondary'>{$jml_dilewati} Dilewati</span> "
                       . "<span class='badge bg-danger'>{$jml_gagal} Gagal</span>";
            } catch (Throwable $e) {
                $tipe_pesan = 'danger';
                $pesan = "Gagal membaca file import: " . e($e->getMessage());
            }
        }
    }
}

// 6. TAMBAH ANGGOTA MANUAL (SATUAN)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah_anggota'])) {
    $nomor_identitas = trim($_POST['nomor_identitas'] ?? '');
    $nama            = trim($_POST['nama'] ?? '');
    $jabatan         = trim($_POST['jabatan'] ?? 'Siswa');
    $kelas           = trim($_POST['kelas'] ?? '-');
    $no_wa           = trim($_POST['no_wa'] ?? '');
    if ($kelas === '') $kelas = '-';

    $foto_nama = cariFotoDefault($nomor_identitas, $upload_dir);
    if (isset($_FILES['foto']) && $_FILES['foto']['error'] === UPLOAD_ERR_OK) {
        $ext = validasiGambar($_FILES['foto']['tmp_name'], $_FILES['foto']['name']);
        if ($ext !== false) {
            $foto_nama = 'foto_' . time() . '_' . rand(100, 999) . '.' . $ext;
            move_uploaded_file($_FILES['foto']['tmp_name'], $upload_dir . '/' . $foto_nama);
        }
    }

    if ($nomor_identitas !== '' && $nama !== '') {
        $stmt = $conn->prepare("INSERT INTO anggota (nomor_identitas, nama, jabatan, kelas, no_wa, foto) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("ssssss", $nomor_identitas, $nama, $jabatan, $kelas, $no_wa, $foto_nama);
        if ($stmt->execute()) {
            $pesan = "Data berhasil ditambahkan! Kartu barcode & WhatsApp siap digunakan.";
        } else {
            $tipe_pesan = "danger";
            $pesan = "Gagal menyimpan: Nomor Identitas sudah terdaftar.";
        }
        $stmt->close();
    }
}

// Query Daftar Anggota
$where_sql = " WHERE 1=1";
$params    = [];
$types     = "";

if ($cari !== '') {
    $where_sql .= " AND (nama LIKE ? OR nomor_identitas LIKE ? OR kelas LIKE ? OR no_wa LIKE ?)";
    $like       = "%$cari%";
    $params[]   = $like;
    $params[]   = $like;
    $params[]   = $like;
    $params[]   = $like;
    $types     .= "ssss";
}
if ($filter_jabatan !== '') {
    $where_sql .= " AND jabatan = ?";
    $params[]   = $filter_jabatan;
    $types     .= "s";
}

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

$data_sql    = "SELECT * FROM anggota" . $where_sql . " ORDER BY id DESC LIMIT ? OFFSET ?";
$data_params = array_merge($params, [$limit, $offset]);
$data_types  = $types . "ii";

$stmt_data = $conn->prepare($data_sql);
$stmt_data->bind_param($data_types, ...$data_params);
$stmt_data->execute();
$daftar = $stmt_data->get_result();

function urlHalamanAnggota($target_page, $cari, $filter_jabatan, $limit) {
    return '?' . http_build_query([
        'cari'    => $cari,
        'jabatan' => $filter_jabatan,
        'limit'   => $limit,
        'page'    => $target_page
    ]);
}

$current_query_str = http_build_query([
    'cari'    => $cari,
    'jabatan' => $filter_jabatan,
    'limit'   => $limit,
    'page'    => $page
]);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Siswa / Guru / Staf</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
</head>
<body class="bg-light d-flex flex-column min-vh-100">
<?php include 'navbar.php'; ?>

<div class="container py-4">
    <?php if ($pesan): ?>
        <div class="alert alert-<?= $tipe_pesan ?> alert-dismissible fade show">
            <?= $pesan ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="row g-4">
        <!-- Kolom Kiri -->
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white pt-3 pb-0 border-bottom-0">
                    <ul class="nav nav-tabs card-header-tabs" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active fw-semibold small px-2" id="tab-manual" data-bs-toggle="tab" data-bs-target="#pane-manual" type="button" role="tab">
                                <i class="bi bi-person-plus-fill text-primary me-1"></i> Tambah
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link fw-semibold small px-2" id="tab-import" data-bs-toggle="tab" data-bs-target="#pane-import" type="button" role="tab">
                                <i class="bi bi-file-earmark-spreadsheet-fill text-success me-1"></i> Import
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link fw-semibold small px-2" id="tab-foto" data-bs-toggle="tab" data-bs-target="#pane-foto" type="button" role="tab">
                                <i class="bi bi-images text-info me-1"></i> Foto
                            </button>
                        </li>
                    </ul>
                </div>

                <div class="card-body tab-content">
                    <!-- TAB 1: INPUT SATUAN -->
                    <div class="tab-pane fade show active" id="pane-manual" role="tabpanel">
                        <form method="POST" enctype="multipart/form-data">
                            <input type="hidden" name="tambah_anggota" value="1">
                            <div class="mb-2">
                                <label class="form-label small fw-semibold">Nomor Identitas (Kode Barcode)</label>
                                <input type="text" name="nomor_identitas" class="form-control form-control-sm" placeholder="Contoh: 2026005" required>
                            </div>
                            <div class="mb-2">
                                <label class="form-label small fw-semibold">Nama Lengkap</label>
                                <input type="text" name="nama" class="form-control form-control-sm" placeholder="Nama lengkap" required>
                            </div>
                            <div class="mb-2">
                                <label class="form-label small fw-semibold">Jabatan</label>
                                <select name="jabatan" class="form-select form-select-sm">
                                    <option value="Siswa">Siswa</option>
                                    <option value="Guru">Guru</option>
                                    <option value="Staf">Staf</option>
                                </select>
                            </div>
                            <div class="mb-2">
                                <label class="form-label small fw-semibold">Kelas (Isi '-' jika Guru/Staf)</label>
                                <input type="text" name="kelas" class="form-control form-control-sm" placeholder="Contoh: X IPA 1">
                            </div>
                            <div class="mb-2">
                                <label class="form-label small fw-semibold">Nomor WhatsApp (Orang Tua / Anggota)</label>
                                <input type="text" name="no_wa" class="form-control form-control-sm" placeholder="Contoh: 081234567890">
                            </div>
                            <div class="mb-3">
                                <label class="form-label small fw-semibold">Foto Profil (JPG/PNG)</label>
                                <input type="file" name="foto" class="form-control form-control-sm" accept="image/jpeg,image/png,image/webp">
                            </div>
                            <button type="submit" class="btn btn-primary w-100 fw-semibold">
                                <i class="bi bi-save me-1"></i> Simpan Data
                            </button>
                        </form>
                    </div>

                    <!-- TAB 2: IMPORT EXCEL / CSV -->
                    <div class="tab-pane fade" id="pane-import" role="tabpanel">
                        <div class="p-2 bg-success bg-opacity-10 border border-success border-opacity-25 rounded mb-3">
                            <div class="small fw-semibold text-success mb-1">1. Unduh Format Template:</div>
                            <div class="d-flex gap-2">
                                <a href="template_anggota.php?format=xlsx" class="btn btn-sm btn-success w-100">
                                    <i class="bi bi-download me-1"></i> Template .XLSX
                                </a>
                                <a href="template_anggota.php?format=csv" class="btn btn-sm btn-outline-success w-100">
                                    <i class="bi bi-filetype-csv me-1"></i> Template .CSV
                                </a>
                            </div>
                        </div>

                        <form method="POST" enctype="multipart/form-data">
                            <input type="hidden" name="import_massal" value="1">
                            <div class="mb-3">
                                <label class="form-label small fw-semibold">2. Pilih File Excel (.xlsx) / CSV (.csv)</label>
                                <input type="file" name="file_import" class="form-control form-control-sm" accept=".xlsx,.csv" required>
                                <div class="form-text" style="font-size: 0.75rem;">
                                    Kolom: <code>nomor_identitas</code>, <code>nama</code>, <code>jabatan</code>, <code>kelas</code>, <code>no_wa</code>.
                                </div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label small fw-semibold">3. Jika Nomor Identitas Sudah Ada:</label>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="mode_duplikat" id="dupSkip" value="skip" checked>
                                    <label class="form-check-label small" for="dupSkip">Lewati (pertahankan data lama)</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="mode_duplikat" id="dupUpdate" value="update">
                                    <label class="form-check-label small" for="dupUpdate">Perbarui Nama, Jabatan, Kelas &amp; No. WA</label>
                                </div>
                            </div>

                            <button type="submit" class="btn btn-success w-100 fw-semibold">
                                <i class="bi bi-upload me-1"></i> Mulai Import Data
                            </button>
                        </form>
                    </div>

                    <!-- TAB 3: UPLOAD FOTO MASSAL -->
                    <div class="tab-pane fade" id="pane-foto" role="tabpanel">
                        <form method="POST" enctype="multipart/form-data">
                            <input type="hidden" name="upload_foto_massal" value="1">
                            <div class="mb-3">
                                <label class="form-label small fw-semibold">Pilih Banyak Foto Sekaligus</label>
                                <input type="file" name="foto_massal[]" class="form-control form-control-sm" accept="image/jpeg,image/png,image/webp" multiple required>
                                <div class="form-text" style="font-size: 0.75rem;">
                                    Beri nama file sesuai <b>Nomor Identitas</b> (misal: <code>2026101.jpg</code>) agar otomatis tertaut.
                                </div>
                            </div>
                            <button type="submit" class="btn btn-info text-dark w-100 fw-semibold">
                                <i class="bi bi-cloud-arrow-up-fill me-1"></i> Upload Foto ke Folder
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- Kolom Kanan: Tabel Daftar -->
        <div class="col-lg-8">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <span class="fw-bold">
                        <i class="bi bi-people-fill text-primary me-1"></i> Daftar Siswa, Guru &amp; Staf
                        <span class="badge bg-primary-subtle text-primary ms-1"><?= $total_data ?></span>
                    </span>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-sm btn-info text-dark fw-semibold" onclick="bukaTabUploadFoto()">
                            <i class="bi bi-cloud-arrow-up-fill me-1"></i> Upload Foto
                        </button>
                        <a href="cetak_kartu.php" class="btn btn-sm btn-outline-primary">
                            <i class="bi bi-printer me-1"></i> Cetak Kartu
                        </a>
                    </div>
                </div>

                <!-- Bar Pencarian -->
                <div class="card-body border-bottom bg-light py-2">
                    <form method="GET" class="row g-2 align-items-center">
                        <div class="col-md-5">
                            <input type="text" name="cari" class="form-control form-control-sm" placeholder="Cari nama, no. identitas, kelas, atau no. WA..." value="<?= e($cari) ?>">
                        </div>
                        <div class="col-md-3 col-6">
                            <select name="jabatan" class="form-select form-select-sm">
                                <option value="">Semua Jabatan</option>
                                <option value="Siswa" <?= $filter_jabatan === 'Siswa' ? 'selected' : '' ?>>Siswa</option>
                                <option value="Guru" <?= $filter_jabatan === 'Guru' ? 'selected' : '' ?>>Guru</option>
                                <option value="Staf" <?= $filter_jabatan === 'Staf' ? 'selected' : '' ?>>Staf</option>
                            </select>
                        </div>
                        <div class="col-md-2 col-6">
                            <select name="limit" class="form-select form-select-sm">
                                <?php foreach ([10, 20, 50, 100] as $opt): ?>
                                    <option value="<?= $opt ?>" <?= $limit === $opt ? 'selected' : '' ?>><?= $opt ?> / hal</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-2 d-grid">
                            <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-search"></i> Cari</button>
                        </div>
                    </form>
                </div>

                <div class="card-body table-responsive p-0">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3">No</th>
                                <th>Foto</th>
                                <th>No. Identitas</th>
                                <th>Nama</th>
                                <th>Jabatan / Kelas</th>
                                <th>No. WhatsApp</th>
                                <th class="pe-3 text-nowrap">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if ($daftar->num_rows > 0): $no = $offset + 1; ?>
                            <?php while ($row = $daftar->fetch_assoc()): 
                                $foto = !empty($row['foto']) && file_exists($upload_dir . '/' . $row['foto'])
                                    ? $upload_folder . '/' . $row['foto']
                                    : $upload_folder . '/default.svg';
                                $hapus_url = '?' . http_build_query([
                                    'hapus'   => $row['id'],
                                    'cari'    => $cari,
                                    'jabatan' => $filter_jabatan,
                                    'limit'   => $limit,
                                    'page'    => $page
                                ]);
                            ?>
                                <tr>
                                    <td class="ps-3"><?= $no++ ?></td>
                                    <td>
                                        <img src="<?= e($foto) ?>?t=<?= time() ?>" width="42" height="48" class="rounded object-fit-cover border" alt="Foto">
                                    </td>
                                    <td class="fw-bold"><?= e($row['nomor_identitas']) ?></td>
                                    <td><?= e($row['nama']) ?></td>
                                    <td>
                                        <span class="badge bg-secondary"><?= e($row['jabatan']) ?></span>
                                        <span class="small text-muted d-block"><?= e($row['kelas']) ?></span>
                                    </td>
                                    <td>
                                        <?php if (!empty($row['no_wa'])): ?>
                                            <span class="badge bg-success-subtle text-success border border-success-subtle">
                                                <i class="bi bi-whatsapp me-1"></i><?= e($row['no_wa']) ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="text-muted small">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="pe-3 text-nowrap">
                                        <button type="button"
                                                class="btn btn-sm btn-outline-warning text-dark me-1"
                                                title="Edit Data & Nomor WA"
                                                data-bs-toggle="modal"
                                                data-bs-target="#modalEditAnggota"
                                                data-id="<?= (int)$row['id'] ?>"
                                                data-nomor="<?= e($row['nomor_identitas']) ?>"
                                                data-nama="<?= e($row['nama']) ?>"
                                                data-jabatan="<?= e($row['jabatan']) ?>"
                                                data-kelas="<?= e($row['kelas']) ?>"
                                                data-nowa="<?= e($row['no_wa'] ?? '') ?>">
                                            <i class="bi bi-pencil-square"></i>
                                        </button>
                                        <button type="button"
                                                class="btn btn-sm btn-outline-primary me-1"
                                                title="Upload / Ganti Foto"
                                                data-bs-toggle="modal"
                                                data-bs-target="#modalUploadFoto"
                                                data-id="<?= (int)$row['id'] ?>"
                                                data-nama="<?= e($row['nama']) ?>"
                                                data-nomor="<?= e($row['nomor_identitas']) ?>"
                                                data-foto="<?= e($foto) ?>">
                                            <i class="bi bi-camera-fill"></i>
                                        </button>
                                        <a href="<?= e($hapus_url) ?>" class="btn btn-sm btn-outline-danger" title="Hapus Data" onclick="return confirm('Hapus data ini beserta fotonya?')">
                                            <i class="bi bi-trash"></i>
                                        </a>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" class="text-center py-4 text-muted">Data siswa/guru tidak ditemukan.</td>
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
                    <nav aria-label="Navigasi halaman anggota">
                        <ul class="pagination pagination-sm mb-0">
                            <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                                <a class="page-link" href="<?= e(urlHalamanAnggota($page - 1, $cari, $filter_jabatan, $limit)) ?>">&laquo;</a>
                            </li>
                            <?php
                            $start_page = max(1, $page - 2);
                            $end_page   = min($total_pages, $page + 2);

                            if ($start_page > 1) {
                                echo '<li class="page-item"><a class="page-link" href="' . e(urlHalamanAnggota(1, $cari, $filter_jabatan, $limit)) . '">1</a></li>';
                                if ($start_page > 2) {
                                    echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                                }
                            }
                            for ($i = $start_page; $i <= $end_page; $i++):
                            ?>
                                <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                                    <a class="page-link" href="<?= e(urlHalamanAnggota($i, $cari, $filter_jabatan, $limit)) ?>"><?= $i ?></a>
                                </li>
                            <?php
                            endfor;
                            if ($end_page < $total_pages) {
                                if ($end_page < $total_pages - 1) {
                                    echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                                }
                                echo '<li class="page-item"><a class="page-link" href="' . e(urlHalamanAnggota($total_pages, $cari, $filter_jabatan, $limit)) . '">' . $total_pages . '</a></li>';
                            }
                            ?>
                            <li class="page-item <?= $page >= $total_pages ? 'disabled' : '' ?>">
                                <a class="page-link" href="<?= e(urlHalamanAnggota($page + 1, $cari, $filter_jabatan, $limit)) ?>">&raquo;</a>
                            </li>
                        </ul>
                    </nav>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Modal Edit Data & Nomor WhatsApp -->
<div class="modal fade" id="modalEditAnggota" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form method="POST" action="?<?= e($current_query_str) ?>">
                <input type="hidden" name="edit_anggota" value="1">
                <input type="hidden" name="edit_id" id="editId" value="">

                <div class="modal-header bg-warning text-dark">
                    <h6 class="modal-title fw-bold"><i class="bi bi-pencil-square me-1"></i> Edit Data &amp; Nomor WhatsApp</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>

                <div class="modal-body">
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Nomor Identitas (Kode Barcode)</label>
                        <input type="text" name="nomor_identitas" id="editNomor" class="form-control" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Nama Lengkap</label>
                        <input type="text" name="nama" id="editNama" class="form-control" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Jabatan</label>
                        <select name="jabatan" id="editJabatan" class="form-select">
                            <option value="Siswa">Siswa</option>
                            <option value="Guru">Guru</option>
                            <option value="Staf">Staf</option>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Kelas</label>
                        <input type="text" name="kelas" id="editKelas" class="form-control">
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Nomor WhatsApp (Contoh: 081234567890)</label>
                        <input type="text" name="no_wa" id="editNoWa" class="form-control" placeholder="08xxxxxxxxxx">
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-warning fw-semibold">
                        <i class="bi bi-save me-1"></i> Simpan Perubahan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Upload / Ganti Foto -->
<div class="modal fade" id="modalUploadFoto" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form method="POST" action="?<?= e($current_query_str) ?>" enctype="multipart/form-data">
                <input type="hidden" name="upload_foto_satuan" value="1">
                <input type="hidden" name="anggota_id" id="modalAnggotaId" value="">

                <div class="modal-header bg-primary text-white">
                    <h6 class="modal-title fw-bold"><i class="bi bi-camera-fill me-1"></i> Upload / Ganti Foto Profil</h6>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>

                <div class="modal-body text-center">
                    <img id="modalPreviewFoto" src="uploads/default.svg" width="110" height="130" class="rounded border object-fit-cover mb-2 shadow-sm" alt="Preview">
                    <h6 class="fw-bold mb-0" id="modalNamaAnggota">-</h6>
                    <div class="small text-muted mb-3">No. Identitas: <span id="modalNomorIdentitas">-</span></div>

                    <div class="text-start">
                        <label class="form-label small fw-semibold">Pilih File Foto Baru (JPG / PNG / WEBP)</label>
                        <input type="file" name="foto_baru" id="inputFotoBaru" class="form-control" accept="image/jpeg,image/png,image/webp" required>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary fw-semibold">
                        <i class="bi bi-upload me-1"></i> Upload &amp; Simpan Foto
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php include 'footer.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function bukaTabUploadFoto() {
    const tabEl = document.getElementById('tab-foto');
    const tab = new bootstrap.Tab(tabEl);
    tab.show();
    tabEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
}

const modalEditAnggota = document.getElementById('modalEditAnggota');
modalEditAnggota.addEventListener('show.bs.modal', function (event) {
    const btn = event.relatedTarget;
    document.getElementById('editId').value = btn.getAttribute('data-id');
    document.getElementById('editNomor').value = btn.getAttribute('data-nomor');
    document.getElementById('editNama').value = btn.getAttribute('data-nama');
    document.getElementById('editJabatan').value = btn.getAttribute('data-jabatan');
    document.getElementById('editKelas').value = btn.getAttribute('data-kelas');
    document.getElementById('editNoWa').value = btn.getAttribute('data-nowa');
});

const modalUploadFoto = document.getElementById('modalUploadFoto');
modalUploadFoto.addEventListener('show.bs.modal', function (event) {
    const btn = event.relatedTarget;
    document.getElementById('modalAnggotaId').value = btn.getAttribute('data-id');
    document.getElementById('modalNamaAnggota').textContent = btn.getAttribute('data-nama');
    document.getElementById('modalNomorIdentitas').textContent = btn.getAttribute('data-nomor');
    document.getElementById('modalPreviewFoto').src = btn.getAttribute('data-foto') + '?t=' + Date.now();
    document.getElementById('inputFotoBaru').value = '';
});

document.getElementById('inputFotoBaru').addEventListener('change', function (e) {
    if (e.target.files && e.target.files[0]) {
        const reader = new FileReader();
        reader.onload = function (ev) {
            document.getElementById('modalPreviewFoto').src = ev.target.result;
        };
        reader.readAsDataURL(e.target.files[0]);
    }
});
</script>
</body>
</html>
