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

if (!isset($input['id']) || !isset($input['email']) || !isset($input['full_name'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'User ID, email and name are required.']);
    exit();
}

$id        = $input['id'];
$email     = trim($input['email']);
$full_name = trim($input['full_name']);
$role      = isset($input['role']) && trim($input['role']) !== '' ? strtolower(trim($input['role'])) : null;

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['success' => false, 'message' => 'Invalid email address.']);
    exit();
}

try {
    $now = gmdate('Y-m-d\TH:i:s\Z');
    if ($role !== null) {
        $stmt = $pdo->prepare("
            UPDATE users
            SET email = :email, full_name = :full_name, role = :role, updated_at = :updated_at
            WHERE id = :id
        ");
        $stmt->execute([
            ':email'      => $email,
            ':full_name'  => $full_name,
            ':role'       => $role,
            ':updated_at' => $now,
            ':id'         => $id,
        ]);
    } else {
        $stmt = $pdo->prepare("
            UPDATE users
            SET email = :email, full_name = :full_name, updated_at = :updated_at
            WHERE id = :id
        ");
        $stmt->execute([
            ':email'      => $email,
            ':full_name'  => $full_name,
            ':updated_at' => $now,
            ':id'         => $id,
        ]);
    }

    echo json_encode(['success' => true, 'message' => 'Profile updated successfully.']);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to update profile.', 'detail' => $e->getMessage()]);
}
?>
