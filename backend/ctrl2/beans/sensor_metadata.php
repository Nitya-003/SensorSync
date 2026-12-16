<?php
$allowed_origins = [
    'http://localhost:5173',
    'http://localhost:5174',
    'http://127.0.0.1:5173',
    'https://lostdevs.io'
];
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if (in_array($origin, $allowed_origins)) {
    header("Access-Control-Allow-Origin: $origin");
    header("Access-Control-Allow-Credentials: true");
} else {
    header("Access-Control-Allow-Origin: *");
}
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
header("Content-Type: application/json; charset=utf-8");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

require_once __DIR__ . '/../../db_config.php';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        $stmt = $pdo->query("SELECT * FROM sensor_metadata ORDER BY id ASC");
        echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Failed to load sensors.', 'detail' => $e->getMessage()]);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw  = file_get_contents('php://input');
    $data = json_decode($raw, true);

    if (!$data || !isset($data['type'])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid request body.']);
        exit;
    }

    $type = $data['type'];

    if ($type === 'add') {
        $required = ['sensor_name', 'sensor_type', 'manufacturer', 'sampling_rate',
                     'accuracy', 'resolution', 'interface_type', 'power', 'voltage'];
        foreach ($required as $field) {
            if (empty(trim((string)($data[$field] ?? '')))) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => "Missing field: $field"]);
                exit;
            }
        }

        try {
            $pdo->beginTransaction();
            $sensorUuid = sensorsync_uuid_v4();
            $now = gmdate('Y-m-d\TH:i:s\Z');
            $sensorName = trim($data['sensor_name']);

            $stmt = $pdo->prepare("
                INSERT INTO sensor_metadata (
                    sensor_id, sensor_name, sensor_type, sensor_model, manufacturer,
                    sampling_rate, accuracy, resolution, interface_type, power, voltage,
                    calibration_status, platform, created_at, updated_at
                ) VALUES (
                    :sensor_id, :sensor_name, :sensor_type, :sensor_model, :manufacturer,
                    :sampling_rate, :accuracy, :resolution, :interface_type, :power, :voltage,
                    'Pending', 'ESP32', :created_at, :updated_at
                )
            ");
            $stmt->execute([
                ':sensor_id'      => $sensorUuid,
                ':sensor_name'    => $sensorName,
                ':sensor_type'    => trim($data['sensor_type']),
                ':sensor_model'   => $sensorName,
                ':manufacturer'   => trim($data['manufacturer']),
                ':sampling_rate'  => trim($data['sampling_rate']),
                ':accuracy'       => trim($data['accuracy']),
                ':resolution'     => trim($data['resolution']),
                ':interface_type' => trim($data['interface_type']),
                ':power'          => trim($data['power']),
                ':voltage'        => trim($data['voltage']),
                ':created_at'     => $now,
                ':updated_at'     => $now,
            ]);

            $pdo->prepare("
                INSERT INTO sensor (sensor_id, system_id, sensor_model, label, observed_property)
                VALUES (:sensor_id, 'SYS-NPL-01', :model, :label, 'Temperature, Relative Humidity')
            ")->execute([
                ':sensor_id' => $sensorUuid,
                ':model'     => $sensorName,
                ':label'     => $sensorName,
            ]);

            $pdo->commit();
            echo json_encode(['success' => true, 'message' => 'Sensor added successfully.', 'sensor_id' => $sensorUuid]);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Failed to add sensor.', 'detail' => $e->getMessage()]);
        }
        exit;
    }

    if ($type === 'edit') {
        if (empty($data['id'])) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Missing sensor ID for edit.']);
            exit;
        }
        $id = intval($data['id']);
        try {
            $stmt = $pdo->prepare("
                UPDATE sensor_metadata SET
                    sensor_name = :sensor_name,
                    sensor_type = :sensor_type,
                    manufacturer = :manufacturer,
                    sampling_rate = :sampling_rate,
                    accuracy = :accuracy,
                    resolution = :resolution,
                    interface_type = :interface_type,
                    power = :power,
                    voltage = :voltage,
                    updated_at = :updated_at
                WHERE id = :id
            ");
            $stmt->execute([
                ':sensor_name'    => trim($data['sensor_name'] ?? ''),
                ':sensor_type'    => trim($data['sensor_type'] ?? ''),
                ':manufacturer'   => trim($data['manufacturer'] ?? ''),
                ':sampling_rate'  => trim($data['sampling_rate'] ?? ''),
                ':accuracy'       => trim($data['accuracy'] ?? ''),
                ':resolution'     => trim($data['resolution'] ?? ''),
                ':interface_type' => trim($data['interface_type'] ?? ''),
                ':power'          => trim($data['power'] ?? ''),
                ':voltage'        => trim($data['voltage'] ?? ''),
                ':updated_at'     => gmdate('Y-m-d\TH:i:s\Z'),
                ':id'             => $id,
            ]);
            echo json_encode(['success' => true, 'message' => 'Sensor updated successfully.']);
        } catch (Throwable $e) {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Failed to update sensor.', 'detail' => $e->getMessage()]);
        }
        exit;
    }

    if ($type === 'delete') {
        if (empty($data['id'])) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Missing sensor ID for delete.']);
            exit;
        }
        $id = intval($data['id']);
        try {
            $rowStmt = $pdo->prepare("SELECT sensor_id FROM sensor_metadata WHERE id = :id");
            $rowStmt->execute([':id' => $id]);
            $row = $rowStmt->fetch(PDO::FETCH_ASSOC);

            $pdo->prepare("DELETE FROM sensor_metadata WHERE id = :id")->execute([':id' => $id]);
            if ($row && !empty($row['sensor_id'])) {
                $pdo->prepare("DELETE FROM sensor WHERE sensor_id = :sid")->execute([':sid' => $row['sensor_id']]);
            }
            echo json_encode(['success' => true, 'message' => 'Sensor deleted successfully.']);
        } catch (Throwable $e) {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Failed to delete sensor.', 'detail' => $e->getMessage()]);
        }
        exit;
    }

    http_response_code(400);
    echo json_encode(['success' => false, 'message' => "Unknown type: $type"]);
    exit;
}

http_response_code(405);
echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
?>
