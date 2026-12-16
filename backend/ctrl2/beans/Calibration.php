<?php
ini_set('display_errors', '0');
error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);

// ─── CORS Headers ──────────────────────────────────────────────────────────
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
header("Content-Type: application/json");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

register_shutdown_function(function () {
    $error = error_get_last();
    if ($error && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: application/json');
        }
        echo json_encode([
            'success' => false,
            'message' => 'Server error: ' . $error['message'],
            'file'    => $error['file'],
            'line'    => $error['line'],
        ]);
    }
});

// Unified SQLite PDO connection ($pdo) + sensorsync_uuid_v4()
require __DIR__ . '/../../db_config.php';

const CALIBRATION_FIELDS = [
    'sensor_id', 'sensor_type', 'performance_date', 'performance_location',
    'latitude', 'longitude', 'reference_standard', 'calibration_method',
    'standard_measurement_uncertainty', 'coverage_factor',
    'expanded_measurement_uncertainty', 'distribution', 'calibration_status'
];

const NUMERIC_FIELDS = [
    'latitude', 'longitude', 'standard_measurement_uncertainty',
    'coverage_factor', 'expanded_measurement_uncertainty'
];
const DATE_FIELDS = ['performance_date'];
const REQUIRED_FIELDS = ['sensor_id', 'performance_date'];
const CALIBRATION_STATUS_VALUES = ['Pending', 'Calibrated', 'Failed', 'Expired'];

function paramPlaceholders($fields) {
    return implode(', ', array_map(function ($f) {
        return ":$f";
    }, $fields));
}

function setClauseList($fields) {
    return implode(', ', array_map(function ($f) {
        return "$f = :$f";
    }, $fields));
}

function normalizeDisplaySensorType(?string $smType, ?string $sensorModel): ?string {
    $t = trim((string)$smType);
    if ($t !== '' && !ctype_digit($t)) {
        return $t;
    }
    $m = trim((string)$sensorModel);
    return $m !== '' ? $m : ($t !== '' ? $t : null);
}

/**
 * Resolves the EXACT sensor from sensor + sensor_metadata + system.
 */
function resolveSensor(PDO $pdo, string $sensorId): ?array {
    $stmt = $pdo->prepare("
        SELECT
            s.sensor_id,
            s.system_id,
            s.sensor_model,
            s.label,
            s.observed_property,
            sm.sensor_type AS raw_sensor_type,
            sm.manufacturer,
            sys.label AS system_label
        FROM sensor s
        LEFT JOIN sensor_metadata sm ON sm.sensor_id = s.sensor_id
        LEFT JOIN system sys ON sys.system_id = s.system_id
        WHERE s.sensor_id = :sensor_id
        LIMIT 1
    ");
    $stmt->execute([':sensor_id' => $sensorId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        return null;
    }
    $row['sensor_type'] = normalizeDisplaySensorType($row['raw_sensor_type'] ?? null, $row['sensor_model'] ?? null);
    unset($row['raw_sensor_type']);
    return $row;
}

// ─── Route: GET ?list_sensors=1 ─────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['list_sensors'])) {
    try {
        $stmt = $pdo->query("
            SELECT
                s.sensor_id,
                s.system_id,
                s.sensor_model,
                s.label,
                s.observed_property,
                sm.sensor_type AS raw_sensor_type,
                sm.manufacturer,
                sys.label AS system_label
            FROM sensor s
            LEFT JOIN sensor_metadata sm ON sm.sensor_id = s.sensor_id
            LEFT JOIN system sys ON sys.system_id = s.system_id
            ORDER BY sys.label ASC, s.sensor_model ASC
        ");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) {
            $r['sensor_type'] = normalizeDisplaySensorType($r['raw_sensor_type'] ?? null, $r['sensor_model'] ?? null);
            unset($r['raw_sensor_type']);
        }
        echo json_encode($rows);
    } catch (PDOException $e) {
        error_log('calibration list_sensors error: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Failed to fetch sensors.', 'detail' => $e->getMessage()]);
    }
    exit;
}

// ─── Route: GET ?format=dccs&calibration_id=... ─────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['format'] ?? '') === 'dccs') {
    $calId = $_GET['calibration_id'] ?? $_GET['id'] ?? null;
    if (!$calId) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Missing calibration_id for DCCS export.']);
        exit;
    }
    try {
        $stmt = $pdo->prepare("SELECT * FROM calibration WHERE calibration_id = :calibration_id LIMIT 1");
        $stmt->execute([':calibration_id' => (string)$calId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => "Calibration record {$calId} not found"]);
            exit;
        }

        $sensor = resolveSensor($pdo, $row['sensor_id']);
        if (!$sensor) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Sensor for this calibration record no longer exists.']);
            exit;
        }

        require_once __DIR__ . '/../../ctrl1/beans/rdf.php';
        $sensorArr = [
            'sensor_id'         => $sensor['sensor_id'],
            'system_id'         => $sensor['system_id'] ?? null,
            'sensor_Model'      => $sensor['sensor_model'] ?? null,
            'calibration_id'    => $row['calibration_id'] ?? null,
            'label'             => $sensor['label'] ?? null,
            'observed_property' => $sensor['observed_property'] ?? null,
        ];
        $dccsGraph = RDFGenerator::generateDCCS($sensorArr, $row);
        echo json_encode($dccsGraph, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    } catch (\Throwable $e) {
        error_log('calibration DCCS export error: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Failed to generate DCCS representation.', 'detail' => $e->getMessage()]);
    }
    exit;
}

