<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
requireAdmin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../karyawan.php');
    exit;
}

$id          = (int)($_POST['id_employee'] ?? 0);
$nip         = trim($_POST['nip'] ?? '');
$nik         = trim($_POST['nik'] ?? '');
$nama        = trim($_POST['nama_karyawan'] ?? '');
$divisi      = trim($_POST['divisi_karyawan'] ?? '');
$role        = ($_POST['role'] ?? 'user') === 'admin' ? 'admin' : 'user';
$resetPass   = !empty($_POST['reset_password']);
$newPassword = $_POST['new_password'] ?? '';

$stmtOld = $pdo->prepare("SELECT * FROM employees WHERE id_employee = :id");
$stmtOld->execute([':id' => $id]);
$old = $stmtOld->fetch();

if (!$old) {
    $_SESSION['flash_error'] = 'Data karyawan tidak ditemukan.';
    header('Location: ../karyawan.php');
    exit;
}

if (!$resetPass && $newPassword !== '' && strlen($newPassword) < 6) {
    $_SESSION['flash_error'] = 'Password baru minimal 6 karakter.';
    header('Location: ../karyawan_detail.php?nip=' . urlencode($old['nip']));
    exit;
}

$fotoDbPath = $old['foto_karyawan'];
if (!empty($_FILES['foto_karyawan']['name']) && $_FILES['foto_karyawan']['error'] === UPLOAD_ERR_OK) {
    $allowedMime = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime  = finfo_file($finfo, $_FILES['foto_karyawan']['tmp_name']);
    finfo_close($finfo);

    if (isset($allowedMime[$mime])) {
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
}

try {
    if ($resetPass || $newPassword !== '') {
        $finalPassword = $resetPass ? '12345678' : $newPassword;
        $sql = "UPDATE employees
                SET nip = :nip, nik = :nik, foto_karyawan = :foto,
                    nama_karyawan = :nama, divisi_karyawan = :divisi,
                    role = :role, password = :pass
                WHERE id_employee = :id";
        $params = [
            ':nip'    => $nip,
            ':nik'    => $nik,
            ':foto'   => $fotoDbPath,
            ':nama'   => $nama,
            ':divisi' => $divisi,
            ':role'   => $role,
            ':pass'   => password_hash($finalPassword, PASSWORD_DEFAULT),
            ':id'     => $id,
        ];
    } else {
        $sql = "UPDATE employees
                SET nip = :nip, nik = :nik, foto_karyawan = :foto,
                    nama_karyawan = :nama, divisi_karyawan = :divisi,
                    role = :role
                WHERE id_employee = :id";
        $params = [
            ':nip'    => $nip,
            ':nik'    => $nik,
            ':foto'   => $fotoDbPath,
            ':nama'   => $nama,
            ':divisi' => $divisi,
            ':role'   => $role,
            ':id'     => $id,
        ];
    }

    $pdo->prepare($sql)->execute($params);

    // Sinkronkan session jika admin mengedit akunnya sendiri dari halaman ini
    if ((int)$_SESSION['user']['id_employee'] === $id) {
        $_SESSION['user']['nip']             = $nip;
        $_SESSION['user']['nik']             = $nik;
        $_SESSION['user']['nama_karyawan']   = $nama;
        $_SESSION['user']['divisi_karyawan'] = $divisi;
        $_SESSION['user']['role']            = $role;
    }

    $_SESSION['flash_success'] = 'Data karyawan berhasil diperbarui.';
} catch (PDOException $e) {
    $_SESSION['flash_error'] = 'Gagal memperbarui data (NIP atau NIK bentrok).';
}

header('Location: ../karyawan_detail.php?nip=' . urlencode($nip));
exit;
