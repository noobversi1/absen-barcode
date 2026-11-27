<?php
require_once 'auth_check.php';
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Metode tidak diizinkan.']);
    exit;
}

$barcode = trim($_POST['barcode'] ?? '');
$mode = $_POST['mode'] ?? 'otomatis'; // 'otomatis', 'datang', 'pulang'

if ($barcode === '') {
    echo json_encode(['status' => 'error', 'message' => 'Barcode kosong atau tidak terbaca.']);
    exit;
}

// Cari data anggota berdasarkan nomor_identitas (isi barcode)
$stmt = $conn->prepare("SELECT id, nomor_identitas, nama, jabatan, kelas, foto FROM anggota WHERE nomor_identitas = ? LIMIT 1");
$stmt->bind_param("s", $barcode);
$stmt->execute();
$res = $stmt->get_result();
$anggota = $res->fetch_assoc();
$stmt->close();

if (!$anggota) {
    echo json_encode([
        'status' => 'error',
        'message' => 'Barcode "' . htmlspecialchars($barcode) . '" tidak terdaftar di database sekolah!'
    ]);
    exit;
}

$tanggal_sekarang = date('Y-m-d');
$jam_sekarang = date('H:i:s');
$admin_nama = $_SESSION['admin_nama'] ?? 'Admin';

// Cek apakah sudah ada record absensi hari ini
$cek = $conn->prepare("SELECT id, tanggal, jam_datang, jam_pulang, admin_datang, admin_pulang FROM absensi WHERE anggota_id = ? AND tanggal = ? LIMIT 1");
$cek->bind_param("is", $anggota['id'], $tanggal_sekarang);
$cek->execute();
$absen_hari_ini = $cek->get_result()->fetch_assoc();
// Jika sebelumnya tercatat Sakit/Izin tanpa jam datang, lalu siswa hadir scan barcode
if ($absen_hari_ini && empty($absen_hari_ini['jam_datang'])) {
    $del_ket = $conn->prepare("DELETE FROM absensi WHERE id = ?");
    $del_ket->bind_param("i", $absen_hari_ini['id']);
    $del_ket->execute();
    $del_ket->close();
    $absen_hari_ini = null;
}
$cek->close();

$foto_file = !empty($anggota['foto']) && file_exists(__DIR__ . '/uploads/' . $anggota['foto'])
    ? 'uploads/' . $anggota['foto']
    : 'uploads/default.svg';

$base_payload = [
    'foto' => $foto_file,
    'nama' => $anggota['nama'],
    'nomor_identitas' => $anggota['nomor_identitas'],
    'jabatan' => $anggota['jabatan'],
    'kelas' => $anggota['kelas'],
    'tanggal' => formatTanggalIndo($tanggal_sekarang),
];

// LOGIKA MODE DATANG
if ($mode === 'datang') {
    if ($absen_hari_ini && !empty($absen_hari_ini['jam_datang'])) {
        echo json_encode([
            'status' => 'warning',
            'tipe' => 'SUDAH DATANG',
            'message' => 'Sudah melakukan absen DATANG hari ini pada pukul ' . $absen_hari_ini['jam_datang'],
            'data' => array_merge($base_payload, [
                'jam_datang' => $absen_hari_ini['jam_datang'],
                'jam_pulang' => $absen_hari_ini['jam_pulang'] ?? 'Belum Pulang'
            ])
        ]);
        exit;
    }

    $ins = $conn->prepare("INSERT INTO absensi (anggota_id, tanggal, jam_datang, admin_datang, status) VALUES (?, ?, ?, ?, 'Hadir')");
    $ins->bind_param("isss", $anggota['id'], $tanggal_sekarang, $jam_sekarang, $admin_nama);
    $ins->execute();
    $ins->close();

    echo json_encode([
        'status' => 'success',
        'tipe' => 'ABSEN DATANG',
        'message' => 'Absen DATANG berhasil dicatat!',
        'data' => array_merge($base_payload, [
            'jam_datang' => $jam_sekarang,
            'jam_pulang' => 'Belum Pulang'
        ])
    ]);
    exit;
}

