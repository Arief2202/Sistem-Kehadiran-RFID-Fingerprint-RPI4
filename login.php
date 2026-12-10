<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

if (!empty($_SESSION['user'])) {
    header('Location: karyawan.php');
    exit;
}

$pageTitle = 'Login - Mixing Room Access Control';
require_once __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center align-items-center" style="min-height: 82vh;">
    <div class="col-md-5 col-lg-4">
        <div class="card shadow border-0 rounded-4">
            <div class="card-body p-4 p-md-5">
                <div class="text-center mb-4">
                    <div class="bg-dark text-info d-inline-flex align-items-center justify-content-center rounded-circle mb-3" style="width: 64px; height: 64px;">
                        <i class="bi bi-fingerprint fs-2"></i>
                    </div>
                    <h4 class="fw-bold mb-1">Mixing Room Access</h4>
                    <p class="text-muted small mb-0">Masuk menggunakan NIP atau NIK Anda</p>
                </div>

                <form action="actions/login_process.php" method="POST">
                    <div class="mb-3">
                        <label for="identity" class="form-label fw-semibold">NIP / NIK</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-person-badge"></i></span>
                            <input type="text" class="form-control" id="identity" name="identity" placeholder="Masukkan NIP atau NIK" required autofocus>
                        </div>
                    </div>

                    <div class="mb-4">
                        <label for="password" class="form-label fw-semibold">Password</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-key"></i></span>
                            <input type="password" class="form-control" id="password" name="password" placeholder="Default: 12345678" required>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-dark w-100 py-2 fw-semibold">
                        <i class="bi bi-box-arrow-in-right me-1"></i>Login
                    </button>
                </form>

                <div class="mt-4 pt-3 border-top text-center">
                    <small class="text-muted">Default Admin: <code>ADMIN001</code> / <code>12345678</code></small>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
