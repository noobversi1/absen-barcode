<?php
require_once __DIR__ . '/config.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit;
}

// 1. Batas waktu tidak aktif (1 jam = 3600 detik)
$timeout_detik = 3600;
if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity']) > $timeout_detik) {
    session_unset();
    session_destroy();
    header("Location: login.php?pesan=timeout");
    exit;
}
$_SESSION['last_activity'] = time();

// 2. Pastikan sesi diakses dari jenis browser/perangkat yang sama saat login
$user_agent_sekarang = $_SERVER['HTTP_USER_AGENT'] ?? '';
if (!isset($_SESSION['user_agent'])) {
    $_SESSION['user_agent'] = $user_agent_sekarang;
} elseif ($_SESSION['user_agent'] !== $user_agent_sekarang) {
    session_unset();
    session_destroy();
    header("Location: login.php");
    exit;
}
?>
