<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
requireLogin();

$id = (int)$_SESSION['user']['id_employee'];

$stmt = $pdo->prepare(
    "SELECT e.*, f.id_finger, f.sensor_finger_id, f.created_at AS finger_registered_at,
            r.id_rfid, r.sensor_rfid_nuid, r.created_at AS rfid_registered_at
     FROM employees e
     LEFT JOIN fingers f ON f.id_employee = e.id_employee
     LEFT JOIN rfids r   ON r.id_employee = e.id_employee
     WHERE e.id_employee = :id LIMIT 1"
);
$stmt->execute([':id' => $id]);
$emp = $stmt->fetch();

if (!$emp) {
    header('Location: actions/logout.php');
    exit;
}

$fotoPath = (!empty($emp['foto_karyawan']) && file_exists(__DIR__ . '/' . $emp['foto_karyawan']))
    ? $emp['foto_karyawan']
    : 'https://placehold.co/150x200?text=Foto+3x4';

$pageTitle = 'Profil Saya - ' . $emp['nama_karyawan'];
require_once __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-lg-9">
        <div class="card shadow border-0 rounded-4 overflow-hidden">
            <div class="card-header bg-dark text-white py-3 d-flex justify-content-between align-items-center">
                <span class="fw-bold"><i class="bi bi-person-badge-fill text-info me-2"></i>PROFIL KARYAWAN</span>
                <div class="d-flex align-items-center gap-2">
                    <span class="badge <?= $emp['role'] === 'admin' ? 'bg-info text-dark' : 'bg-secondary' ?>">
                        ROLE: <?= strtoupper(e($emp['role'])) ?>
                    </span>
                    <button type="button" id="btnEnableEditProfile" class="btn btn-warning btn-sm fw-semibold">
                        <i class="bi bi-pencil-square me-1"></i>Edit Profil
                    </button>
                </div>
            </div>

            <form action="actions/profile_update.php" method="POST" enctype="multipart/form-data" id="formProfile">
                <div class="card-body p-4">
                    <div class="row g-4">
                        <!-- Kolom Foto -->
                        <div class="col-md-4 text-center">
                            <img src="<?= e($fotoPath) ?>" id="profilePhotoPreview" alt="Foto Profil" class="photo-3x4 shadow-sm mb-2">
                            <div class="small text-muted mb-2">Pas Foto 3x4</div>

                            <div id="photoUploadWrapper" class="d-none text-start mt-2">
                                <label class="form-label small fw-semibold mb-1">Ganti Foto (JPG/PNG/WEBP)</label>
                                <input type="file" name="foto_karyawan" id="inputProfilePhoto"
                                       class="form-control form-control-sm profile-editable"
                                       accept="image/jpeg,image/png,image/webp" disabled>
                            </div>
                        </div>

                        <!-- Kolom Input Data Profil -->
                        <div class="col-md-8">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold text-muted mb-1">NIP</label>
                                    <input type="text" name="nip" class="form-control profile-editable"
                                           value="<?= e($emp['nip']) ?>" required disabled>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold text-muted mb-1">NIK</label>
                                    <input type="text" name="nik" class="form-control profile-editable"
                                           value="<?= e($emp['nik']) ?>" required disabled>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold text-muted mb-1">Nama Lengkap</label>
                                    <input type="text" name="nama_karyawan" class="form-control profile-editable"
                                           value="<?= e($emp['nama_karyawan']) ?>" required disabled>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold text-muted mb-1">Divisi</label>
                                    <input type="text" name="divisi_karyawan" class="form-control profile-editable"
                                           value="<?= e($emp['divisi_karyawan']) ?>" required disabled>
                                </div>

                                <!-- Bagian Ubah Password (muncul saat mode edit aktif) -->
                                <div id="passwordSection" class="col-12 d-none">
                                    <div class="p-3 border rounded-3 bg-light">
                                        <div class="fw-semibold small mb-2 text-dark">
                                            <i class="bi bi-key-fill text-warning me-1"></i>Ubah Password (Kosongkan jika tidak ingin mengganti)
                                        </div>
                                        <div class="row g-2">
                                            <div class="col-md-6">
                                                <input type="password" name="new_password" id="profileNewPass"
                                                       class="form-control form-control-sm profile-editable"
                                                       placeholder="Password baru (min. 6 karakter)" minlength="6" disabled>
                                            </div>
                                            <div class="col-md-6">
                                                <input type="password" name="confirm_password" id="profileConfirmPass"
                                                       class="form-control form-control-sm profile-editable"
                                                       placeholder="Ulangi password baru" minlength="6" disabled>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <hr class="my-4">

                            <!-- Status Kredensial Pintu (Hanya Admin yang bisa mendaftarkan) -->
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="fw-bold small text-uppercase text-muted">Status Akses Pintu Mixing Room</span>
                                <span class="badge bg-light text-muted border">Dikelola oleh Admin</span>
                            </div>

                            <div class="row g-3">
                                <div class="col-sm-6">
                                    <div class="p-3 border rounded-3 bg-light h-100">
                                        <div class="fw-bold mb-1">
                                            <i class="bi bi-fingerprint text-success me-1"></i>Fingerprint
                                        </div>
                                        <?php if (!empty($emp['id_finger'])): ?>
                                            <span class="badge bg-success">Terdaftar (Slot #<?= e((string)$emp['sensor_finger_id']) ?>)</span>
                                            <div class="small text-muted mt-1">Sejak: <?= date('d/m/Y H:i', strtotime($emp['finger_registered_at'])) ?></div>
                                        <?php else: ?>
                                            <span class="badge bg-secondary">Belum Terdaftar</span>
                                            <div class="small text-muted mt-1">Hubungi Admin untuk pendaftaran.</div>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <div class="col-sm-6">
                                    <div class="p-3 border rounded-3 bg-light h-100">
                                        <div class="fw-bold mb-1">
                                            <i class="bi bi-credit-card-2-front text-primary me-1"></i>Kartu RFID
                                        </div>
                                        <?php if (!empty($emp['id_rfid'])): ?>
                                            <span class="badge bg-primary">Terdaftar (<?= e($emp['sensor_rfid_nuid']) ?>)</span>
                                            <div class="small text-muted mt-1">Sejak: <?= date('d/m/Y H:i', strtotime($emp['rfid_registered_at'])) ?></div>
                                        <?php else: ?>
                                            <span class="badge bg-secondary">Belum Terdaftar</span>
                                            <div class="small text-muted mt-1">Hubungi Admin untuk pendaftaran.</div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>

                            <!-- Tombol Save & Batal di bagian bawah (muncul saat mode edit) -->
                            <div id="profileActionButtons" class="mt-4 pt-3 border-top d-none d-flex justify-content-end gap-2">
                                <button type="button" id="btnCancelEditProfile" class="btn btn-outline-secondary">
                                    <i class="bi bi-x-circle me-1"></i>Batal
                                </button>
                                <button type="submit" class="btn btn-primary fw-semibold">
                                    <i class="bi bi-check-circle-fill me-1"></i>Simpan Perubahan
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const btnEdit       = document.getElementById('btnEnableEditProfile');
    const btnCancel     = document.getElementById('btnCancelEditProfile');
    const actionBtns    = document.getElementById('profileActionButtons');
    const passSection   = document.getElementById('passwordSection');
    const photoWrapper  = document.getElementById('photoUploadWrapper');
    const photoInput    = document.getElementById('inputProfilePhoto');
    const photoPreview  = document.getElementById('profilePhotoPreview');
    const editableItems = document.querySelectorAll('.profile-editable');
    const formProfile   = document.getElementById('formProfile');

    const initialPhotoSrc = photoPreview.src;

    btnEdit.addEventListener('click', function () {
        editableItems.forEach(el => el.disabled = false);
        passSection.classList.remove('d-none');
        photoWrapper.classList.remove('d-none');
        actionBtns.classList.remove('d-none');
        btnEdit.classList.add('d-none');
    });

    btnCancel.addEventListener('click', function () {
        formProfile.reset();
        photoPreview.src = initialPhotoSrc;
        editableItems.forEach(el => el.disabled = true);
        passSection.classList.add('d-none');
        photoWrapper.classList.add('d-none');
        actionBtns.classList.add('d-none');
        btnEdit.classList.remove('d-none');
    });

    photoInput.addEventListener('change', function () {
        if (this.files && this.files[0]) {
            const reader = new FileReader();
            reader.onload = e => { photoPreview.src = e.target.result; };
            reader.readAsDataURL(this.files[0]);
        }
    });
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
