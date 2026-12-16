<?php
// rtdbms.php — SQLite version
// Returns the latest reading for a sensor from data_main.
// Frontend calls: rtdbms.php?type=BME280&sensor_id=4

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Content-Type: application/json; charset=utf-8');

const FRESH_WINDOW_MINUTES = 10;

try {
    require_once __DIR__ . '/../../db_config.php';

    $sensorIdInt = isset($_GET['sensor_id']) ? trim($_GET['sensor_id']) : null;
    $typeStr     = isset($_GET['type'])      ? trim($_GET['type'])      : null;

    if (($sensorIdInt === null || $sensorIdInt === '') && ($typeStr === null || $typeStr === '')) {
        echo json_encode(["success" => false, "message" => "Missing 'sensor_id' or 'type' parameter."]);
        exit;
    }

    if ($sensorIdInt !== null && $sensorIdInt !== '') {
        $metaStmt = $pdo->prepare(
            "SELECT sensor_id, sensor_name, sensor_type
             FROM sensor_metadata
             WHERE sensor_type = :stype
             LIMIT 1"
        );
        $metaStmt->execute([':stype' => $sensorIdInt]);
    } else {
        $metaStmt = $pdo->prepare(
            "SELECT sensor_id, sensor_name, sensor_type
             FROM sensor_metadata
             WHERE LOWER(sensor_name) = LOWER(:sname)
             LIMIT 1"
        );
        $metaStmt->execute([':sname' => $typeStr]);
    }

    $meta = $metaStmt->fetch(PDO::FETCH_ASSOC);

    if (!$meta) {
        echo json_encode([
            "success" => false,
            "message" => "No sensor_metadata row for sensor_id/type."
        ]);
        exit;
    }

    $sensorUuid = $meta['sensor_id'];
    $sensorName = $meta['sensor_name'];

    $cutoff = date('Y-m-d H:i:s', time() - (FRESH_WINDOW_MINUTES * 60));

    $rowStmt = $pdo->prepare(
        "SELECT temperature_k, humidity_percent, created_at
         FROM data_main
         WHERE sensor_id = :suuid
           AND created_at >= :cutoff
         ORDER BY created_at DESC, id DESC
         LIMIT 1"
    );
    $rowStmt->execute([
        ':suuid'  => $sensorUuid,
        ':cutoff' => $cutoff,
    ]);
    $row = $rowStmt->fetch(PDO::FETCH_ASSOC);

    // Fallback to latest stored reading if no live hardware packet arrived in the last 10 minutes
    // so dashboard/real-time views still display sensor telemetry cleanly.
    $isFallback = false;
    if (!$row) {
        $latestStmt = $pdo->prepare(
            "SELECT temperature_k, humidity_percent, created_at
             FROM data_main
             WHERE sensor_id = :suuid
             ORDER BY created_at DESC, id DESC
             LIMIT 1"
        );
        $latestStmt->execute([':suuid' => $sensorUuid]);
        $row = $latestStmt->fetch(PDO::FETCH_ASSOC);
        $isFallback = true;
    }

    if (!$row) {
        echo json_encode([
            "success" => false,
            "offline" => true,
            "message" => "No data available for $sensorName."
        ]);
        exit;
    }

    $tempK = $row['temperature_k'] !== null ? floatval($row['temperature_k']) : null;
    $tempC = $tempK === null ? null : round($tempK - 273.15, 2);
    $hum   = $row['humidity_percent'] !== null ? floatval($row['humidity_percent']) : null;

    echo json_encode([
        "success"        => true,
        "sensor_type"    => $sensorName,
        "temperature_K"  => $tempK,
        "temperature_C"  => $tempC,
        "humidity"       => $hum,
        "receiving_date" => $row['created_at'],
        "cached"         => $isFallback,
    ]);

} catch (Throwable $e) {
    http_response_code(200);
    echo json_encode([
        "success" => false,
        "message" => "Server error",
        "error"   => $e->getMessage()
    ]);
}
?>
