<?php
require_once 'auth_check.php';

// Ambil ringkasan statistik hari ini
$hari_ini = date('Y-m-d');
$stat = $conn->query("SELECT 
    COUNT(*) as total_hadir,
    SUM(CASE WHEN jam_pulang IS NOT NULL THEN 1 ELSE 0 END) as total_pulang
    FROM absensi WHERE tanggal = '$hari_ini'")->fetch_assoc();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Scan Barcode Absensi - Sekolah</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
    <style>
        body { background-color: #f1f5f9; }
        #reader {
            width: 100%;
            border-radius: 0.75rem;
            overflow: hidden;
            background: #0f172a;
        }
        .profile-photo {
            width: 145px;
            height: 175px;
            object-fit: cover;
            border-radius: 0.75rem;
            border: 3px solid #cbd5e1;
            background: #fff;
        }
        .clock-badge {
            font-variant-numeric: tabular-nums;
            letter-spacing: 0.5px;
        }
    </style>
</head>
<body class="bg-light d-flex flex-column min-vh-100">
<?php include 'navbar.php'; ?>

<div class="container py-4">
    <!-- Info Bar Tanggal & Jam Real-time -->
    <div class="row g-3 mb-4 align-items-center">
        <div class="col-md-6">
            <div class="card border-0 shadow-sm">
                <div class="card-body d-flex justify-content-between align-items-center py-2 px-3">
                    <div>
                        <small class="text-muted d-block">Tanggal Hari Ini</small>
                        <span class="fw-bold"><?= formatTanggalIndo($hari_ini) ?></span>
                    </div>
                    <div class="text-end">
                        <small class="text-muted d-block">Jam Server</small>
                        <span id="liveClock" class="fw-bold fs-5 text-primary clock-badge"><?= date('H:i:s') ?></span>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="row g-2">
                <div class="col-6">
                    <div class="card border-0 shadow-sm bg-success text-white">
                        <div class="card-body py-2 px-3">
                            <small class="opacity-75 d-block">Sudah Datang</small>
                            <span class="fs-5 fw-bold" id="statDatang"><?= (int)($stat['total_hadir'] ?? 0) ?></span> Orang
                        </div>
                    </div>
                </div>
                <div class="col-6">
                    <div class="card border-0 shadow-sm bg-info text-dark">
                        <div class="card-body py-2 px-3">
                            <small class="opacity-75 d-block">Sudah Pulang</small>
                            <span class="fs-5 fw-bold" id="statPulang"><?= (int)($stat['total_pulang'] ?? 0) ?></span> Orang
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <!-- Kolom Kiri: Kamera Scanner HP -->
        <div class="col-lg-5">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white py-3">
                    <h6 class="mb-0 fw-bold"><i class="bi bi-camera-video-fill text-primary me-2"></i>Scanner Barcode Kartu</h6>
                </div>
                <div class="card-body">
                    <!-- Pilihan Mode Scan -->
                    <div class="mb-3">
                        <label class="form-label small fw-semibold text-muted">Mode Absensi:</label>
                        <div class="btn-group w-100" role="group">
                            <input type="radio" class="btn-check" name="scanMode" id="modeAuto" value="otomatis" checked>
                            <label class="btn btn-outline-primary btn-sm" for="modeAuto">Otomatis</label>

                            <input type="radio" class="btn-check" name="scanMode" id="modeDatang" value="datang">
                            <label class="btn btn-outline-success btn-sm" for="modeDatang">Absen Datang</label>

                            <input type="radio" class="btn-check" name="scanMode" id="modePulang" value="pulang">
                            <label class="btn btn-outline-info btn-sm" for="modePulang">Absen Pulang</label>
                        </div>
                    </div>

                    <!-- Area Kamera -->
                    <div id="reader" class="mb-3"></div>

                    <div class="d-flex gap-2 mb-3">
                        <button type="button" id="btnSwitchCam" class="btn btn-sm btn-outline-secondary w-100">
                            <i class="bi bi-arrow-repeat me-1"></i> Ganti Kamera (Depan/Belakang)
                        </button>
                    </div>

                    <!-- Input Manual / USB Scanner -->
                    <form id="manualForm" class="mt-2">
                        <label class="form-label small text-muted mb-1">Atau ketik / gunakan scanner USB:</label>
                        <div class="input-group input-group-sm">
                            <input type="text" id="manualBarcode" class="form-control" placeholder="Nomor identitas pada kartu...">
                            <button class="btn btn-primary" type="submit">Proses</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Kolom Kanan: Tampilan Data Hasil Scan -->
        <div class="col-lg-7">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                    <h6 class="mb-0 fw-bold"><i class="bi bi-person-vcard-fill text-primary me-2"></i>Identitas & Status Kehadiran</h6>
                    <span id="badgeTipe" class="badge bg-secondary">Menunggu Scan...</span>
                </div>
                <div class="card-body d-flex flex-column justify-content-center">
                    <div id="alertStatus" class="alert alert-light border text-center mb-4">
                        <i class="bi bi-upc-scan fs-3 d-block mb-1 text-primary"></i>
                        Arahkan barcode pada kartu siswa/guru ke kamera HP untuk mencatat absensi.
                    </div>

                    <div class="row g-3 align-items-center">
                        <div class="col-sm-4 text-center">
                            <img id="resFoto" src="uploads/default.svg" alt="Foto Profil" class="profile-photo shadow-sm">
                        </div>
                        <div class="col-sm-8">
                            <table class="table table-sm table-borderless mb-0">
                                <tr>
                                    <th class="text-muted" style="width: 38%;">Nama Lengkap</th>
                                    <td class="fw-bold fs-5" id="resNama">-</td>
                                </tr>
                                <tr>
                                    <th class="text-muted">Nomor Identitas</th>
                                    <td class="fw-semibold" id="resId">-</td>
                                </tr>
                                <tr>
                                    <th class="text-muted">Jabatan</th>
                                    <td id="resJabatan">-</td>
                                </tr>
                                <tr>
                                    <th class="text-muted">Kelas</th>
                                    <td id="resKelas">-</td>
                                </tr>
                                <tr>
                                    <th class="text-muted">Tanggal</th>
                                    <td id="resTanggal">-</td>
                                </tr>
                                <tr>
                                    <th class="text-muted">Jam Datang</th>
                                    <td><span id="resJamDatang" class="badge bg-success-subtle text-success fs-6">-</span></td>
                                </tr>
                                <tr>
                                    <th class="text-muted">Jam Pulang</th>
                                    <td><span id="resJamPulang" class="badge bg-info-subtle text-info-emphasis fs-6">-</span></td>
                                </tr>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include 'footer.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Jam Real-Time
setInterval(() => {
    const now = new Date();
    document.getElementById('liveClock').textContent = now.toTimeString().split(' ')[0];
}, 1000);

// Beep Sound Effect menggunakan Web Audio API
function playBeep(success = true) {
    try {
        const ctx = new (window.AudioContext || window.webkitAudioContext)();
        const osc = ctx.createOscillator();
        const gain = ctx.createGain();
        osc.type = success ? 'sine' : 'sawtooth';
        osc.frequency.value = success ? 880 : 240;
        gain.gain.value = 0.15;
        osc.connect(gain);
        gain.connect(ctx.destination);
        osc.start();
        setTimeout(() => { osc.stop(); ctx.close(); }, success ? 180 : 350);
    } catch (e) {}
}

let isProcessing = false;
let lastScannedCode = '';
let lastScannedTime = 0;

function kirimBarcode(barcodeText) {
    const now = Date.now();
    // Cegah spam scan kode yang sama berturut-turut dalam 3 detik
    if (isProcessing || (barcodeText === lastScannedCode && (now - lastScannedTime) < 3000)) {
        return;
    }

    isProcessing = true;
    lastScannedCode = barcodeText;
    lastScannedTime = now;

    const mode = document.querySelector('input[name="scanMode"]:checked').value;
    const formData = new FormData();
    formData.append('barcode', barcodeText);
    formData.append('mode', mode);

    fetch('proses_absen.php', {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(resp => {
        const alertBox = document.getElementById('alertStatus');
        const badgeTipe = document.getElementById('badgeTipe');

        if (resp.status === 'success') {
            playBeep(true);
            alertBox.className = 'alert alert-success fw-semibold text-center mb-4';
            alertBox.innerHTML = `<i class="bi bi-check-circle-fill me-1"></i> ${resp.message}`;
            badgeTipe.className = resp.tipe === 'ABSEN PULANG' ? 'badge bg-info text-dark fs-6' : 'badge bg-success fs-6';
            badgeTipe.textContent = resp.tipe;
        } else if (resp.status === 'warning') {
            playBeep(false);
            alertBox.className = 'alert alert-warning fw-semibold text-center mb-4';
            alertBox.innerHTML = `<i class="bi bi-exclamation-circle-fill me-1"></i> ${resp.message}`;
            badgeTipe.className = 'badge bg-warning text-dark fs-6';
            badgeTipe.textContent = resp.tipe || 'PERINGATAN';
        } else {
            playBeep(false);
            alertBox.className = 'alert alert-danger fw-semibold text-center mb-4';
            alertBox.innerHTML = `<i class="bi bi-x-circle-fill me-1"></i> ${resp.message}`;
            badgeTipe.className = 'badge bg-danger fs-6';
            badgeTipe.textContent = resp.tipe || 'GAGAL';
        }

        if (resp.data) {
            document.getElementById('resFoto').src = resp.data.foto + '?t=' + Date.now();
            document.getElementById('resNama').textContent = resp.data.nama;
            document.getElementById('resId').textContent = resp.data.nomor_identitas;
            document.getElementById('resJabatan').textContent = resp.data.jabatan;
            document.getElementById('resKelas').textContent = resp.data.kelas;
            document.getElementById('resTanggal').textContent = resp.data.tanggal;
            document.getElementById('resJamDatang').textContent = resp.data.jam_datang;
            document.getElementById('resJamPulang').textContent = resp.data.jam_pulang;
        }
    })
    .catch(err => {
        console.error(err);
    })
    .finally(() => {
        setTimeout(() => { isProcessing = false; }, 1000);
    });
}

// Inisialisasi Kamera HP dengan Html5Qrcode (Mendukung Barcode 1D & QR Code)
const html5QrCode = new Html5Qrcode("reader");
let currentFacingMode = "environment"; // Kamera belakang HP sebagai default

function startCamera(facingMode) {
    const config = {
        fps: 12,
        qrbox: { width: 260, height: 150 },
        aspectRatio: 1.333334
    };
    html5QrCode.start(
        { facingMode: facingMode },
        config,
        (decodedText) => {
            kirimBarcode(decodedText);
        },
        (errorMessage) => {
            // Abaikan error frame kosong saat mencari barcode
        }
    ).catch(err => {
        document.getElementById('reader').innerHTML = `
            <div class="p-4 text-center text-white small">
                <i class="bi bi-camera-video-off fs-2 d-block mb-2 text-warning"></i>
                Kamera tidak dapat diakses (${err}).<br>
                Pastikan izin kamera diizinkan dan dibuka melalui <b>HTTPS</b> atau <b>localhost</b>, atau gunakan input manual di bawah.
            </div>`;
    });
}

startCamera(currentFacingMode);

document.getElementById('btnSwitchCam').addEventListener('click', () => {
    html5QrCode.stop().then(() => {
        currentFacingMode = (currentFacingMode === "environment") ? "user" : "environment";
        startCamera(currentFacingMode);
    }).catch(() => {});
});

// Form Input Manual / USB Barcode Scanner
document.getElementById('manualForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const input = document.getElementById('manualBarcode');
    if (input.value.trim() !== '') {
        kirimBarcode(input.value.trim());
        input.value = '';
        input.focus();
    }
});
</script>
</body>
</html>
