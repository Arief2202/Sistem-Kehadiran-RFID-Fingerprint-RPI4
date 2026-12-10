<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
requireLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../profile.php');
    exit;
}

$id          = (int)$_SESSION['user']['id_employee'];
$nip         = trim($_POST['nip'] ?? '');
$nik         = trim($_POST['nik'] ?? '');
$nama        = trim($_POST['nama_karyawan'] ?? '');
$divisi      = trim($_POST['divisi_karyawan'] ?? '');
$newPassword = $_POST['new_password'] ?? '';
$confirmPass = $_POST['confirm_password'] ?? '';

if ($nip === '' || $nik === '' || $nama === '' || $divisi === '') {
    $_SESSION['flash_error'] = 'NIP, NIK, Nama, dan Divisi tidak boleh kosong.';
    header('Location: ../profile.php');
    exit;
}

if ($newPassword !== '') {
    if (strlen($newPassword) < 6) {
        $_SESSION['flash_error'] = 'Password baru minimal 6 karakter.';
        header('Location: ../profile.php');
        exit;
    }
    if ($newPassword !== $confirmPass) {
        $_SESSION['flash_error'] = 'Konfirmasi password baru tidak cocok.';
        header('Location: ../profile.php');
        exit;
    }
}

$stmtOld = $pdo->prepare("SELECT * FROM employees WHERE id_employee = :id LIMIT 1");
$stmtOld->execute([':id' => $id]);
$old = $stmtOld->fetch();

if (!$old) {
    $_SESSION['flash_error'] = 'Akun tidak ditemukan.';
    header('Location: ../profile.php');
    exit;
}

$fotoDbPath = $old['foto_karyawan'];
if (!empty($_FILES['foto_karyawan']['name']) && $_FILES['foto_karyawan']['error'] === UPLOAD_ERR_OK) {
    $allowedMime = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime  = finfo_file($finfo, $_FILES['foto_karyawan']['tmp_name']);
    finfo_close($finfo);

    if (!isset($allowedMime[$mime])) {
        $_SESSION['flash_error'] = 'Format foto harus JPG, PNG, atau WEBP.';
        header('Location: ../profile.php');
        exit;
    }

    $uploadDir = __DIR__ . '/../uploads/employees/';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0775, true);
    }

    $fileName = 'emp_' . preg_replace('/[^A-Za-z0-9_-]/', '', $nip) . '_' . time() . '.' . $allowedMime[$mime];
    if (move_uploaded_file($_FILES['foto_karyawan']['tmp_name'], $uploadDir . $fileName)) {
        if (!empty($old['foto_karyawan']) && file_exists(__DIR__ . '/../' . $old['foto_karyawan'])) {
            unlink(__DIR__ . '/../' . $old['foto_karyawan']);
        }
        $fotoDbPath = 'uploads/employees/' . $fileName;
    }
}

try {
    if ($newPassword !== '') {
        $sql = "UPDATE employees
                SET nip = :nip, nik = :nik, foto_karyawan = :foto,
                    nama_karyawan = :nama, divisi_karyawan = :divisi,
                    password = :pass
                WHERE id_employee = :id";
        $params = [
            ':nip'    => $nip,
            ':nik'    => $nik,
            ':foto'   => $fotoDbPath,
            ':nama'   => $nama,
            ':divisi' => $divisi,
            ':pass'   => password_hash($newPassword, PASSWORD_DEFAULT),
            ':id'     => $id,
        ];
    } else {
        $sql = "UPDATE employees
                SET nip = :nip, nik = :nik, foto_karyawan = :foto,
                    nama_karyawan = :nama, divisi_karyawan = :divisi
                WHERE id_employee = :id";
        $params = [
            ':nip'    => $nip,
            ':nik'    => $nik,
            ':foto'   => $fotoDbPath,
            ':nama'   => $nama,
            ':divisi' => $divisi,
            ':id'     => $id,
        ];
    }

    $pdo->prepare($sql)->execute($params);

    $_SESSION['user']['nip']             = $nip;
    $_SESSION['user']['nik']             = $nik;
    $_SESSION['user']['nama_karyawan']   = $nama;
    $_SESSION['user']['divisi_karyawan'] = $divisi;

    $_SESSION['flash_success'] = 'Profil Anda berhasil diperbarui.';
} catch (PDOException $e) {
    $_SESSION['flash_error'] = 'Gagal menyimpan profil (NIP atau NIK sudah digunakan akun lain).';
}

header('Location: ../profile.php');
exit;
