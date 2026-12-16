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

$data = json_decode(file_get_contents("php://input"), true);
$full_name = trim($data['full_name'] ?? '');
$email = trim($data['email'] ?? '');
$role = strtolower(trim($data['role'] ?? 'user'));
if ($role === '') $role = 'user';

if (!$email || !$full_name) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Missing required fields']);
    exit;
}

try {
    $check = $pdo->prepare("SELECT id FROM users WHERE LOWER(email) = LOWER(:email) LIMIT 1");
    $check->execute([':email' => $email]);
    if ($check->fetch()) {
        http_response_code(409);
        echo json_encode(['success' => false, 'error' => 'Email already exists']);
        exit;
    }

    $password_plain = bin2hex(random_bytes(5));
    $password_hash = password_hash($password_plain, PASSWORD_BCRYPT);
    $now = gmdate('Y-m-d\TH:i:s\Z');

    $stmt = $pdo->prepare("
        INSERT INTO users (full_name, email, role, password_hash, created_at, updated_at, is_active, login_attempts)
        VALUES (:full_name, :email, :role, :password_hash, :created_at, :updated_at, 1, 0)
    ");
    $stmt->execute([
        ':full_name'     => $full_name,
        ':email'         => $email,
        ':role'          => $role,
        ':password_hash' => $password_hash,
        ':created_at'    => $now,
        ':updated_at'    => $now,
    ]);

    $subject = "Your SensorSync Account Credentials";
    $message = "Hello $full_name,\n\nLogin Email: $email\nPassword: $password_plain\n";
    @mail($email, $subject, $message, "From: no-reply@lostdevs.io\r\n");

    echo json_encode([
        'success' => true,
        'id' => $pdo->lastInsertId(),
        'email' => $email,
        'password' => $password_plain
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Failed to create user: ' . $e->getMessage()]);
}
?>
