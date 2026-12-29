<?php
/**
 * process_donation.php — Razorpay Donation Payment Handler
 * Verifies CSRF, payment signature, authoritative Razorpay amount, prevents replay duplicates,
 * and records donation using prepared statements.
 */
require_once 'connection.php';
require_once 'includes/smtp_helper.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method']);
    exit;
}

if (!verify_csrf_token()) {
    echo json_encode(['status' => 'error', 'message' => 'Security token expired. Please refresh the page and try again.']);
    exit;
}

$rzp_key_id     = $settings['razorpay_key_id'] ?? '';
$rzp_key_secret = $settings['razorpay_key_secret'] ?? '';
$is_localhost   = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
$ssl_verify     = !$is_localhost;

$action = $_POST['action'] ?? '';

// ── Step 1: Create Razorpay Order ───────────────────────────────────────────
if ($action === 'create_order') {
    $amount  = intval(round(floatval($_POST['amount'] ?? 0) * 100)); // paise
    $name    = trim($_POST['name'] ?? '');
    $email   = trim($_POST['email'] ?? '');
    $phone   = trim($_POST['contact'] ?? '');

    if ($amount < 100) {
        echo json_encode(['status' => 'error', 'message' => 'Minimum donation is ₹1']);
        exit;
    }

    if (empty($rzp_key_id) || empty($rzp_key_secret)) {
        echo json_encode(['status' => 'error', 'message' => 'Payment gateway not configured. Please contact admin.']);
        exit;
    }

    $payload = json_encode([
        'amount'          => $amount,
        'currency'        => 'INR',
        'receipt'         => 'donate_' . time(),
        'payment_capture' => 1,
        'notes'           => ['name' => $name, 'email' => $email]
    ]);

    $ch = curl_init('https://api.razorpay.com/v1/orders');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_USERPWD        => "$rzp_key_id:$rzp_key_secret",
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_SSL_VERIFYPEER => $ssl_verify,
        CURLOPT_TIMEOUT        => 15,
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode === 200) {
        $order = json_decode($response, true);
        echo json_encode(['status' => 'success', 'order_id' => $order['id'], 'amount' => $amount]);
    } else {
        $err = json_decode($response, true);
        echo json_encode(['status' => 'error', 'message' => $err['error']['description'] ?? 'Order creation failed']);
    }
    exit;
}

