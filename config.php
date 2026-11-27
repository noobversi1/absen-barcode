<?php
// Set Zona Waktu Indonesia (WIB - ganti Asia/Makassar untuk WITA atau Asia/Jayapura untuk WIT)
date_default_timezone_set('Asia/Jakarta');

if (session_status() === PHP_SESSION_NONE) {
    $is_https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $is_https, // Cookie hanya dikirim lewat HTTPS jika SSL aktif
        'httponly' => true,      // Mencegah cookie dicuri lewat skrip JavaScript (anti-XSS)
        'samesite' => 'Strict'   // Mencegah serangan CSRF dari situs luar
    ]);
    session_start();
}

$db_host = 'localhost';
$db_user = '';
$db_pass = '';
$db_name = '';

$conn = new mysqli($db_host, $db_user, $db_pass, $db_name);

if ($conn->connect_error) {
    die("Koneksi database gagal: " . $conn->connect_error . "<br>Pastikan database <b>db_absensi_sekolah</b> sudah di-import dari file <code>database.sql</code>.");
}

$conn->set_charset("utf8mb4");

function e($str) {
    return htmlspecialchars((string)$str, ENT_QUOTES, 'UTF-8');
}

function formatTanggalIndo($tanggal) {
    if (empty($tanggal)) return '-';
    $bulan = [
        1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
    ];
    $pecah = explode('-', $tanggal);
    if (count($pecah) !== 3) return $tanggal;
    return $pecah[2] . ' ' . $bulan[(int)$pecah[1]] . ' ' . $pecah[0];
}

function formatTanggalAngka($tanggal) {
    if (empty($tanggal)) return '-';
    $bulan = [
        1 => '/01/', '/02/', '/03/', '/04/', '/05/', '/06/',
        '/07/', '/08/', '/09/', '/10/', '/11/', '/12/'
    ];
    $pecah = explode('-', $tanggal);
    if (count($pecah) !== 3) return $tanggal;
    return $pecah[2] . $bulan[(int)$pecah[1]] . $pecah[0];
}
?>
