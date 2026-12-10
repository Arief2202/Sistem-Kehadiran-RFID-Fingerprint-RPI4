<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
requireAdmin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../karyawan.php');
    exit;
}

$id = (int)($_POST['id_employee'] ?? 0);
if ($id === (int)$_SESSION['user']['id_employee']) {
    $_SESSION['flash_error'] = 'Tidak dapat menghapus akun yang sedang login.';
    header('Location: ../karyawan.php');
    exit;
}

$stmt = $pdo->prepare("SELECT foto_karyawan FROM employees WHERE id_employee = :id");
$stmt->execute([':id' => $id]);
$emp = $stmt->fetch();

if ($emp) {
    $del = $pdo->prepare("DELETE FROM employees WHERE id_employee = :id");
    $del->execute([':id' => $id]);

    if (!empty($emp['foto_karyawan']) && file_exists(__DIR__ . '/../' . $emp['foto_karyawan'])) {
        unlink(__DIR__ . '/../' . $emp['foto_karyawan']);
    }
    $_SESSION['flash_success'] = 'Karyawan beserta relasi Finger & RFID berhasil dihapus.';
}

header('Location: ../karyawan.php');
exit;
