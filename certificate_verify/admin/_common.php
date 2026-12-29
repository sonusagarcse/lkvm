<?php
require_once __DIR__ . '/../config.php';
if (isset($_GET['logout'])) {
    unset($_SESSION['admin_id']);
    header('Location: ../index.php');
    exit;
}
if (empty($_SESSION['cert_csrf'])) {
    $_SESSION['cert_csrf'] = bin2hex(random_bytes(32));
}
?>
