<?php
session_start();
require_once 'config/database.php';
require_once 'includes/auth_check.php';

if (isset($_SESSION['user_id'])) {
    logActivity($pdo, (int)$_SESSION['user_id'], 'Logout', 'Auth', 'User keluar dari sistem CMS');
}

session_unset();
session_destroy();
header('Location: login.php');
exit;
