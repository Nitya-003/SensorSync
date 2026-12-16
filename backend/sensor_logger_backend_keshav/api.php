<?php
// ========================================================================================================================
// SCRIPT NAME : api.php — Universal High-Throughput REST Ingestion Handler for PostgreSQL
// ARCHITECTURE: Multi-Bus ESP-NOW Master-Slave IoT Sensor Array Gateway Backend
// ========================================================================================================================
// SYSTEM ROLE & OPERATIONAL FLOW:
// -------------------------------
// 1. Ingestion Endpoint: Acts as the HTTP POST reception interface on local Apache (XAMPP).
// 2. Cryptographic Gatekeeping: Rejects unauthorized requests before initializing database resources.
// 3. Dual-Mode Parsing:
//      - Mode A: Ingests modern normalized streams (1 physical observation row per HTTP POST request).
//      - Mode B: Fallback unbundling for legacy packets containing grouped temperature, humidity, and pressure.
// 4. Time Provenance: Records transmission arrival (utc_timestamps) and true physical sampling
//    instant (slave_reading_utc_timestamps), while database_received_timestamps is generated automatically by PostgreSQL.
// ========================================================================================================================

// Instruct the calling client (ESP32 Master Gateway) that the response payload is formatted strictly as JSON
header('Content-Type: application/json');

// Include the external PostgreSQL PDO connection profile ($pdo instance with ERRMODE_EXCEPTION enabled)
require_once 'db_config_sensor_logger.php';

// ========================================================================================================================
// SECTION 1: AUTHENTICATION & ACCESS CONTROL
// ========================================================================================================================

// Extract the 'secret_key' from the HTTP POST payload; fallback to empty string if not provided
$secret_key = $_POST['secret_key'] ?? '';

// Define the static cryptographic pre-shared secret key expected from legitimate Master Gateways
$expected_secret = "sb_secret_CQrgzzNmsh8hfZGYDpOAzQ_MCj0SvF-";

// Compare incoming token with expected token to prevent unauthorized database insertions
if ($secret_key !== $expected_secret) {
    // Set HTTP status header to 401 Unauthorized
    http_response_code(401);
    
    // Return structured failure response to the client
    echo json_encode([
        "success" => false, 
        "message" => "Unauthorized: Invalid Secret Key"
    ]);
    
    // Terminate script execution immediately to protect CPU and database resources
    exit;
}

// ========================================================================================================================
// SECTION 2: PARAMETER EXTRACTION & NORMALIZATION
// ========================================================================================================================

