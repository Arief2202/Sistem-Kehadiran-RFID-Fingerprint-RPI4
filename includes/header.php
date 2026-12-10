<?php
$currentPage = basename($_SERVER['PHP_SELF']);
$brandTarget = !empty($_SESSION['user']) ? (isAdmin() ? 'karyawan.php' : 'profile.php') : 'login.php';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle ?? 'Mixing Room Access Control') ?></title>
    <!-- Bootstrap 5.3 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <!-- DataTables Bootstrap 5 CSS -->
    <link href="https://cdn.datatables.net/2.1.8/css/dataTables.bootstrap5.min.css" rel="stylesheet">
    <style>
        body { background-color: #f4f6f9; }
        .navbar-brand { font-weight: 700; letter-spacing: 0.3px; }
        .photo-3x4 {
            width: 150px;
            height: 200px;
            object-fit: cover;
            border-radius: 8px;
            border: 2px solid #dee2e6;
            background-color: #e9ecef;
        }
        .table-avatar {
            width: 38px;
            height: 48px;
            object-fit: cover;
            border-radius: 4px;
            border: 1px solid #dee2e6;
        }
    </style>
</head>
<body>
<?php if (!empty($_SESSION['user'])): ?>
<nav class="navbar navbar-expand-lg navbar-dark bg-dark shadow-sm mb-4">
    <div class="container">
        <a class="navbar-brand" href="<?= e($brandTarget) ?>">
            <i class="bi bi-shield-lock-fill text-info me-2"></i>Mixing Room Access
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="mainNav">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                <?php if (isAdmin()): ?>
                    <li class="nav-item">
                        <a class="nav-link <?= in_array($currentPage, ['karyawan.php', 'karyawan_detail.php']) ? 'active fw-semibold' : '' ?>" href="karyawan.php">
                            <i class="bi bi-people-fill me-1"></i>Karyawan
                        </a>
                    </li>
                <?php endif; ?>
                <li class="nav-item">
                    <a class="nav-link <?= $currentPage === 'profile.php' ? 'active fw-semibold' : '' ?>" href="profile.php">
                        <i class="bi bi-person-badge-fill me-1"></i>Profile
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $currentPage === 'log.php' ? 'active fw-semibold' : '' ?>" href="log.php">
                        <i class="bi bi-clock-history me-1"></i>Log Masuk
                    </a>
                </li>
            </ul>
            <div class="d-flex align-items-center text-white gap-3">
                <a href="profile.php" class="text-white text-decoration-none small">
                    <i class="bi bi-person-circle me-1"></i><?= e($_SESSION['user']['nama_karyawan']) ?>
                    <span class="badge <?= isAdmin() ? 'bg-info text-dark' : 'bg-secondary' ?> ms-1">
                        <?= strtoupper(e($_SESSION['user']['role'])) ?>
                    </span>
                </a>
                <a href="actions/logout.php" class="btn btn-outline-light btn-sm">
                    <i class="bi bi-box-arrow-right me-1"></i>Logout
                </a>
            </div>
        </div>
    </div>
</nav>
<?php endif; ?>

<div class="container pb-5">
    <?php if (!empty($_SESSION['flash_success'])): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i><?= e($_SESSION['flash_success']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php unset($_SESSION['flash_success']); ?>
    <?php endif; ?>

    <?php if (!empty($_SESSION['flash_error'])): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i><?= e($_SESSION['flash_error']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php unset($_SESSION['flash_error']); ?>
    <?php endif; ?>
