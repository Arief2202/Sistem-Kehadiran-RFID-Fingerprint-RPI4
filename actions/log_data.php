<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
requireLogin();

header('Content-Type: application/json; charset=utf-8');

$sql = "SELECT l.id_log, l.in_time, l.in_method,
               e.nip, e.nik, e.nama_karyawan, e.divisi_karyawan, e.foto_karyawan
        FROM logs l
        INNER JOIN employees e ON e.id_employee = l.id_employee
        ORDER BY l.in_time DESC, l.id_log DESC";
$rows = $pdo->query($sql)->fetchAll();

$months = [
    1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
    5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
    9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des'
];

$data = [];
foreach ($rows as $r) {
    $ts = strtotime($r['in_time']);
    $dateStr = date('d', $ts) . ' ' . $months[(int)date('n', $ts)] . ' ' . date('Y', $ts);
    $timeStr = date('H:i:s', $ts) . ' WIB';

    $foto = (!empty($r['foto_karyawan']) && file_exists(__DIR__ . '/../' . $r['foto_karyawan']))
        ? $r['foto_karyawan']
        : 'https://placehold.co/60x80?text=3x4';

    $data[] = [
        'id_log'          => (int)$r['id_log'],
        'in_time_raw'     => $r['in_time'],
        'date_formatted'  => $dateStr,
        'time_formatted'  => $timeStr,
        'foto'            => $foto,
        'nama_karyawan'   => $r['nama_karyawan'],
        'nip'             => $r['nip'],
        'nik'             => $r['nik'],
        'divisi_karyawan' => $r['divisi_karyawan'],
        'in_method'       => strtolower($r['in_method']),
    ];
}

echo json_encode(['data' => $data]);