try {
    // --------------------------------------------------------------------------------------------------------------------
    // 1. TIMESTAMPS RESOLUTION (STRICT UTC)
    // --------------------------------------------------------------------------------------------------------------------
    
    // WHAT IT DOES : Resolves the Gateway Transmission Instant in UTC.
    // WHAT IT'S FOR: Records the exact second the Master Gateway reassembled and queued the HTTP POST request.
    $utc_timestamps = $_POST['utc_timestamps'] ?? $_POST['timestamp_utc'] ?? (gmdate('Y-m-d H:i:s') . ' UTC');

    // WHAT IT DOES : Resolves the True Physical Sampling Instant in UTC.
    // WHAT IT'S FOR: Reconstructs when the sensor hardware was physically polled by subtracting reading_age_ms from Master NTP.
    $slave_reading_utc_timestamps = $_POST['slave_reading_utc_timestamps'] ?? $_POST['timestamp_utc'] ?? $utc_timestamps;

    // --------------------------------------------------------------------------------------------------------------------
    // 2. HARDWARE & GATEWAY PROVENANCE IDENTIFIERS
    // --------------------------------------------------------------------------------------------------------------------
    
    // WHAT IT DOES : Extracts the unique identifier of the Master Gateway.
    // WHAT IT'S FOR: Distinguishes between multiple gateways reporting to the same central database (e.g., MASTER_01).
    $master_id = $_POST['master_id'] ?? 'MASTER_01';

    // WHAT IT DOES : Extracts the firmware release version running on the Master Gateway.
    // WHAT IT'S FOR: Software auditing, bug tracking, and gateway firmware version control (e.g., 6.2.0-MASTER).
    $master_firmware = $_POST['master_firmware'] ?? '6.2.0-MASTER';

    // WHAT IT DOES : Resolves the Slave node board identifier using multiple fallback aliases.
    // WHAT IT'S FOR: Hardware node traceability (e.g., ESP001, ESP002) matching physical deployment boxes.
    $slave_id = $_POST['slave_id'] ?? $_POST['kit_id'] ?? $_POST['device_id'] ?? 'ESP002';

    // WHAT IT DOES : Resolves the unique hardware MAC/eFuse silicon identifier of the Slave ESP32.
    // WHAT IT'S FOR: Immutable hardware silicon tracking (e.g., 845D1A34E3EC) to detect board swaps.
    $slave_chip_id = $_POST['slave_chip_id'] ?? $_POST['platform_hardware_id'] ?? $_POST['hardware_id'] ?? 'UNKNOWN_MAC';

    // WHAT IT DOES : Resolves the firmware version running on the remote Slave node.
    // WHAT IT'S FOR: Identifies which sampling algorithm or precision-timing version the Slave is executing.
    $slave_firmware = $_POST['slave_firmware'] ?? $_POST['platform_firmware'] ?? $_POST['firmware_ver'] ?? '5.5.0-PRECISION_TIME';

    // --------------------------------------------------------------------------------------------------------------------
    // 3. GEOGRAPHIC POSITIONING & GPS TELEMETRY
    // --------------------------------------------------------------------------------------------------------------------
    
    // WHAT IT DOES : Extracts locked satellite count from Master GPS module; casts to Integer.
    // WHAT IT'S FOR: Verifies satellite constellation visibility and lock quality at transmission time.
    $satellites = (int)($_POST['satellites'] ?? 0);

    // WHAT IT DOES : Extracts latitude coordinate in decimal degrees; casts to Float.
    // WHAT IT'S FOR: Pinpoints geographic North/South position for GIS mapping and field tracking.
    $latitude = (float)($_POST['latitude'] ?? 0.0);

    // WHAT IT DOES : Extracts longitude coordinate in decimal degrees; casts to Float.
    // WHAT IT'S FOR: Pinpoints geographic East/West position for GIS mapping and field tracking.
    $longitude = (float)($_POST['longitude'] ?? 0.0);

    // WHAT IT DOES : Extracts elevation in meters above sea level; casts to Float.
    // WHAT IT'S FOR: Tracks vertical altitude (useful for atmospheric pressure calibration and multi-floor nodes).
    $altitude = (float)($_POST['altitude'] ?? 0.0);

    // --------------------------------------------------------------------------------------------------------------------
    // 4. SENSOR HARDWARE METADATA & RDF KNOWLEDGE GRAPH
    // --------------------------------------------------------------------------------------------------------------------
    
    // WHAT IT DOES : Resolves the fully qualified unique sensor key (e.g., MASTER_01_ESP002_sda21_scl22_BME280_0x76_001).
    // WHAT IT'S FOR: Guarantees unique identification down to the physical wiring pins, I2C address, and instance.
    $sensor_id = $_POST['sensor_id'] ?? $_POST['sensor_id_str'] ?? ($slave_id . '_sensor');

    // WHAT IT DOES : Extracts standard chip model designation (BME280, AHT10, HTU21D, etc.).
    // WHAT IT'S FOR: Categorizes observations by sensor technology for calibration and error comparison.
    $sensor_name = $_POST['sensor_name'] ?? 'UNKNOWN';

    // WHAT IT DOES : Extracts semantic RDF metadata triple string.
    // WHAT IT'S FOR: Provides metadata compatibility for W3C SSN / SOSA ontologies and Knowledge Graphs.
    $rdf_metadata = $_POST['rdf_metadata'] ?? '';

    // ====================================================================================================================
    // SECTION 3: PREPARED SQL STATEMENT & DATABASE INSERTION
    // ====================================================================================================================

    // Define the parameterized SQL template matching all 17 incoming columns in exact order
    // database_received_timestamps is omitted here because PostgreSQL generates it via DEFAULT (CURRENT_TIMESTAMP)
    $insertSql = "INSERT INTO public.rawdata_sensor_logs (
                    utc_timestamps, master_id, master_firmware, 
                    slave_id, slave_chip_id, slave_firmware, 
                    satellites, latitude, longitude, altitude, 
                    slave_reading_utc_timestamps, sensor_id, sensor_name, 
                    observation_type, value, unit, rdf_metadata
                ) VALUES (
                    :utc_timestamps, :master_id, :master_firmware, 
                    :slave_id, :slave_chip_id, :slave_firmware, 
                    :satellites, :latitude, :longitude, :altitude, 
                    :slave_reading_utc_timestamps, :sensor_id, :sensor_name, 
                    :observation_type, :value, :unit, :rdf_metadata
                )";

    // Prepare SQL query inside PDO for pre-compiled execution and complete SQL-injection immunity
    $stmt = $pdo->prepare($insertSql);

    // Initialize row insertion counter
    $insertedRows = 0;

    // --------------------------------------------------------------------------------------------------------------------
    // CASE A: NORMALIZED STREAM (1 Physical Observation Row per HTTP POST Request)
    // --------------------------------------------------------------------------------------------------------------------
    // Triggered when Master Gateway sends discrete observation records (observation_type + value + unit)
    if (isset($_POST['observation_type']) && isset($_POST['value'])) {
        
        // Extract observation classification (e.g., 'temperature', 'humidity', 'pressure')
        $obsType = $_POST['observation_type'];
        
        // Extract observation numeric reading; cast to float
        $val     = (float)$_POST['value'];
        
        // Extract measurement unit string (e.g., '°C', '%', 'hPa')
        $unit    = $_POST['unit'] ?? '';

        // Execute prepared statement binding all parameters to their respective placeholders
        $stmt->execute([
            ':utc_timestamps'               => $utc_timestamps,               // Parameter: Gateway reception instant
            ':master_id'                    => $master_id,                    // Parameter: Master Gateway hardware ID
            ':master_firmware'              => $master_firmware,              // Parameter: Master Gateway firmware version
            ':slave_id'                     => $slave_id,                     // Parameter: Slave node hardware ID
            ':slave_chip_id'                => $slave_chip_id,                // Parameter: Slave silicon eFuse MAC
            ':slave_firmware'               => $slave_firmware,               // Parameter: Slave node firmware version
            ':satellites'                   => $satellites,                   // Parameter: GPS satellite count
            ':latitude'                     => $latitude,                     // Parameter: GPS latitude coordinate
            ':longitude'                    => $longitude,                    // Parameter: GPS longitude coordinate
            ':altitude'                     => $altitude,                     // Parameter: GPS altitude elevation
            ':slave_reading_utc_timestamps' => $slave_reading_utc_timestamps, // Parameter: True sampling timestamp
            ':sensor_id'                    => $sensor_id,                    // Parameter: Unique sensor pin/bus key
            ':sensor_name'                  => $sensor_name,                  // Parameter: Sensor chip model name
            ':observation_type'             => $obsType,                      // Parameter: Observation metric type
            ':value'                        => $val,                          // Parameter: Numeric reading value
            ':unit'                         => $unit,                         // Parameter: Physical engineering unit
            ':rdf_metadata'                 => $rdf_metadata                  // Parameter: Semantic RDF triple string
        ]);
        
        // Increment successfully committed row tally
        $insertedRows++;
    } 
    // --------------------------------------------------------------------------------------------------------------------
    // CASE B: LEGACY BUNDLED PAYLOAD AUTO-UNBUNDLING (ROW EXPANSION ENGINE)
    // --------------------------------------------------------------------------------------------------------------------
    // Fallback unbundler: If a packet arrives containing grouped metrics, it creates 1 row per observation
    else {
        // --- 1. Temperature Observation Row Generation ---
        if (isset($_POST['temperature_c']) || isset($_POST['temperature'])) {
            $tVal = isset($_POST['temperature_c']) ? (float)$_POST['temperature_c'] : (float)$_POST['temperature'];
            
            // Execute dedicated INSERT for Temperature
            $stmt->execute([
                ':utc_timestamps'               => $utc_timestamps,
                ':master_id'                    => $master_id,
                ':master_firmware'              => $master_firmware,
                ':slave_id'                     => $slave_id,
                ':slave_chip_id'                => $slave_chip_id,
                ':slave_firmware'               => $slave_firmware,
                ':satellites'                   => $satellites,
                ':latitude'                     => $latitude,
                ':longitude'                    => $longitude,
                ':altitude'                     => $altitude,
                ':slave_reading_utc_timestamps' => $slave_reading_utc_timestamps,
                ':sensor_id'                    => $sensor_id,
                ':sensor_name'                  => $sensor_name,
                ':observation_type'             => 'temperature',
                ':value'                        => $tVal,
                ':unit'                         => '°C',
                ':rdf_metadata'                 => $rdf_metadata
            ]);
            $insertedRows++;
        }

        // --- 2. Humidity Observation Row Generation ---
        if (isset($_POST['humidity(%)']) || isset($_POST['humidity'])) {
            $hVal = isset($_POST['humidity(%)']) ? (float)$_POST['humidity(%)'] : (float)$_POST['humidity'];
            
            // Execute dedicated INSERT for Humidity
            $stmt->execute([
                ':utc_timestamps'               => $utc_timestamps,
                ':master_id'                    => $master_id,
                ':master_firmware'              => $master_firmware,
                ':slave_id'                     => $slave_id,
                ':slave_chip_id'                => $slave_chip_id,
                ':slave_firmware'               => $slave_firmware,
                ':satellites'                   => $satellites,
                ':latitude'                     => $latitude,
                ':longitude'                    => $longitude,
                ':altitude'                     => $altitude,
                ':slave_reading_utc_timestamps' => $slave_reading_utc_timestamps,
                ':sensor_id'                    => $sensor_id,
                ':sensor_name'                  => $sensor_name,
                ':observation_type'             => 'humidity',
                ':value'                        => $hVal,
                ':unit'                         => '%',
                ':rdf_metadata'                 => $rdf_metadata
            ]);
            $insertedRows++;
        }

        // --- 3. Pressure Observation Row Generation ---
        if (isset($_POST['pressure']) && (float)$_POST['pressure'] > 0) {
            $pVal = (float)$_POST['pressure'];
            
            // Execute dedicated INSERT for Pressure
            $stmt->execute([
                ':utc_timestamps'               => $utc_timestamps,
                ':master_id'                    => $master_id,
                ':master_firmware'              => $master_firmware,
                ':slave_id'                     => $slave_id,
                ':slave_chip_id'                => $slave_chip_id,
                ':slave_firmware'               => $slave_firmware,
                ':satellites'                   => $satellites,
                ':latitude'                     => $latitude,
                ':longitude'                    => $longitude,
                ':altitude'                     => $altitude,
                ':slave_reading_utc_timestamps' => $slave_reading_utc_timestamps,
                ':sensor_id'                    => $sensor_id,
                ':sensor_name'                  => $sensor_name,
                ':observation_type'             => 'pressure',
                ':value'                        => $pVal,
                ':unit'                         => 'hPa',
                ':rdf_metadata'                 => $rdf_metadata
            ]);
            $insertedRows++;
        }
    }

    // ====================================================================================================================
    // SECTION 4: SUCCESS RESPONSE DISPATCH
    // ====================================================================================================================

    // Send HTTP 200 JSON success response back to Master Gateway
    echo json_encode([
        "success" => true, 
        "message" => "Successfully logged $insertedRows observation row(s) for $sensor_name"
    ]);

} catch (PDOException $e) {
    // ====================================================================================================================
    // SECTION 5: EXCEPTION & ERROR HANDLING
    // ====================================================================================================================
    
    // Set HTTP header to 500 Internal Server Error if database transaction fails
    http_response_code(500);
    
    // Output error diagnostics in structured JSON format
    echo json_encode([
        "success" => false, 
        "message" => "Database Query Failed: " . $e->getMessage()
    ]);
}
?>