<?php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

try {
    require_once __DIR__ . '/../../db_config.php';

    $stmt = $pdo->query("
        SELECT
            sm.sensor_type AS id,
            dm.sensor_latitude,
            dm.sensor_longitude,
            dm.created_at AS receiving_date,
            COALESCE(LOWER(sm.calibration_status), 'active') AS raw_status
        FROM sensor_metadata sm
        LEFT JOIN data_main dm ON dm.id = (
            SELECT d2.id
            FROM data_main d2
            WHERE d2.sensor_id = sm.sensor_id
            ORDER BY d2.created_at DESC, d2.id DESC
            LIMIT 1
        )
        WHERE dm.sensor_latitude IS NOT NULL AND dm.sensor_longitude IS NOT NULL
        ORDER BY CAST(sm.sensor_type AS INTEGER) ASC
    ");
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $out = array_map(function ($r) {
        $status = 'active';
        if ($r['raw_status'] === 'pending') $status = 'warning';
        elseif ($r['raw_status'] === 'failed' || $r['raw_status'] === 'expired') $status = 'inactive';

        return [
            'id' => is_numeric($r['id']) ? (int)$r['id'] : $r['id'],
            'sensor_latitude' => $r['sensor_latitude'],
            'sensor_longitude' => $r['sensor_longitude'],
            'receiving_date' => $r['receiving_date'],
            'status' => $status,
        ];
    }, $rows);

    echo json_encode($out);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Failed to fetch sensor locations: ' . $e->getMessage()]);
}
?>
