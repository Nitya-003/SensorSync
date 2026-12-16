<?php
// fetch_history_all.php — PostgreSQL version (returns CELSIUS)
// Frontend calls:  fetch_history_all.php?sensor_id=4&start=2026-06-24&end=2026-06-24
// Returns: { success, sensor_id, start_date, end_date, count, parsed: [ {time, temperature, humidity} ] }
// NOTE: temperature is converted Kelvin -> Celsius here, so the table, graph, and Excel all show Celsius.

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Content-Type: application/json; charset=utf-8');

function sendError($code, $message, $details = null) {
    http_response_code($code);
    $r = ["success" => false, "message" => $message];
    if ($details !== null) $r["error"] = $details;
    echo json_encode($r);
    exit;
}

try {
    // Shared PostgreSQL connection ($pdo). File is in backend/ctrl2/beans/.
    require_once __DIR__ . '/../../db_config.php';

    // ---- Validate input ----
    if (!isset($_GET['sensor_id']) || !isset($_GET['start']) || !isset($_GET['end'])) {
        sendError(400, "Missing required parameters: sensor_id, start, end");
    }

    // sensor_id from the dropdown is the integer 1-4 (maps to sensor_metadata.sensor_type).
    $sensorIdInt = preg_replace('/[^\w\-]/', '', $_GET['sensor_id']);
    $startDate   = $_GET['start'];
    $endDate     = $_GET['end'];

    if (!strtotime($startDate) || !strtotime($endDate)) {
        sendError(400, "Invalid date format. Use YYYY-MM-DD");
    }

    // End date is inclusive of the whole day → make the upper bound the next day (exclusive).
    $endExclusive = date('Y-m-d', strtotime($endDate . ' +1 day'));

    // ---- 1) Resolve the sensor UUID from the integer id ----
    $metaStmt = $pdo->prepare(
        "SELECT sensor_id, sensor_name FROM sensor_metadata WHERE sensor_type = :stype LIMIT 1"
    );
    $metaStmt->execute([':stype' => $sensorIdInt]);
    $meta = $metaStmt->fetch(PDO::FETCH_ASSOC);

    if (!$meta) {
        // No such sensor type — return empty but valid response.
        echo json_encode([
            "success" => true, "sensor_id" => $sensorIdInt,
            "start_date" => $startDate, "end_date" => $endDate,
            "count" => 0, "parsed" => []
        ]);
        exit;
    }
    $sensorUuid = $meta['sensor_id'];

    // ---- 2) Pull all readings in the date range, oldest first ----
    $rowStmt = $pdo->prepare(
        "SELECT temperature_k, humidity_percent, created_at
         FROM data_main
         WHERE sensor_id = :suuid
           AND created_at >= :start
           AND created_at <  :endx
         ORDER BY created_at ASC"
    );
    $rowStmt->execute([
        ':suuid' => $sensorUuid,
        ':start' => $startDate,
        ':endx'  => $endExclusive,
    ]);
    $rows = $rowStmt->fetchAll(PDO::FETCH_ASSOC);

    // ---- 3) Shape exactly as the frontend expects, converting Kelvin -> Celsius ----
    // time = "YYYY-MM-DD HH:MM:SS", temperature in CELSIUS, humidity in %.
    $parsed = array_map(function($r) {
        // created_at may include timezone/offset; normalise to "Y-m-d H:i:s".
        $t = $r['created_at'];
        $ts = strtotime($t);
        $timeStr = $ts ? date('Y-m-d H:i:s', $ts) : $t;

        // Convert Kelvin -> Celsius here, so every consumer (table, graph, Excel) gets Celsius.
        $kelvin  = $r['temperature_k'] !== null ? floatval($r['temperature_k']) : null;
        $celsius = $kelvin === null ? 0 : round($kelvin - 273.15, 2);

        return [
            "time"        => $timeStr,
            "temperature" => $celsius,   // now in Celsius
            "humidity"    => $r['humidity_percent'] !== null ? floatval($r['humidity_percent']) : 0,
        ];
    }, $rows);

    echo json_encode([
        "success"    => true,
        "sensor_id"  => $sensorIdInt,
        "start_date" => $startDate,
        "end_date"   => $endDate,
        "count"      => count($parsed),
        "parsed"     => $parsed
    ]);

} catch (Throwable $e) {
    sendError(500, "Server error", $e->getMessage());
}
?>