// ─── Route: GET calibration records ─────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        $sensorIdParam = $_GET['sensor_id'] ?? null;

        $baseSelect = "
            SELECT
                c.*,
                s.sensor_model,
                s.label AS sensor_label,
                sys.label AS system_label
            FROM calibration c
            LEFT JOIN sensor s ON s.sensor_id = c.sensor_id
            LEFT JOIN system sys ON sys.system_id = s.system_id
        ";

        if ($sensorIdParam !== null && trim($sensorIdParam) !== '') {
            $sensorId = trim($sensorIdParam);
            $sensor = resolveSensor($pdo, $sensorId);
            if (!$sensor) {
                http_response_code(404);
                echo json_encode(['success' => false, 'message' => "Sensor {$sensorIdParam} not found"]);
                exit;
            }
            $stmt = $pdo->prepare($baseSelect . " WHERE c.sensor_id = :sensor_id ORDER BY c.performance_date DESC, c.calibration_id DESC");
            $stmt->execute([':sensor_id' => $sensorId]);
        } else {
            $stmt = $pdo->query($baseSelect . " ORDER BY c.performance_date DESC, c.calibration_id DESC");
        }
        echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
    } catch (PDOException $e) {
        error_log('calibration GET error: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Failed to fetch calibration records.', 'detail' => $e->getMessage()]);
    }
    exit;
}

