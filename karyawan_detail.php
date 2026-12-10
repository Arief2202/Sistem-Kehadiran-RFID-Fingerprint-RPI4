<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
requireLogin();

$nip = trim($_GET['nip'] ?? '');
$nik = trim($_GET['nik'] ?? '');

if ($nip === '' && $nik === '') {
    $_SESSION['flash_error'] = 'Parameter NIP atau NIK tidak ditemukan.';
    header('Location: karyawan.php');
    exit;
}

if ($nip !== '') {
    $stmt = $pdo->prepare(
        "SELECT e.*, f.id_finger, f.sensor_finger_id, f.created_at AS finger_registered_at,
                r.id_rfid, r.sensor_rfid_nuid, r.created_at AS rfid_registered_at
         FROM employees e
         LEFT JOIN fingers f ON f.id_employee = e.id_employee
         LEFT JOIN rfids r   ON r.id_employee = e.id_employee
         WHERE e.nip = :val LIMIT 1"
    );
    $stmt->execute([':val' => $nip]);
} else {
    $stmt = $pdo->prepare(
        "SELECT e.*, f.id_finger, f.sensor_finger_id, f.created_at AS finger_registered_at,
                r.id_rfid, r.sensor_rfid_nuid, r.created_at AS rfid_registered_at
         FROM employees e
         LEFT JOIN fingers f ON f.id_employee = e.id_employee
         LEFT JOIN rfids r   ON r.id_employee = e.id_employee
         WHERE e.nik = :val LIMIT 1"
    );
    $stmt->execute([':val' => $nik]);
}

$emp = $stmt->fetch();
if (!$emp) {
    $_SESSION['flash_error'] = 'Data karyawan tidak ditemukan.';
    header('Location: karyawan.php');
    exit;
}

$totalFinger = (int)$pdo->query("SELECT COUNT(*) FROM fingers")->fetchColumn();
$isFingerFull = ($totalFinger >= 200);

$fotoPath = (!empty($emp['foto_karyawan']) && file_exists(__DIR__ . '/' . $emp['foto_karyawan']))
    ? $emp['foto_karyawan']
    : 'https://placehold.co/150x200?text=Foto+3x4';

$pageTitle = 'Detail Karyawan - ' . $emp['nama_karyawan'];
require_once __DIR__ . '/includes/header.php';
?>

