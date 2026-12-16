<?php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

require_once __DIR__ . '/../../db_config.php';

$input = json_decode(file_get_contents('php://input'), true);

if (!isset($input['id']) || !isset($input['email'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'User ID and email are required.']);
    exit();
}

$id    = $input['id'];
$email = trim($input['email']);

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['success' => false, 'message' => 'Invalid email address.']);
    exit();
}

try {
    $otp = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $expiry = gmdate('Y-m-d\TH:i:s\Z', time() + 600);

    $stmt = $pdo->prepare("UPDATE users SET otp_code = :otp, otp_expiry = :expiry WHERE id = :id");
    $stmt->execute([':otp' => $otp, ':expiry' => $expiry, ':id' => $id]);

    @mail($email, "SensorSync Verification Code", "Your OTP is: $otp", "From: no-reply@lostdevs.io\r\n");

    echo json_encode([
        'success' => true,
        'message' => 'OTP sent successfully.',
        'demo_otp' => $otp
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to send OTP.', 'detail' => $e->getMessage()]);
}
?>
