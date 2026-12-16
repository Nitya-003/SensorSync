<?php
// getSensorAnalysis.php — PostgreSQL version
// Frontend calls:  getSensorAnalysis.php?sensor_id=4&date=2026-06-24
// Returns a stats object: minTemp/maxTemp/avgTemp (in CELSIUS), humidity stats,
// rate-of-change, variance, and recordCount.
// data_main stores temperature in KELVIN (temperature_k); we convert to Celsius here.

header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
header('Content-Type: application/json; charset=utf-8');

function calculateRateOfChange($values, $timestamps) {
    if (count($values) < 2) return null;
    $totalChange = abs($values[count($values) - 1] - $values[0]);
    $totalTime = ($timestamps[count($timestamps) - 1] - $timestamps[0]) / 3600; // hours
    if ($totalTime == 0) return null;
    return round($totalChange / $totalTime, 2);
}

function calculateVariance($values) {
    if (empty($values)) return null;
    $mean = array_sum($values) / count($values);
    $sq = array_map(function($v) use ($mean) { return pow($v - $mean, 2); }, $values);
    return round(array_sum($sq) / count($values), 2);
}

try {
    // Shared PostgreSQL connection ($pdo). File is in backend/ctrl2/beans/.
    require_once __DIR__ . '/../../db_config.php';

    // sensor_id is the integer 1-4 from the dropdown.
    $sensorIdInt = isset($_GET['sensor_id']) ? trim($_GET['sensor_id']) : null;
    $date        = isset($_GET['date']) ? $_GET['date'] : null;

    if ($sensorIdInt === null || $sensorIdInt === '' || !$date) {
        http_response_code(400);
        echo json_encode(["success" => false, "message" => "Missing required parameters: sensor_id and date"]);
        exit;
    }

    $emptyResult = [
        "minTemp" => null, "maxTemp" => null, "avgTemp" => null,
        "minHumidity" => null, "maxHumidity" => null, "avgHumidity" => null,
        "rateOfChangeTemp" => null, "varianceTemp" => null,
        "rateOfChangeHumidity" => null, "varianceHumidity" => null,
        "recordCount" => 0
    ];

    // 1) Resolve sensor UUID from the integer id.
    $metaStmt = $pdo->prepare(
        "SELECT sensor_id FROM sensor_metadata WHERE sensor_type = :stype LIMIT 1"
    );
    $metaStmt->execute([':stype' => $sensorIdInt]);
    $meta = $metaStmt->fetch(PDO::FETCH_ASSOC);

    if (!$meta) { echo json_encode($emptyResult); exit; }
    $sensorUuid = $meta['sensor_id'];

    // 2) Pull all rows for that sensor on that date (full day).
    $dayEnd = date('Y-m-d', strtotime($date . ' +1 day'));
    $rowStmt = $pdo->prepare(
        "SELECT temperature_k, humidity_percent, created_at
         FROM data_main
         WHERE sensor_id = :suuid
           AND created_at >= :start
           AND created_at <  :endx
         ORDER BY created_at ASC"
    );
    $rowStmt->execute([':suuid' => $sensorUuid, ':start' => $date, ':endx' => $dayEnd]);
    $rows = $rowStmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($rows)) { echo json_encode($emptyResult); exit; }

    // 3) Build value arrays — convert Kelvin → Celsius for temperature.
    $temps = []; $hums = []; $times = [];
    foreach ($rows as $r) {
        if ($r['temperature_k'] !== null)    $temps[] = floatval($r['temperature_k']) - 273.15;
        if ($r['humidity_percent'] !== null) $hums[]  = floatval($r['humidity_percent']);
        if ($r['created_at'] !== null)       $times[] = strtotime($r['created_at']);
    }

    echo json_encode([
        "minTemp" => !empty($temps) ? round(min($temps), 2) : null,
        "maxTemp" => !empty($temps) ? round(max($temps), 2) : null,
        "avgTemp" => !empty($temps) ? round(array_sum($temps) / count($temps), 2) : null,
        "minHumidity" => !empty($hums) ? round(min($hums), 2) : null,
        "maxHumidity" => !empty($hums) ? round(max($hums), 2) : null,
        "avgHumidity" => !empty($hums) ? round(array_sum($hums) / count($hums), 2) : null,
        "rateOfChangeTemp" => calculateRateOfChange($temps, $times),
        "varianceTemp" => calculateVariance($temps),
        "rateOfChangeHumidity" => calculateRateOfChange($hums, $times),
        "varianceHumidity" => calculateVariance($hums),
        "recordCount" => count($rows)
    ]);

} catch (Throwable $e) {
    http_response_code(200);
    echo json_encode(["success" => false, "message" => "Server error", "error" => $e->getMessage()]);
}
?>