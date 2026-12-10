<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function requireLogin(): void
{
    if (empty($_SESSION['user'])) {
        header('Location: login.php');
        exit;
    }
}

function requireAdmin(): void
{
    requireLogin();
    if (($_SESSION['user']['role'] ?? '') !== 'admin') {
        $_SESSION['flash_error'] = 'Akses ditolak. Fitur ini khusus Admin.';
        header('Location: karyawan.php');
        exit;
    }
}

function isAdmin(): bool
{
    return (($_SESSION['user']['role'] ?? '') === 'admin');
}

function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
