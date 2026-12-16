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
$id = $data['id'] ?? null;

if (!$id) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Missing user ID']);
    exit;
}

try {
    $now = gmdate('Y-m-d\TH:i:s\Z');
    $stmt = $pdo->prepare("
        UPDATE users
        SET full_name = :full_name, email = :email, role = :role, updated_at = :updated_at
        WHERE id = :id
    ");
    $stmt->execute([
        ':full_name'  => trim($data['full_name'] ?? ''),
        ':email'      => trim($data['email'] ?? ''),
        ':role'       => strtolower(trim($data['role'] ?? 'user')),
        ':updated_at' => $now,
        ':id'         => $id,
    ]);

    $rowStmt = $pdo->prepare("SELECT id, email, full_name, role FROM users WHERE id = :id");
    $rowStmt->execute([':id' => $id]);
    echo json_encode($rowStmt->fetchAll(PDO::FETCH_ASSOC));
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
?>
