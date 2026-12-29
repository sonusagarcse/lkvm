<?php
// certificate_verify/admin/delete_certificate.php - POST + CSRF Protected Delete
require_once __DIR__ . '/_common.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: admin.php');
    exit;
}

$token = $_POST['csrf_token'] ?? '';
if (empty($_SESSION['cert_csrf']) || !hash_equals($_SESSION['cert_csrf'], $token)) {
    die('CSRF validation failed.');
}

$id = intval($_POST['id'] ?? 0);
if ($id > 0) {
    $m = db();
    // Delete associated files safely
    $stmt = $m->prepare("SELECT photo_path, pdf_path FROM certificates WHERE id=?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $stmt->bind_result($photo, $pdf);
    $stmt->fetch();
    $stmt->close();

    $baseDir = dirname(__DIR__) . '/';
    if ($photo && file_exists($baseDir . $photo)) {
        @unlink($baseDir . $photo);
    }
    if ($pdf && file_exists($baseDir . $pdf)) {
        @unlink($baseDir . $pdf);
    }

    $stmt2 = $m->prepare("DELETE FROM certificates WHERE id=?");
    $stmt2->bind_param('i', $id);
    $stmt2->execute();
    $stmt2->close();
    $m->close();
}

header('Location: admin.php');
exit;
