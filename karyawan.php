<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
requireLogin();

$sql = "SELECT e.*,
               f.id_finger, f.sensor_finger_id,
               r.id_rfid, r.sensor_rfid_nuid
        FROM employees e
        LEFT JOIN fingers f ON f.id_employee = e.id_employee
        LEFT JOIN rfids r   ON r.id_employee = e.id_employee
        ORDER BY e.nama_karyawan ASC";
$employees = $pdo->query($sql)->fetchAll();

$totalFinger = (int)$pdo->query("SELECT COUNT(*) FROM fingers")->fetchColumn();

$pageTitle = 'Data Karyawan - Mixing Room Access';
require_once __DIR__ . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h4 class="fw-bold mb-0">Data Karyawan</h4>
        <small class="text-muted">
            Kapasitas Fingerprint Terpakai:
            <span class="badge <?= $totalFinger >= 200 ? 'bg-danger' : 'bg-primary' ?>">
                <?= $totalFinger ?> / 200
            </span>
        </small>
    </div>

    <?php if (isAdmin()): ?>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalAddEmployee">
            <i class="bi bi-person-plus-fill me-1"></i>Tambah Karyawan
        </button>
    <?php endif; ?>
</div>

<div class="card shadow-sm border-0">
    <div class="card-body">
        <div class="table-responsive">
            <table id="tableKaryawan" class="table table-striped table-hover align-middle w-100">
                <thead class="table-dark">
                    <tr>
                        <th width="5%">No</th>
                        <th>Foto</th>
                        <th>NIP</th>
                        <th>NIK</th>
                        <th>Nama Karyawan</th>
                        <th>Divisi</th>
                        <th>Role</th>
                        <th>Status Akses</th>
                        <th width="16%" class="text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($employees as $idx => $emp): ?>
                        <?php
                        $fotoPath = (!empty($emp['foto_karyawan']) && file_exists(__DIR__ . '/' . $emp['foto_karyawan']))
                            ? $emp['foto_karyawan']
                            : 'https://placehold.co/150x200?text=3x4';
                        ?>
                        <tr>
                            <td><?= $idx + 1 ?></td>
                            <td>
                                <img src="<?= e($fotoPath) ?>" alt="Foto" class="table-avatar">
                            </td>
                            <td class="fw-semibold"><?= e($emp['nip']) ?></td>
                            <td><?= e($emp['nik']) ?></td>
                            <td><?= e($emp['nama_karyawan']) ?></td>
                            <td><?= e($emp['divisi_karyawan']) ?></td>
                            <td>
                                <span class="badge <?= $emp['role'] === 'admin' ? 'bg-info text-dark' : 'bg-secondary' ?>">
                                    <?= strtoupper(e($emp['role'])) ?>
                                </span>
                            </td>
                            <td>
                                <?php if (!empty($emp['id_finger'])): ?>
                                    <span class="badge bg-success me-1"><i class="bi bi-fingerprint"></i> ID #<?= e((string)$emp['sensor_finger_id']) ?></span>
                                <?php else: ?>
                                    <span class="badge bg-light text-muted border me-1">Finger -</span>
                                <?php endif; ?>

                                <?php if (!empty($emp['id_rfid'])): ?>
                                    <span class="badge bg-primary"><i class="bi bi-credit-card-2-front"></i> RFID</span>
                                <?php else: ?>
                                    <span class="badge bg-light text-muted border">RFID -</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <a href="karyawan_detail.php?nip=<?= urlencode($emp['nip']) ?>" class="btn btn-sm btn-outline-dark" title="Detail Karyawan">
                                    <i class="bi bi-person-vcard me-1"></i>Detail
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php if (isAdmin()): ?>
<!-- Modal Tambah Karyawan -->
<div class="modal fade" id="modalAddEmployee" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form action="actions/employee_store.php" method="POST" enctype="multipart/form-data" class="modal-content">
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title"><i class="bi bi-person-plus-fill me-2"></i>Daftarkan Karyawan Baru</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">NIP (Nomor Induk Pekerja) <span class="text-danger">*</span></label>
                        <input type="text" name="nip" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">NIK (Nomor Induk Kependudukan) <span class="text-danger">*</span></label>
                        <input type="text" name="nik" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Nama Karyawan <span class="text-danger">*</span></label>
                        <input type="text" name="nama_karyawan" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Divisi Karyawan <span class="text-danger">*</span></label>
                        <input type="text" name="divisi_karyawan" class="form-control" placeholder="Contoh: Mixing / Produksi / QC" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Role Akses <span class="text-danger">*</span></label>
                        <select name="role" class="form-select" required>
                            <option value="user" selected>User (Karyawan)</option>
                            <option value="admin">Admin</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Foto Karyawan (Rasio 3x4, JPG/PNG)</label>
                        <input type="file" name="foto_karyawan" class="form-control" accept="image/jpeg,image/png,image/webp">
                    </div>
                    <div class="col-12">
                        <div class="alert alert-info py-2 mb-0 small">
                            <i class="bi bi-info-circle me-1"></i>Password awal otomatis diset ke <strong>12345678</strong> (terenkripsi). Registrasi Finger & RFID dilakukan di halaman <strong>Detail Karyawan</strong> setelah data disimpan.
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>Simpan Karyawan</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