// ── Step 2: Verify Payment Signature, Amount & Save Donation ────────────────
if ($action === 'verify_payment') {
    $order_id   = trim($_POST['razorpay_order_id'] ?? '');
    $payment_id = trim($_POST['razorpay_payment_id'] ?? '');
    $signature  = trim($_POST['razorpay_signature'] ?? '');

    if ($order_id === '' || $payment_id === '' || $signature === '' || empty($rzp_key_secret)) {
        echo json_encode(['status' => 'error', 'message' => 'Missing payment verification data.']);
        exit;
    }

    // Verify HMAC SHA256 signature
    $expected = hash_hmac('sha256', $order_id . '|' . $payment_id, $rzp_key_secret);
    if (!hash_equals($expected, $signature)) {
        echo json_encode(['status' => 'error', 'message' => 'Payment verification failed. Please contact support.']);
        exit;
    }

    // Replay / duplicate payment_id check
    $dupStmt = $con->prepare("SELECT id FROM donations WHERE payment_id = ? LIMIT 1");
    if ($dupStmt) {
        $dupStmt->bind_param("s", $payment_id);
        $dupStmt->execute();
        $dupStmt->store_result();
        if ($dupStmt->num_rows > 0) {
            $dupStmt->close();
            echo json_encode(['status' => 'success', 'payment_id' => $payment_id, 'duplicate' => true]);
            exit;
        }
        $dupStmt->close();
    }

    // Fetch authoritative order amount from Razorpay API (never trust client amount_inr alone)
    $amount = floatval($_POST['amount_inr'] ?? 0);
    $ch = curl_init('https://api.razorpay.com/v1/orders/' . urlencode($order_id));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_USERPWD        => "$rzp_key_id:$rzp_key_secret",
        CURLOPT_SSL_VERIFYPEER => $ssl_verify,
        CURLOPT_TIMEOUT        => 10,
    ]);
    $orderResp = curl_exec($ch);
    $orderCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($orderCode === 200) {
        $orderData = json_decode($orderResp, true);
        if (isset($orderData['amount']) && is_numeric($orderData['amount'])) {
            $amount = floatval($orderData['amount']) / 100.0;
        }
    }

    // Save donation record with prepared statement
    $name    = trim($_POST['name'] ?? '');
    $email   = trim($_POST['email'] ?? '');
    $phone   = trim($_POST['contact'] ?? '');
    $pan     = trim($_POST['pan'] ?? '');
    $city    = trim($_POST['city'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $pincode = trim($_POST['pincode'] ?? '');
    $country = trim($_POST['country'] ?? 'India');

    $insStmt = $con->prepare("
        INSERT INTO donations (name, email, mobile, pan, city, address, pincode, country, amount, payment_id, order_id, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
    ");
    if ($insStmt) {
        $insStmt->bind_param("ssssssssdss", $name, $email, $phone, $pan, $city, $address, $pincode, $country, $amount, $payment_id, $order_id);
        $insStmt->execute();
        $insStmt->close();
    }

    // ── Send Donor Thank-You Email ──────────────────────────────────────────
    $tplQ = mysqli_query($con, "SELECT * FROM email_templates WHERE template_key='donation_thanks' LIMIT 1");
    $tpl  = $tplQ ? mysqli_fetch_assoc($tplQ) : null;

    if ($tpl && !empty($settings['smtp_user']) && filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $placeholders = [
            '{{donor_name}}' => htmlspecialchars($name, ENT_QUOTES, 'UTF-8'),
            '{{amount}}'     => number_format($amount, 2),
            '{{payment_id}}' => htmlspecialchars($payment_id, ENT_QUOTES, 'UTF-8'),
            '{{date}}'       => date('d M Y'),
            '{{org_name}}'   => htmlspecialchars($settings['site_name'] ?? 'LKVM', ENT_QUOTES, 'UTF-8'),
            '{{org_email}}'  => htmlspecialchars($settings['email'] ?? '', ENT_QUOTES, 'UTF-8'),
        ];
        $msgSubject = str_replace(array_keys($placeholders), array_values($placeholders), $tpl['subject']);
        $msgBody    = str_replace(array_keys($placeholders), array_values($placeholders), $tpl['body']);
        send_smtp_email($email, $msgSubject, $msgBody, $settings);
    }

    // ── Notify Admin of Donation ────────────────────────────────────────────
    $tplAdminQ = mysqli_query($con, "SELECT * FROM email_templates WHERE template_key='donation_admin' LIMIT 1");
    $tplAdmin  = $tplAdminQ ? mysqli_fetch_assoc($tplAdminQ) : null;
    $adminEmail = !empty($CONTACT_EMAIL) ? $CONTACT_EMAIL : (!empty($settings['email']) ? $settings['email'] : 'info@lkvmbihar.in');

    if ($tplAdmin && !empty($settings['smtp_user']) && filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
        $adminPlaceholders = [
            '{{donor_name}}'   => htmlspecialchars($name, ENT_QUOTES, 'UTF-8'),
            '{{amount}}'       => number_format($amount, 2),
            '{{currency}}'     => 'INR',
            '{{payment_id}}'   => htmlspecialchars($payment_id, ENT_QUOTES, 'UTF-8'),
            '{{donor_email}}'  => htmlspecialchars($email, ENT_QUOTES, 'UTF-8'),
            '{{donor_mobile}}' => htmlspecialchars($phone, ENT_QUOTES, 'UTF-8'),
            '{{org_name}}'     => htmlspecialchars($settings['site_name'] ?? 'LKVM', ENT_QUOTES, 'UTF-8'),
        ];
        $aSub  = str_replace(array_keys($adminPlaceholders), array_values($adminPlaceholders), $tplAdmin['subject']);
        $aBody = str_replace(array_keys($adminPlaceholders), array_values($adminPlaceholders), $tplAdmin['body']);
        send_smtp_email($adminEmail, $aSub, $aBody, $settings);
    }

    echo json_encode(['status' => 'success', 'payment_id' => $payment_id]);
    exit;
}

echo json_encode(['status' => 'error', 'message' => 'Unknown action']);