<div class="mb-3 d-flex justify-content-between align-items-center">
    <a href="karyawan.php" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-arrow-left me-1"></i>Kembali ke Daftar Karyawan
    </a>

    <?php if (isAdmin()): ?>
        <div class="d-flex gap-2">
            <button class="btn btn-warning btn-sm" data-bs-toggle="modal" data-bs-target="#modalEditEmployee">
                <i class="bi bi-pencil-square me-1"></i>Edit Data
            </button>
            <?php if ((int)$emp['id_employee'] !== (int)$_SESSION['user']['id_employee']): ?>
                <form action="actions/employee_delete.php" method="POST" onsubmit="return confirm('Yakin ingin menghapus karyawan ini beserta data Finger & RFID-nya?');">
                    <input type="hidden" name="id_employee" value="<?= (int)$emp['id_employee'] ?>">
                    <button type="submit" class="btn btn-danger btn-sm">
                        <i class="bi bi-trash-fill me-1"></i>Hapus Karyawan
                    </button>
                </form>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<div class="row justify-content-center">
    <div class="col-lg-9">
        <div class="card shadow border-0 rounded-4 overflow-hidden">
            <div class="card-header bg-dark text-white py-3 d-flex justify-content-between align-items-center">
                <span class="fw-bold"><i class="bi bi-person-badge-fill text-info me-2"></i>KARTU IDENTITAS KARYAWAN</span>
                <span class="badge <?= $emp['role'] === 'admin' ? 'bg-info text-dark' : 'bg-secondary' ?>">
                    ROLE: <?= strtoupper(e($emp['role'])) ?>
                </span>
            </div>

            <div class="card-body p-4">
                <div class="row g-4 align-items-center">
                    <div class="col-md-4 text-center">
                        <img src="<?= e($fotoPath) ?>" alt="Foto <?= e($emp['nama_karyawan']) ?>" class="photo-3x4 shadow-sm mb-2">
                        <div class="small text-muted">Pas Foto 3x4</div>
                    </div>

                    <div class="col-md-8">
                        <h3 class="fw-bold mb-1"><?= e($emp['nama_karyawan']) ?></h3>
                        <p class="text-primary fw-semibold mb-3"><?= e($emp['divisi_karyawan']) ?></p>

                        <table class="table table-borderless table-sm mb-3">
                            <tr>
                                <th width="35%" class="text-muted">NIP</th>
                                <td class="fw-semibold">: <?= e($emp['nip']) ?></td>
                            </tr>
                            <tr>
                                <th class="text-muted">NIK</th>
                                <td class="fw-semibold">: <?= e($emp['nik']) ?></td>
                            </tr>
                            <tr>
                                <th class="text-muted">Terdaftar Sejak</th>
                                <td>: <?= date('d M Y H:i', strtotime($emp['created_at'])) ?></td>
                            </tr>
                        </table>

                        <hr>

                        <div class="row g-3">
                            <!-- Kolom Fingerprint -->
                            <div class="col-sm-6">
                                <div class="p-3 border rounded-3 bg-light h-100 d-flex flex-column justify-content-between">
                                    <div>
                                        <div class="fw-bold mb-2">
                                            <i class="bi bi-fingerprint text-success me-1"></i>Akses Fingerprint
                                        </div>
                                        <?php if (!empty($emp['id_finger'])): ?>
                                            <div class="badge bg-success mb-2">Terdaftar (Slot #<?= e((string)$emp['sensor_finger_id']) ?>)</div>
                                            <div class="small text-muted mb-3">Didaftarkan: <?= date('d/m/Y H:i', strtotime($emp['finger_registered_at'])) ?></div>
                                        <?php else: ?>
                                            <div class="small text-muted mb-3">Sidik jari belum terdaftar.</div>
                                        <?php endif; ?>
                                    </div>

                                    <div>
                                        <?php if (!empty($emp['id_finger'])): ?>
                                            <?php if (isAdmin()): ?>
                                                <button type="button"
                                                        class="btn btn-outline-danger btn-sm w-100"
                                                        onclick="triggerDeleteCredential(<?= (int)$emp['id_employee'] ?>, 'FINGER', this);">
                                                    <i class="bi bi-trash me-1"></i>Hapus Finger
                                                </button>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <?php if (isAdmin()): ?>
                                                <?php if (!$isFingerFull): ?>
                                                    <button type="button" id="btnRegisterFinger"
                                                            class="btn btn-success btn-sm w-100"
                                                            onclick="triggerRegister(<?= (int)$emp['id_employee'] ?>, 'FINGER', this);">
                                                        <i class="bi bi-fingerprint me-1"></i>Daftarkan Finger
                                                    </button>
                                                <?php else: ?>
                                                    <span class="d-inline-block w-100" tabindex="0" data-bs-toggle="tooltip" title="Kapasitas sensor fingerprint sudah penuh (maksimal 200 user)">
                                                        <button type="button" class="btn btn-secondary btn-sm w-100" disabled>
                                                            <i class="bi bi-fingerprint me-1"></i>Daftarkan Finger (Penuh)
                                                        </button>
                                                    </span>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="badge bg-secondary">Belum Terdaftar</span>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>

                            <!-- Kolom RFID -->
                            <div class="col-sm-6">
                                <div class="p-3 border rounded-3 bg-light h-100 d-flex flex-column justify-content-between">
                                    <div>
                                        <div class="fw-bold mb-2">
                                            <i class="bi bi-credit-card-2-front text-primary me-1"></i>Akses Kartu RFID
                                        </div>
                                        <?php if (!empty($emp['id_rfid'])): ?>
                                            <div class="badge bg-primary mb-2">NUID: <?= e($emp['sensor_rfid_nuid']) ?></div>
                                            <div class="small text-muted mb-3">Didaftarkan: <?= date('d/m/Y H:i', strtotime($emp['rfid_registered_at'])) ?></div>
                                        <?php else: ?>
                                            <div class="small text-muted mb-3">Kartu RFID belum terdaftar.</div>
                                        <?php endif; ?>
                                    </div>

                                    <div>
                                        <?php if (!empty($emp['id_rfid'])): ?>
                                            <?php if (isAdmin()): ?>
                                                <button type="button"
                                                        class="btn btn-outline-danger btn-sm w-100"
                                                        onclick="triggerDeleteCredential(<?= (int)$emp['id_employee'] ?>, 'RFID', this);">
                                                    <i class="bi bi-trash me-1"></i>Hapus RFID
                                                </button>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <?php if (isAdmin()): ?>
                                                <button type="button" id="btnRegisterRfid"
                                                        class="btn btn-primary btn-sm w-100"
                                                        onclick="triggerRegister(<?= (int)$emp['id_employee'] ?>, 'RFID', this);">
                                                    <i class="bi bi-credit-card-2-front me-1"></i>Daftarkan RFID
                                                </button>
                                            <?php else: ?>
                                                <span class="badge bg-secondary">Belum Terdaftar</span>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div id="registerFeedback" class="mt-3 d-none"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php if (isAdmin()): ?>
<div class="modal fade" id="modalEditEmployee" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form action="actions/employee_update.php" method="POST" enctype="multipart/form-data" class="modal-content">
            <input type="hidden" name="id_employee" value="<?= (int)$emp['id_employee'] ?>">
            <div class="modal-header bg-warning">
                <h5 class="modal-title fw-bold"><i class="bi bi-pencil-square me-2"></i>Edit Data Karyawan</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">NIP <span class="text-danger">*</span></label>
                        <input type="text" name="nip" class="form-control" value="<?= e($emp['nip']) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">NIK <span class="text-danger">*</span></label>
                        <input type="text" name="nik" class="form-control" value="<?= e($emp['nik']) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Nama Karyawan <span class="text-danger">*</span></label>
                        <input type="text" name="nama_karyawan" class="form-control" value="<?= e($emp['nama_karyawan']) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Divisi Karyawan <span class="text-danger">*</span></label>
                        <input type="text" name="divisi_karyawan" class="form-control" value="<?= e($emp['divisi_karyawan']) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Role Akses</label>
                        <select name="role" class="form-select">
                            <option value="user" <?= $emp['role'] === 'user' ? 'selected' : '' ?>>User (Karyawan)</option>
                            <option value="admin" <?= $emp['role'] === 'admin' ? 'selected' : '' ?>>Admin</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Ganti Foto (Opsional)</label>
                        <input type="file" name="foto_karyawan" class="form-control" accept="image/jpeg,image/png,image/webp">
                    </div>
                    <div class="col-12">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="reset_password" value="1" id="chkResetPass">
                            <label class="form-check-label" for="chkResetPass">
                                Reset password kembali ke default (<code>12345678</code>)
                            </label>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-warning fw-semibold"><i class="bi bi-save me-1"></i>Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>

<script>
async function triggerRegister(employeeId, type, btnEl) {
    const originalHtml = btnEl.innerHTML;
    const feedbackEl = document.getElementById('registerFeedback');

    btnEl.disabled = true;
    btnEl.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Ikuti Panduan di Layar LCD...';

    feedbackEl.className = 'alert alert-warning py-2 px-3 small mt-3 mb-0';
    feedbackEl.innerHTML = `<i class="bi bi-broadcast me-1"></i>Perintah registrasi <strong>${type}</strong> dikirim ke sensor. Silakan tempelkan ${type === 'FINGER' ? 'jari' : 'kartu'} pada unit pintu...`;

    try {
        const apiHost = window.location.hostname;
        const res = await fetch(`http://${apiHost}:5000/api/register`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ id_employee: employeeId, type: type })
        });
        const data = await res.json();

        if (!res.ok || !data.ok) {
            feedbackEl.className = 'alert alert-danger py-2 px-3 small mt-3 mb-0';
            feedbackEl.textContent = data.message || 'Registrasi gagal atau waktu habis.';
            btnEl.disabled = false;
            btnEl.innerHTML = originalHtml;
            return;
        }

        feedbackEl.className = 'alert alert-success py-2 px-3 small mt-3 mb-0';
        feedbackEl.innerHTML = `<i class="bi bi-check-circle-fill me-1"></i>${data.message} Memuat ulang halaman...`;

        setTimeout(() => {
            window.location.reload();
        }, 1200);
    } catch (err) {
        feedbackEl.className = 'alert alert-danger py-2 px-3 small mt-3 mb-0';
        feedbackEl.textContent = 'Tidak dapat terhubung ke Python Service (port 5000).';
        btnEl.disabled = false;
        btnEl.innerHTML = originalHtml;
    }
}

