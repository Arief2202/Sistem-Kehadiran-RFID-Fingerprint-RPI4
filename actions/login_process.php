<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../login.php');
    exit;
}

$identity = trim($_POST['identity'] ?? '');
$password = $_POST['password'] ?? '';

$stmt = $pdo->prepare("SELECT * FROM employees WHERE nip = :nip OR nik = :nik LIMIT 1");
$stmt->execute([':nip' => $identity, ':nik' => $identity]);
$user = $stmt->fetch();

if ($user && password_verify($password, $user['password'])) {
    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id_employee'     => $user['id_employee'],
        'nip'             => $user['nip'],
        'nik'             => $user['nik'],
        'nama_karyawan'   => $user['nama_karyawan'],
        'divisi_karyawan' => $user['divisi_karyawan'],
        'role'            => $user['role'],
    ];
    header('Location: ' . ($user['role'] === 'admin' ? '../karyawan.php' : '../profile.php'));
    exit;
}

$_SESSION['flash_error'] = 'NIP/NIK atau Password salah.';
header('Location: ../login.php');
exit;
