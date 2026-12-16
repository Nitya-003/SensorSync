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

if (!isset($input['id'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'User ID is required.']);
    exit();
}

$id = $input['id'];
$min_temp     = is_numeric($input['min_temp'] ?? null)     ? (float)$input['min_temp']     : null;
$max_temp     = is_numeric($input['max_temp'] ?? null)     ? (float)$input['max_temp']     : null;
$min_humidity = is_numeric($input['min_humidity'] ?? null) ? (float)$input['min_humidity'] : null;
$max_humidity = is_numeric($input['max_humidity'] ?? null) ? (float)$input['max_humidity'] : null;

if ($min_temp !== null && $max_temp !== null && $min_temp >= $max_temp) {
    echo json_encode(['success' => false, 'message' => 'Min temp must be less than max temp.']);
    exit();
}

if ($min_humidity !== null && $max_humidity !== null && $min_humidity >= $max_humidity) {
    echo json_encode(['success' => false, 'message' => 'Min humidity must be less than max humidity.']);
    exit();
}

try {
    $stmt = $pdo->prepare("
        UPDATE users
        SET min_temp = :min_temp, max_temp = :max_temp,
            min_humidity = :min_humidity, max_humidity = :max_humidity,
            updated_at = :updated_at
        WHERE id = :id
    ");
    $stmt->execute([
        ':min_temp'     => $min_temp,
        ':max_temp'     => $max_temp,
        ':min_humidity' => $min_humidity,
        ':max_humidity' => $max_humidity,
        ':updated_at'   => gmdate('Y-m-d\TH:i:s\Z'),
        ':id'           => $id,
    ]);

    echo json_encode(['success' => true, 'message' => 'Thresholds updated successfully.']);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to update thresholds.', 'detail' => $e->getMessage()]);
}
?>
