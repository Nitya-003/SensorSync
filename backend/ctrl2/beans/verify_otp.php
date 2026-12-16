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

if (!isset($input['id']) || !isset($input['otp']) || !isset($input['email'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'User ID, OTP and email are required.']);
    exit();
}

$id  = $input['id'];
$otp = trim($input['otp']);

try {
    $stmt = $pdo->prepare("SELECT otp_code, otp_expiry FROM users WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => $id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    $now = gmdate('Y-m-d\TH:i:s\Z');
    if ($user && !empty($user['otp_code']) && hash_equals($user['otp_code'], $otp) && $user['otp_expiry'] >= $now) {
        $pdo->prepare("UPDATE users SET otp_code = NULL, otp_expiry = NULL WHERE id = :id")->execute([':id' => $id]);
        echo json_encode(['success' => true, 'message' => 'OTP verified successfully.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Invalid or expired OTP.']);
    }
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'OTP verification failed.', 'detail' => $e->getMessage()]);
}
?>
