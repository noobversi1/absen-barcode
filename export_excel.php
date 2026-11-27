<?php
ob_start();
require_once __DIR__ . '/auth_check.php';

try {
    $tgl_awal       = $_GET['tgl_awal'] ?? date('Y-m-d');
    $tgl_akhir      = $_GET['tgl_akhir'] ?? date('Y-m-d');
    $filter_jabatan = $_GET['jabatan'] ?? '';
    $filter_kelas   = trim($_GET['kelas'] ?? '');

    $sql = "SELECT a.*, g.nomor_identitas, g.nama, g.jabatan, g.kelas 
            FROM absensi a 
            JOIN anggota g ON a.anggota_id = g.id 
            WHERE a.tanggal BETWEEN ? AND ?";
    $params = [$tgl_awal, $tgl_akhir];
    $types  = "ss";

    if ($filter_jabatan !== '') {
        $sql .= " AND g.jabatan = ?";
        $params[] = $filter_jabatan;
        $types .= "s";
    }
    if ($filter_kelas !== '') {
        $sql .= " AND g.kelas LIKE ?";
        $params[] = "%$filter_kelas%";
        $types .= "s";
    }

    $sql .= " ORDER BY a.tanggal ASC, g.kelas ASC, g.nama ASC";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new Exception("Query SQL gagal disiapkan: " . $conn->error);
    }

    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();

    $filename = "Laporan_Absensi_Sekolah_" . $tgl_awal . "_sd_" . $tgl_akhir . ".xls";

    // Bersihkan output/spasi tak terlihat sebelum mengirim header Excel
    if (ob_get_length()) {
        ob_end_clean();
    }

    header("Content-Type: application/vnd.ms-excel; charset=utf-8");
    header("Content-Disposition: attachment; filename=\"$filename\"");
    header("Pragma: no-cache");
    header("Expires: 0");
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <style>
        table { border-collapse: collapse; width: 100%; font-family: Arial, sans-serif; font-size: 11pt; }
        th, td { border: 1px solid #000000; padding: 6px 8px; }
        th { background-color: #1e3a8a; color: #ffffff; font-weight: bold; text-align: center; }
        .text-mode { mso-number-format:"\@"; }
        .center { text-align: center; }
    </style>
</head>
<body>
    <h3>LAPORAN ABSENSI DATANG &amp; PULANG SEKOLAH</h3>
    <p>Periode: <?= formatTanggalIndo($tgl_awal) ?> s/d <?= formatTanggalIndo($tgl_akhir) ?> | Diekspor oleh: <?= e($_SESSION['admin_nama'] ?? 'Admin') ?></p>

    <table>
        <thead>
            <tr>
                <th>No</th>
                <th>Tanggal</th>
                <th>Nomor Identitas</th>
                <th>Nama Lengkap</th>
                <th>Jabatan</th>
                <th>Kelas</th>
                <th>Jam Datang</th>
                <th>Jam Pulang</th>
                <th>Keterangan</th>
                <th>Admin Datang</th>
                <th>Admin Pulang</th>
            </tr>
        </thead>
        <tbody>
         <?php $no = 1; while ($row = $result->fetch_assoc()): 
             $st = $row['status'] ?? 'Hadir';
             $is_ket = in_array($st, ['Sakit', 'Izin', 'Dispensasi']);
             $ket_teks = $is_ket
                 ? $st . (!empty($row['keterangan']) ? ' - ' . $row['keterangan'] : '')
                 : (!empty($row['jam_pulang']) ? 'Hadir Lengkap' : 'Belum Absen Pulang');
         ?>
         <tr>
             <td class="center"><?= $no++ ?></td>
             <td class="center"><?= e($row['tanggal']) ?></td>
             <td class="text-mode"><?= e($row['nomor_identitas']) ?></td>
             <td><?= e($row['nama']) ?></td>
             <td class="center"><?= e($row['jabatan']) ?></td>
             <td class="center"><?= e($row['kelas']) ?></td>
             <td class="center"><?= $is_ket ? '-' : e($row['jam_datang'] ?? '-') ?></td>
             <td class="center"><?= $is_ket ? '-' : e($row['jam_pulang'] ?? 'Belum Pulang') ?></td>
             <td class="center"><?= e($ket_teks) ?></td>
             <td><?= e($row['admin_datang'] ?? '-') ?></td>
             <td><?= $is_ket ? '-' : e($row['admin_pulang'] ?? '-') ?></td>
         </tr>
         <?php endwhile; ?>
     </tbody>

    </table>
</body>
</html>
<?php
} catch (Throwable $e) {
    if (ob_get_length()) {
        ob_end_clean();
    }
    http_response_code(200);
    echo "<h3>Gagal Melakukan Export Excel</h3>";
    echo "<p><b>Detail Error:</b> " . htmlspecialchars($e->getMessage()) . "</p>";
    echo "<p><b>Lokasi:</b> Baris " . $e->getLine() . "</p>";
}
?>