// ─── Route: POST — add / edit / delete ──────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw  = file_get_contents('php://input');
    $data = json_decode($raw, true);

    if (!$data || !isset($data['type'])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid request body.']);
        exit;
    }

    $type = $data['type'];

    // ── ADD ─────────────────────────────────────────────────────────────────
    if ($type === 'add') {
        foreach (REQUIRED_FIELDS as $field) {
            if (empty(trim((string)($data[$field] ?? '')))) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => "Missing field: $field"]);
                exit;
            }
        }
        foreach (NUMERIC_FIELDS as $field) {
            if (isset($data[$field]) && $data[$field] !== '' && !is_numeric($data[$field])) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => "Field '$field' must be numeric."]);
                exit;
            }
        }
        foreach (DATE_FIELDS as $field) {
            if (!empty($data[$field]) && !strtotime($data[$field])) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => "Invalid $field."]);
                exit;
            }
        }
        if (!empty($data['calibration_status']) && !in_array($data['calibration_status'], CALIBRATION_STATUS_VALUES, true)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Invalid calibration_status. Must be one of: ' . implode(', ', CALIBRATION_STATUS_VALUES) . '.']);
            exit;
        }

        $sensorId = trim((string)$data['sensor_id']);
        $sensor = resolveSensor($pdo, $sensorId);
        if (!$sensor) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => "Sensor {$data['sensor_id']} not found"]);
            exit;
        }
        $data['sensor_id'] = $sensorId;
        if (empty($data['sensor_type'])) {
            $data['sensor_type'] = $sensor['sensor_type'] ?? $sensor['sensor_model'] ?? null;
        }
        if (empty($data['calibration_status'])) {
            $data['calibration_status'] = 'Pending';
        }

        try {
            $pdo->beginTransaction();

            $newId = sensorsync_uuid_v4();
            $nowIso = gmdate('Y-m-d\TH:i:s\Z');

            $cols = implode(', ', array_merge(['calibration_id'], CALIBRATION_FIELDS, ['created_at', 'updated_at']));
            $placeholders = paramPlaceholders(array_merge(['calibration_id'], CALIBRATION_FIELDS, ['created_at', 'updated_at']));
            $stmt = $pdo->prepare("INSERT INTO calibration ($cols) VALUES ($placeholders)");

            $params = [
                ':calibration_id' => $newId,
                ':created_at'     => $nowIso,
                ':updated_at'     => $nowIso,
            ];
            foreach (CALIBRATION_FIELDS as $field) {
                $val = $data[$field] ?? null;
                $params[":$field"] = ($val === '' ? null : $val);
            }
            $stmt->execute($params);

            $pdo->prepare("UPDATE sensor SET calibration_id = :calibration_id WHERE sensor_id = :sensor_id")
                ->execute([':calibration_id' => $newId, ':sensor_id' => $sensorId]);

            $pdo->commit();

            $rdf_url = null;
            try {
                require_once __DIR__ . '/../../ctrl1/beans/rdf.php';
                $sensorArr = [
                    'sensor_id'         => $sensorId,
                    'system_id'         => $sensor['system_id'] ?? null,
                    'sensor_Model'      => $sensor['sensor_model'] ?? null,
                    'calibration_id'    => $newId,
                    'label'             => $sensor['label'] ?? null,
                    'observed_property' => $sensor['observed_property'] ?? null,
                ];
                $calArr = $data;
                $calArr['calibration_id'] = $newId;
                $sensorMetaArr = !empty($sensor['sensor_model']) ? [
                    'sensor_Model' => $sensor['sensor_model'],
                    'sensor_id'    => $sensorId,
                    'sensor_type'  => $sensor['sensor_type'] ?? null,
                    'manufacturer' => $sensor['manufacturer'] ?? null,
                ] : null;

                [, $rdf_url] = RDFGenerator::generateCalibration($sensorArr, $calArr, $sensorMetaArr);
            } catch (\Throwable $rdfError) {
                error_log('calibration RDF generation error: ' . $rdfError->getMessage());
            }

            echo json_encode([
                'success' => true,
                'message' => 'Calibration record added successfully.',
                'calibration_id' => $newId,
                'sensor_id' => $sensorId,
                'rdf_url' => $rdf_url
            ]);
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('calibration add error: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Failed to add calibration record.', 'detail' => $e->getMessage()]);
        }
        exit;
    }

    // ── EDIT ────────────────────────────────────────────────────────────────
    if ($type === 'edit') {
        $calibrationId = $data['calibration_id'] ?? $data['id'] ?? null;
        if (empty($calibrationId)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Missing calibration_id for edit.']);
            exit;
        }
        foreach (REQUIRED_FIELDS as $field) {
            if (empty(trim((string)($data[$field] ?? '')))) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => "Missing field: $field"]);
                exit;
            }
        }
        foreach (NUMERIC_FIELDS as $field) {
            if (isset($data[$field]) && $data[$field] !== '' && !is_numeric($data[$field])) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => "Field '$field' must be numeric."]);
                exit;
            }
        }
        foreach (DATE_FIELDS as $field) {
            if (!empty($data[$field]) && !strtotime($data[$field])) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => "Invalid $field."]);
                exit;
            }
        }
        if (!empty($data['calibration_status']) && !in_array($data['calibration_status'], CALIBRATION_STATUS_VALUES, true)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Invalid calibration_status. Must be one of: ' . implode(', ', CALIBRATION_STATUS_VALUES) . '.']);
            exit;
        }

        $sensorId = trim((string)$data['sensor_id']);
        $sensor = resolveSensor($pdo, $sensorId);
        if (!$sensor) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => "Sensor {$data['sensor_id']} not found"]);
            exit;
        }
        $data['sensor_id'] = $sensorId;
        if (empty($data['sensor_type'])) {
            $data['sensor_type'] = $sensor['sensor_type'] ?? $sensor['sensor_model'] ?? null;
        }

        try {
            $setClauses = setClauseList(array_merge(CALIBRATION_FIELDS, ['updated_at']));
            $stmt = $pdo->prepare("UPDATE calibration SET $setClauses WHERE calibration_id = :calibration_id");

            $params = [
                ':calibration_id' => (string)$calibrationId,
                ':updated_at'     => gmdate('Y-m-d\TH:i:s\Z'),
            ];
            foreach (CALIBRATION_FIELDS as $field) {
                $val = $data[$field] ?? null;
                $params[":$field"] = ($val === '' ? null : $val);
            }
            $stmt->execute($params);

            if ($stmt->rowCount() === 0) {
                http_response_code(404);
                echo json_encode(['success' => false, 'message' => "Calibration record {$calibrationId} not found."]);
                exit;
            }

            echo json_encode(['success' => true, 'message' => 'Calibration record updated successfully.']);
        } catch (PDOException $e) {
            error_log('calibration edit error: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Failed to update calibration record.', 'detail' => $e->getMessage()]);
        }
        exit;
    }

    // ── DELETE ───────────────────────────────────────────────────────────────
    if ($type === 'delete') {
        $calibrationId = $data['calibration_id'] ?? $data['id'] ?? null;
        if (empty($calibrationId)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Missing calibration_id for delete.']);
            exit;
        }
        try {
            $pdo->beginTransaction();

            $pdo->prepare("UPDATE sensor SET calibration_id = NULL WHERE calibration_id = :calibration_id")
                ->execute([':calibration_id' => (string)$calibrationId]);

            $stmt = $pdo->prepare("DELETE FROM calibration WHERE calibration_id = :calibration_id");
            $stmt->execute([':calibration_id' => (string)$calibrationId]);

            $pdo->commit();
            echo json_encode(['success' => true, 'message' => 'Calibration record deleted successfully.']);
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('calibration delete error: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Failed to delete calibration record.', 'detail' => $e->getMessage()]);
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
