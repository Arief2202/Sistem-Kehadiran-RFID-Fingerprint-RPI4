<?php
require_once __DIR__ . '/includes/auth.php';
if (!empty($_SESSION['user'])) {
    header('Location: ' . (isAdmin() ? 'karyawan.php' : 'profile.php'));
} else {
    header('Location: login.php');
}
exit;
