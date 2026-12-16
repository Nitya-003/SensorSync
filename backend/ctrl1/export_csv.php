<?php
require_once __DIR__ . '/../db_config.php';   // gives us $pdo

header('Content-Type: text/csv');
header('Content-Disposition: attachment; filename="sensor_data.csv"');

$out = fopen('php://output', 'w');

fputcsv($out, ['record_id', 'kit_id', 'sensor_id', 'sensor_instance_id',
               'temperature_C', 'temperature_K', 'humidity_percent', 'created_at']);

$stmt = $pdo->query("SELECT record_id, kit_id, sensor_id, sensor_instance_id,
                            temperature_k, humidity_percent, created_at
                     FROM data_main
                     ORDER BY created_at");

while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    fputcsv($out, [
        $row['record_id'],
        $row['kit_id'],
        $row['sensor_id'],
        $row['sensor_instance_id'],
        round($row['temperature_k'] - 273.15, 2),
        $row['temperature_k'],
        $row['humidity_percent'],
        $row['created_at'],
    ]);
}
fclose($out);
?>