async function triggerDeleteCredential(employeeId, type, btnEl) {
    const label = type === 'FINGER' ? 'sidik jari' : 'kartu RFID';
    if (!confirm(`Yakin ingin menghapus data ${label} karyawan ini agar bisa didaftarkan ulang?`)) {
        return;
    }

    const originalHtml = btnEl.innerHTML;
    const feedbackEl = document.getElementById('registerFeedback');
    const endpoint = type === 'FINGER' ? '/api/delete-finger' : '/api/delete-rfid';

    btnEl.disabled = true;
    btnEl.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Menghapus...';

    try {
        const apiHost = window.location.hostname;
        const res = await fetch(`http://${apiHost}:5000${endpoint}`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ id_employee: employeeId })
        });
        const data = await res.json();

        if (!res.ok || !data.ok) {
            feedbackEl.className = 'alert alert-danger py-2 px-3 small mt-3 mb-0';
            feedbackEl.textContent = data.message || `Gagal menghapus data ${label}.`;
            btnEl.disabled = false;
            btnEl.innerHTML = originalHtml;
            return;
        }

        feedbackEl.className = 'alert alert-success py-2 px-3 small mt-3 mb-0';
        feedbackEl.innerHTML = `<i class="bi bi-check-circle-fill me-1"></i>${data.message} Memuat ulang halaman...`;

        setTimeout(() => {
            window.location.reload();
        }, 900);
    } catch (err) {
        feedbackEl.className = 'alert alert-danger py-2 px-3 small mt-3 mb-0';
        feedbackEl.textContent = 'Tidak dapat terhubung ke Python Service (port 5000).';
        btnEl.disabled = false;
        btnEl.innerHTML = originalHtml;
    }
}
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
