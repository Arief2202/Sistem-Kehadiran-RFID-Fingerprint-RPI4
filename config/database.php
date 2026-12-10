<?php
declare(strict_types=1);
date_default_timezone_set('Asia/Jakarta');

$DB_HOST = '127.0.0.1';
$DB_NAME = 'db_mixing_access';
$DB_USER = 'mixing_user';
$DB_PASS = 'mixing_pass123'; // Sesuaikan dengan password MariaDB/MySQL Anda

try {
    $pdo = new PDO(
        "mysql:host={$DB_HOST};dbname={$DB_NAME};charset=utf8mb4",
        $DB_USER,
        $DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch (PDOException $e) {
    die('Koneksi database gagal: ' . htmlspecialchars($e->getMessage()));
}

// Auto-seed akun admin default (NIP: ADMIN001, Password: 12345678) jika tabel masih kosong
$stmtCount = $pdo->query("SELECT COUNT(*) FROM employees");
if ((int)$stmtCount->fetchColumn() === 0) {
    $defaultHash = password_hash('12345678', PASSWORD_DEFAULT);
    $seed = $pdo->prepare(
        "INSERT INTO employees (nip, nik, nama_karyawan, divisi_karyawan, role, password)
         VALUES (:nip, :nik, :nama, :divisi, 'admin', :pass)"
    );
    $seed->execute([
        ':nip'    => 'admin',
        ':nik'    => '0',
        ':nama'   => 'Administrator Mixing Room',
        ':divisi' => 'Engineering & Automation',
        ':pass'   => $defaultHash,
    ]);
}
