<?php

// Log all requests
error_log("REQUEST from: " . ($_SERVER['HTTP_USER_AGENT'] ?? 'UNKNOWN'));
error_log("REQUEST URI: " . $_SERVER['REQUEST_URI']);
error_log("REQUEST METHOD: " . $_SERVER['REQUEST_METHOD']);

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
// Updated to hide the EasyRdf deprecation warnings
error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);


require_once __DIR__ . '/config.php';
require_once __DIR__ . '/../db_config.php';
require_once __DIR__ . '/beans/errorhandler.php';
require_once __DIR__ . '/beans/authenticator.php';
require_once __DIR__ . '/beans/validator.php';
require_once __DIR__ . '/beans/sensor.php';
require_once __DIR__ . '/beans/noiselogic.php';
require_once __DIR__ . '/beans/rdf.php';

// 1. Security checks
Authenticator::enforceHTTPS();
Authenticator::checkSecret($_POST['secret_key'] ?? '');
Authenticator::checkpayload($_POST ?? '');

// 2. Validate and sanitize
$required_fields = ["kit_id", "sensor_id", "sensor_instance_id", "Temperature(K)", "humidity(%)"];
Validator::validateFields($_POST, $required_fields);
$data = Validator::sanitize($_POST);

$kit_name         = $data['kit_id'];               // device chip ID, e.g. "ESP_5C1F82"
$sensor_type_int  = $data['sensor_id'];            // integer type id from firmware, e.g. 4
$local_idx        = $data['sensor_instance_id'];   // per-type instance index, e.g. 0
$temperature_k    = floatval($data['Temperature(K)']);
$humidity_percent = floatval($data['humidity(%)']);

