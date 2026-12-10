<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
requireAdmin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../karyawan.php');
    exit;
}

$nip    = trim($_POST['nip'] ?? '');
$nik    = trim($_POST['nik'] ?? '');
$nama   = trim($_POST['nama_karyawan'] ?? '');
$divisi = trim($_POST['divisi_karyawan'] ?? '');
$role   = ($_POST['role'] ?? 'user') === 'admin' ? 'admin' : 'user';

if ($nip === '' || $nik === '' || $nama === '' || $divisi === '') {
    $_SESSION['flash_error'] = 'Semua kolom bertanda * wajib diisi.';
    header('Location: ../karyawan.php');
    exit;
}

// Proses Upload Foto (opsional)
$fotoDbPath = null;
if (!empty($_FILES['foto_karyawan']['name']) && $_FILES['foto_karyawan']['error'] === UPLOAD_ERR_OK) {
    $allowedMime = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime  = finfo_file($finfo, $_FILES['foto_karyawan']['tmp_name']);
    finfo_close($finfo);

    if (!isset($allowedMime[$mime])) {
        $_SESSION['flash_error'] = 'Format foto harus JPG, PNG, atau WEBP.';
        header('Location: ../karyawan.php');
        exit;
    }

    $uploadDir = __DIR__ . '/../uploads/employees/';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0775, true);
    }

    $fileName = 'emp_' . preg_replace('/[^A-Za-z0-9_-]/', '', $nip) . '_' . time() . '.' . $allowedMime[$mime];
    if (move_uploaded_file($_FILES['foto_karyawan']['tmp_name'], $uploadDir . $fileName)) {
        $fotoDbPath = 'uploads/employees/' . $fileName;
    }
}

try {
    $hash = password_hash('12345678', PASSWORD_DEFAULT);
    $stmt = $pdo->prepare(
        "INSERT INTO employees (nip, nik, foto_karyawan, nama_karyawan, divisi_karyawan, role, password)
         VALUES (:nip, :nik, :foto, :nama, :divisi, :role, :pass)"
    );
    $stmt->execute([
        ':nip'    => $nip,
        ':nik'    => $nik,
        ':foto'   => $fotoDbPath,
        ':nama'   => $nama,
        ':divisi' => $divisi,
        ':role'   => $role,
        ':pass'   => $hash,
    ]);

    $_SESSION['flash_success'] = 'Karyawan berhasil ditambahkan dengan password default 12345678.';
} catch (PDOException $e) {
    if ($fotoDbPath && file_exists(__DIR__ . '/../' . $fotoDbPath)) {
        unlink(__DIR__ . '/../' . $fotoDbPath);
    }
    $_SESSION['flash_error'] = 'Gagal menyimpan data (NIP atau NIK mungkin sudah terdaftar).';
}

header('Location: ../karyawan.php');
exit;