// LOGIKA MODE PULANG
if ($mode === 'pulang') {
    if (!$absen_hari_ini || empty($absen_hari_ini['jam_datang'])) {
        echo json_encode([
            'status' => 'error',
            'tipe' => 'BELUM ABSEN DATANG',
            'message' => 'Tidak bisa absen pulang! ' . $anggota['nama'] . ' belum tercatat absen DATANG hari ini.',
            'data' => array_merge($base_payload, [
                'jam_datang' => 'Belum Absen Datang',
                'jam_pulang' => '-'
            ])
        ]);
        exit;
    }

    if (!empty($absen_hari_ini['jam_pulang'])) {
        echo json_encode([
            'status' => 'warning',
            'tipe' => 'SUDAH PULANG',
            'message' => 'Sudah melakukan absen PULANG hari ini pada pukul ' . $absen_hari_ini['jam_pulang'],
            'data' => array_merge($base_payload, [
                'jam_datang' => $absen_hari_ini['jam_datang'],
                'jam_pulang' => $absen_hari_ini['jam_pulang']
            ])
        ]);
        exit;
    }

    $upd = $conn->prepare("UPDATE absensi SET jam_pulang = ?, admin_pulang = ? WHERE id = ?");
    $upd->bind_param("ssi", $jam_sekarang, $admin_nama, $absen_hari_ini['id']);
    $upd->execute();
    $upd->close();

    echo json_encode([
        'status' => 'success',
        'tipe' => 'ABSEN PULANG',
        'message' => 'Absen PULANG berhasil dicatat! Hati-hati di jalan.',
        'data' => array_merge($base_payload, [
            'jam_datang' => $absen_hari_ini['jam_datang'],
            'jam_pulang' => $jam_sekarang
        ])
    ]);
    exit;
}

// LOGIKA MODE OTOMATIS (Scan ke-1 = Datang, Scan ke-2 = Pulang)
if (!$absen_hari_ini) {
    $ins = $conn->prepare("INSERT INTO absensi (anggota_id, tanggal, jam_datang, admin_datang, status) VALUES (?, ?, ?, ?, 'Hadir')");
    $ins->bind_param("isss", $anggota['id'], $tanggal_sekarang, $jam_sekarang, $admin_nama);
    $ins->execute();
    $ins->close();

    echo json_encode([
        'status' => 'success',
        'tipe' => 'ABSEN DATANG',
        'message' => 'Absen DATANG berhasil dicatat!',
        'data' => array_merge($base_payload, [
            'jam_datang' => $jam_sekarang,
            'jam_pulang' => 'Belum Pulang'
        ])
    ]);
    exit;
} elseif (empty($absen_hari_ini['jam_pulang'])) {
    // Jeda minimal 1 jam agar tidak sengaja double-scan dalam 1 detik yang sama
    $selisih_detik = strtotime($jam_sekarang) - strtotime($absen_hari_ini['jam_datang']);
    if ($selisih_detik < 3600 && $selisih_detik >= 0) {
        echo json_encode([
            'status' => 'warning',
            'tipe' => 'BARU SAJA ABSEN DATANG',
            'message' => 'Absen datang baru saja dicatat (' . $absen_hari_ini['jam_datang'] . '). Tunggu minimal 1 jam untuk absen pulang.',
            'data' => array_merge($base_payload, [
                'jam_datang' => $absen_hari_ini['jam_datang'],
                'jam_pulang' => 'Belum Pulang'
            ])
        ]);
        exit;
    }

    $upd = $conn->prepare("UPDATE absensi SET jam_pulang = ?, admin_pulang = ? WHERE id = ?");
    $upd->bind_param("ssi", $jam_sekarang, $admin_nama, $absen_hari_ini['id']);
    $upd->execute();
    $upd->close();

    echo json_encode([
        'status' => 'success',
        'tipe' => 'ABSEN PULANG',
        'message' => 'Absen PULANG berhasil dicatat! Hati-hati di jalan.',
        'data' => array_merge($base_payload, [
            'jam_datang' => $absen_hari_ini['jam_datang'],
            'jam_pulang' => $jam_sekarang
        ])
    ]);
    exit;
} else {
    echo json_encode([
        'status' => 'warning',
        'tipe' => 'ABSENSI LENGKAP',
        'message' => 'Absen Datang & Pulang hari ini sudah lengkap tercatat.',
        'data' => array_merge($base_payload, [
            'jam_datang' => $absen_hari_ini['jam_datang'],
            'jam_pulang' => $absen_hari_ini['jam_pulang']
        ])
    ]);
    exit;
}
?>