// 3. RESOLVE / AUTO-REGISTER THE KIT (by board_uid, with deployment fallback)
try {
    // 3a. Find the kit by its hardware chip ID (board_uid).
    //     Fall back to the legacy `deployment` column so older boards still work.
    $kit_stmt = $pdo->prepare("
        SELECT kit_id
        FROM kit
        WHERE board_uid = :uid
           OR deployment = :uid
        LIMIT 1
    ");
    $kit_stmt->execute([':uid' => $kit_name]);
    $kit_row = $kit_stmt->fetch(PDO::FETCH_ASSOC);

    if ($kit_row) {
        $target_kit_uuid = $kit_row['kit_id'];

        // Backfill board_uid if this kit was matched only via the legacy column.
        $pdo->prepare("UPDATE kit SET board_uid = :uid WHERE kit_id = :kid AND board_uid IS NULL")
            ->execute([':uid' => $kit_name, ':kid' => $target_kit_uuid]);
    } else {
        // 3b. New board: auto-register a kit row keyed on its chip ID.
        $ins_kit = $pdo->prepare("
            INSERT INTO kit (kit_id, board_uid, deployment, date)
            VALUES (gen_random_uuid(), :uid, :dep, CURRENT_DATE)
            RETURNING kit_id
        ");
        $ins_kit->execute([':uid' => $kit_name, ':dep' => $kit_name]);
        $target_kit_uuid = $ins_kit->fetchColumn();
        error_log("Auto-registered new kit for board_uid: $kit_name -> $target_kit_uuid");
    }
} catch (Exception $e) {
    error_log("Kit resolve/register error: " . $e->getMessage());
    Authenticator::send_response(500, ["success" => false, "message" => "Kit registration failed."]);
    exit;
}

// 4. RESOLVE / AUTO-REGISTER THE SENSOR INSTANCE
//    Maps the firmware's (sensor_id integer, sensor_instance_id index) to the
//    UUID-based sensor_metadata + kit_sensors rows this kit expects.
try {
    // 4a. Find the sensor_metadata row for this firmware sensor type.
    //     The firmware sends an integer (e.g. 4 = BME280). We match it against
    //     sensor_metadata.sensor_type. Adjust the column if yours differs.
    $meta_stmt = $pdo->prepare("
        SELECT sensor_id, sensor_name
        FROM sensor_metadata
        WHERE sensor_type = :stype
        LIMIT 1
    ");
    $meta_stmt->execute([':stype' => $sensor_type_int]);
    $meta_row = $meta_stmt->fetch(PDO::FETCH_ASSOC);

    if (!$meta_row) {
        throw new Exception("No sensor_metadata row for sensor_type=$sensor_type_int");
    }
    $target_sensor_uuid = $meta_row['sensor_id'];
    $sensor_name        = $meta_row['sensor_name'];

    // 4b. Find the kit_sensors mapping for this kit + sensor + local index.
    $ks_stmt = $pdo->prepare("
        SELECT sensor_instance_id
        FROM kit_sensors
        WHERE kit_id = :kid
          AND sensor_id = :sid
          AND local_index = :lidx
        LIMIT 1
    ");
    $ks_stmt->execute([
        ':kid'  => $target_kit_uuid,
        ':sid'  => $target_sensor_uuid,
        ':lidx' => $local_idx
    ]);
    $ks_row = $ks_stmt->fetch(PDO::FETCH_ASSOC);

    if ($ks_row) {
        $target_instance_uuid = $ks_row['sensor_instance_id'];
    } else {
        // 4c. New sensor instance on this kit: auto-register it.
        $ins_ks = $pdo->prepare("
            INSERT INTO kit_sensors (kit_id, sensor_id, sensor_instance_id, local_index)
            VALUES (:kid, :sid, gen_random_uuid(), :lidx)
            RETURNING sensor_instance_id
        ");
        $ins_ks->execute([
            ':kid'  => $target_kit_uuid,
            ':sid'  => $target_sensor_uuid,
            ':lidx' => $local_idx
        ]);
        $target_instance_uuid = $ins_ks->fetchColumn();
        error_log("Auto-registered kit_sensor: kit=$target_kit_uuid sensor=$target_sensor_uuid idx=$local_idx -> $target_instance_uuid");
    }
} catch (Exception $e) {
    error_log("Sensor mapping error: " . $e->getMessage());
    Authenticator::send_response(404, ["success" => false, "message" => "Mapping error."]);
    exit;
}

// 5. Fetch metadata (using the resolved UUIDs)
$sensor_meta = Sensor::fetchMetadata($target_sensor_uuid, $target_instance_uuid);

// 6. RDF Generation
list($rdf_metadata, $ttl_download_url) = RDFGenerator::generate(
    $sensor_name, $target_sensor_uuid, $target_instance_uuid, $temperature_k, $humidity_percent,
    $data['sensor_latitude'] ?? 28.63, $data['sensor_longitude'] ?? 77.17, $data['receiving_date'] ?? date('Y-m-d H:i:s'), $sensor_meta
);

// 7. Store in PostgreSQL
try {
    $sql = "INSERT INTO data_main (kit_id, sensor_id, sensor_instance_id, temperature_k, humidity_percent, download_metadata)
            VALUES (:kit_id, :sensor_id, :sensor_instance_id, :temp, :hum, :meta)";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':kit_id' => $target_kit_uuid,
        ':sensor_id' => $target_sensor_uuid,
        ':sensor_instance_id' => $target_instance_uuid,
        ':temp' => $temperature_k,
        ':hum' => $humidity_percent,
        ':meta' => json_encode(['url' => $ttl_download_url]) // Packaged as valid JSON
    ]);
} catch (PDOException $e) {
    error_log("PostgreSQL Insert Error: " . $e->getMessage());
    Authenticator::send_response(500, ["success" => false, "message" => "Insertion failed."]);
    exit;
}

// 8. Store in Supabase (Commented Out)
/* ... (Your original Supabase cURL block remains here) ... */

// 9. Store in Firebase
$firebase_payload = [
    "id" => $target_sensor_uuid, "sensor_instance_id" => $target_instance_uuid,
    "Temperature(K)" => $temperature_k, "humidity(%)" => $humidity_percent,
    "rdf_metadata" => $rdf_metadata, "download_metadata" => $ttl_download_url
];
$firebase_path = "sensor/{$sensor_name}/{$target_sensor_uuid}/{$target_instance_uuid}/latest.json?auth={$firebase_api_key}";
$ch_fb = curl_init($firebase_url . $firebase_path);
curl_setopt($ch_fb, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch_fb, CURLOPT_CUSTOMREQUEST, "PUT");
curl_setopt($ch_fb, CURLOPT_POSTFIELDS, json_encode($firebase_payload));
curl_exec($ch_fb);
$firebase_code = curl_getinfo($ch_fb, CURLINFO_HTTP_CODE);
curl_close($ch_fb);

if ($firebase_code != 200) {
    error_log("Firebase Error Code: $firebase_code");
}

// 10. Success response
Authenticator::send_response(200, [
    "success" => true,
    "forwarded" => true,
    "ttl_download_url" => $ttl_download_url,
    "message" => "Data successfully mapped to UUIDs, stored in PostgreSQL, and forwarded to Firebase."
]);
?>