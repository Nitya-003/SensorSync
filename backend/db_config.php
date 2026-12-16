<?php
// db_config.php - Unified SQLite Database Connection & Auto-Initializer
// Replaces PostgreSQL so the entire SensorSync portal works out-of-the-box with zero external DB server.

$dbFile = __DIR__ . '/sensorsync.db';

function sensorsync_uuid_v4(): string {
    $data = random_bytes(16);
    $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
    $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
}

function sensorsync_init_db(PDO $pdo): void {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            email TEXT NOT NULL UNIQUE,
            password_hash TEXT NOT NULL,
            full_name TEXT DEFAULT '',
            role TEXT DEFAULT 'user',
            is_active INTEGER DEFAULT 1,
            login_attempts INTEGER DEFAULT 0,
            last_failed_login TEXT,
            last_login TEXT,
            reset_token TEXT,
            reset_token_expiry TEXT,
            otp_code TEXT,
            otp_expiry TEXT,
            min_temp REAL DEFAULT 18.0,
            max_temp REAL DEFAULT 32.0,
            min_humidity REAL DEFAULT 30.0,
            max_humidity REAL DEFAULT 75.0,
            created_at TEXT,
            updated_at TEXT
        );

        CREATE TABLE IF NOT EXISTS system (
            system_id TEXT PRIMARY KEY,
            deployed_on_platform TEXT,
            registration_time TEXT,
            label TEXT,
            mode TEXT,
            firmware_version TEXT
        );

        CREATE TABLE IF NOT EXISTS sensor (
            sensor_id TEXT PRIMARY KEY,
            system_id TEXT,
            sensor_model TEXT,
            calibration_id TEXT,
            label TEXT,
            observed_property TEXT
        );

        CREATE TABLE IF NOT EXISTS sensor_metadata (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            sensor_id TEXT UNIQUE,
            sensor_name TEXT,
            sensor_type TEXT,
            sensor_model TEXT,
            manufacturer TEXT,
            sampling_rate TEXT,
            accuracy TEXT,
            resolution TEXT,
            precision TEXT,
            interface_type TEXT,
            power TEXT,
            voltage TEXT,
            operating_range TEXT,
            measurement_range TEXT,
            calibration_status TEXT,
            platform TEXT,
            min_temperature REAL,
            max_temperature REAL,
            min_humidity REAL,
            max_humidity REAL,
            created_at TEXT,
            updated_at TEXT
        );

        CREATE TABLE IF NOT EXISTS calibration (
            calibration_id TEXT PRIMARY KEY,
            sensor_id TEXT NOT NULL,
            sensor_type TEXT,
            performance_date TEXT NOT NULL,
            performance_location TEXT,
            latitude REAL,
            longitude REAL,
            reference_standard TEXT,
            calibration_method TEXT,
            standard_measurement_uncertainty REAL,
            coverage_factor REAL,
            expanded_measurement_uncertainty REAL,
            distribution TEXT,
            calibration_status TEXT DEFAULT 'Pending',
            created_at TEXT,
            updated_at TEXT
        );

        CREATE TABLE IF NOT EXISTS data_main (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            kit_id TEXT,
            sensor_id TEXT,
            sensor_instance_id TEXT,
            temperature_k REAL,
            humidity_percent REAL,
            sensor_latitude REAL,
            sensor_longitude REAL,
            download_metadata TEXT,
            created_at TEXT
        );

        CREATE TABLE IF NOT EXISTS kit (
            kit_id TEXT PRIMARY KEY,
            board_uid TEXT,
            deployment TEXT,
            date TEXT
        );

        CREATE TABLE IF NOT EXISTS kit_sensors (
            sensor_instance_id TEXT PRIMARY KEY,
            kit_id TEXT,
            sensor_id TEXT,
            local_index INTEGER
        );

        CREATE TABLE IF NOT EXISTS file_hashes (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            file_id TEXT UNIQUE NOT NULL,
            file_hash TEXT NOT NULL,
            filename TEXT,
            created_at TEXT
        );

        CREATE TABLE IF NOT EXISTS rawdata_sensor_logs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            utc_timestamps TEXT,
            master_id TEXT,
            master_firmware TEXT,
            slave_id TEXT,
            slave_chip_id TEXT,
            slave_firmware TEXT,
            satellites INTEGER,
            latitude REAL,
            longitude REAL,
            altitude REAL,
            slave_reading_utc_timestamps TEXT,
            sensor_id TEXT,
            sensor_name TEXT,
            observation_type TEXT,
            value REAL,
            unit TEXT,
            rdf_metadata TEXT,
            database_received_timestamps TEXT DEFAULT CURRENT_TIMESTAMP
        );
    ");

    // Seed default users if empty
    $userCount = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
    if ($userCount === 0) {
        $now = gmdate('Y-m-d\TH:i:s\Z');
        $insUser = $pdo->prepare("
            INSERT INTO users (
                email, password_hash, full_name, role, is_active, login_attempts,
                min_temp, max_temp, min_humidity, max_humidity, created_at, updated_at
            ) VALUES (
                :email, :password_hash, :full_name, :role, 1, 0,
                18.0, 32.0, 30.0, 75.0, :created_at, :updated_at
            )
        ");
        $insUser->execute([
            ':email'         => 'admin@nplindia.res.in',
            ':password_hash' => password_hash('Admin@123', PASSWORD_BCRYPT),
            ':full_name'     => 'CSIR-NPL Admin',
            ':role'          => 'admin',
            ':created_at'    => $now,
            ':updated_at'    => $now,
        ]);
        $insUser->execute([
            ':email'         => 'user@gmail.com',
            ':password_hash' => password_hash('User@123', PASSWORD_BCRYPT),
            ':full_name'     => 'Lab Researcher',
            ':role'          => 'user',
            ':created_at'    => $now,
            ':updated_at'    => $now,
        ]);
    }

    // Seed systems, sensors, metadata, calibrations, and sample time-series data if empty
    $sysCount = (int)$pdo->query("SELECT COUNT(*) FROM system")->fetchColumn();
    if ($sysCount === 0) {
        $nowIso = gmdate('Y-m-d\TH:i:s\Z');

        $insSys = $pdo->prepare("
            INSERT INTO system (system_id, deployed_on_platform, registration_time, label, mode, firmware_version)
            VALUES (:system_id, :platform, :reg_time, :label, :mode, :fw)
        ");
        $insSys->execute([
            ':system_id' => 'SYS-NPL-01',
            ':platform'  => 'ESP32-S3',
            ':reg_time'  => $nowIso,
            ':label'     => 'CSIR-NPL Environmental Node 01',
            ':mode'      => 'Continuous',
            ':fw'        => '6.2.0-MASTER',
        ]);
        $insSys->execute([
            ':system_id' => 'SYS-NPL-02',
            ':platform'  => 'ESP32-WROOM',
            ':reg_time'  => $nowIso,
            ':label'     => 'CSIR-NPL Metrology Cleanroom 02',
            ':mode'      => 'Continuous',
            ':fw'        => '6.2.0-MASTER',
        ]);

        $sensors = [
            [
                'sensor_id'   => '11111111-1111-4111-8111-111111111101',
                'system_id'   => 'SYS-NPL-01',
                'model'       => 'DHT11',
                'label'       => 'DHT11 Sensor - Lab 1',
                'type_num'    => '1',
                'mfr'         => 'Aosong Electronics',
                'rate'        => '0.5 Hz',
                'accuracy'    => '±2.0 °C / ±5% RH',
                'resolution'  => '1 °C / 1% RH',
                'precision'   => '±1.0 °C',
                'iface'       => 'Single-Wire Digital',
                'power'       => '2.5 mW',
                'voltage'     => '3.3V - 5V',
                'op_range'    => '0°C to 50°C',
                'meas_range'  => '0-50°C / 20-90% RH',
                'status'      => 'Calibrated',
                'platform'    => 'ESP32-S3',
                'min_t'       => 0.0,
                'max_t'       => 50.0,
                'min_h'       => 20.0,
                'max_h'       => 90.0,
                'lat'         => 28.6372,
                'lng'         => 77.1701,
                'base_t'      => 24.8,
                'base_h'      => 54.0,
                'cal_status'  => 'Calibrated',
                'std_unc'     => 0.35,
                'k'           => 2.0,
            ],
            [
                'sensor_id'   => '22222222-2222-4222-8222-222222222202',
                'system_id'   => 'SYS-NPL-01',
                'model'       => 'HTU21D',
                'label'       => 'HTU2X Sensor - Lab 2',
                'type_num'    => '2',
                'mfr'         => 'TE Connectivity',
                'rate'        => '2 Hz',
                'accuracy'    => '±0.3 °C / ±2% RH',
                'resolution'  => '0.01 °C / 0.04% RH',
                'precision'   => '±0.1 °C',
                'iface'       => 'I2C',
                'power'       => '1.5 mW',
                'voltage'     => '3.3V',
                'op_range'    => '-40°C to 125°C',
                'meas_range'  => '-40-125°C / 0-100% RH',
                'status'      => 'Calibrated',
                'platform'    => 'ESP32-S3',
                'min_t'       => -40.0,
                'max_t'       => 125.0,
                'min_h'       => 0.0,
                'max_h'       => 100.0,
                'lat'         => 28.6374,
                'lng'         => 77.1704,
                'base_t'      => 25.2,
                'base_h'      => 51.5,
                'cal_status'  => 'Calibrated',
                'std_unc'     => 0.12,
                'k'           => 2.0,
            ],
            [
                'sensor_id'   => '33333333-3333-4333-8333-333333333303',
                'system_id'   => 'SYS-NPL-02',
                'model'       => 'AHT10',
                'label'       => 'AHT10 Sensor - Cleanroom',
                'type_num'    => '3',
                'mfr'         => 'ASAIR',
                'rate'        => '1 Hz',
                'accuracy'    => '±0.3 °C / ±2% RH',
                'resolution'  => '0.01 °C / 0.024% RH',
                'precision'   => '±0.15 °C',
                'iface'       => 'I2C',
                'power'       => '0.9 mW',
                'voltage'     => '1.8V - 3.6V',
                'op_range'    => '-40°C to 85°C',
                'meas_range'  => '-40-85°C / 0-100% RH',
                'status'      => 'Pending',
                'platform'    => 'ESP32-WROOM',
                'min_t'       => -40.0,
                'max_t'       => 85.0,
                'min_h'       => 0.0,
                'max_h'       => 100.0,
                'lat'         => 28.6370,
                'lng'         => 77.1699,
                'base_t'      => 23.6,
                'base_h'      => 48.0,
                'cal_status'  => 'Pending',
                'std_unc'     => 0.15,
                'k'           => 2.0,
            ],
            [
                'sensor_id'   => '44444444-4444-4444-8444-444444444404',
                'system_id'   => 'SYS-NPL-02',
                'model'       => 'BME280',
                'label'       => 'BME280 Sensor - Standards Lab',
                'type_num'    => '4',
                'mfr'         => 'Bosch Sensortec',
                'rate'        => '10 Hz',
                'accuracy'    => '±0.5 °C / ±3% RH',
                'resolution'  => '0.01 °C / 0.008% RH',
                'precision'   => '±0.1 °C',
                'iface'       => 'I2C / SPI',
                'power'       => '1.8 mW',
                'voltage'     => '1.8V - 3.6V',
                'op_range'    => '-40°C to 85°C',
                'meas_range'  => '-40-85°C / 0-100% RH',
                'status'      => 'Calibrated',
                'platform'    => 'ESP32-WROOM',
                'min_t'       => -40.0,
                'max_t'       => 85.0,
                'min_h'       => 0.0,
                'max_h'       => 100.0,
                'lat'         => 28.6376,
                'lng'         => 77.1706,
                'base_t'      => 24.1,
                'base_h'      => 50.2,
                'cal_status'  => 'Calibrated',
                'std_unc'     => 0.08,
                'k'           => 2.0,
            ],
        ];

        $insSensor = $pdo->prepare("
            INSERT INTO sensor (sensor_id, system_id, sensor_model, calibration_id, label, observed_property)
            VALUES (:sensor_id, :system_id, :model, :cal_id, :label, :obs)
        ");

        $insMeta = $pdo->prepare("
            INSERT INTO sensor_metadata (
                sensor_id, sensor_name, sensor_type, sensor_model, manufacturer, sampling_rate,
                accuracy, resolution, precision, interface_type, power, voltage,
                operating_range, measurement_range, calibration_status, platform,
                min_temperature, max_temperature, min_humidity, max_humidity, created_at, updated_at
            ) VALUES (
                :sensor_id, :sensor_name, :sensor_type, :sensor_model, :manufacturer, :sampling_rate,
                :accuracy, :resolution, :precision, :interface_type, :power, :voltage,
                :operating_range, :measurement_range, :calibration_status, :platform,
                :min_temperature, :max_temperature, :min_humidity, :max_humidity, :created_at, :updated_at
            )
        ");

        $insCal = $pdo->prepare("
            INSERT INTO calibration (
                calibration_id, sensor_id, sensor_type, performance_date, performance_location,
                latitude, longitude, reference_standard, calibration_method,
                standard_measurement_uncertainty, coverage_factor, expanded_measurement_uncertainty,
                distribution, calibration_status, created_at, updated_at
            ) VALUES (
                :calibration_id, :sensor_id, :sensor_type, :performance_date, :performance_location,
                :latitude, :longitude, :reference_standard, :calibration_method,
                :standard_measurement_uncertainty, :coverage_factor, :expanded_measurement_uncertainty,
                :distribution, :calibration_status, :created_at, :updated_at
            )
        ");

        $insData = $pdo->prepare("
            INSERT INTO data_main (
                kit_id, sensor_id, sensor_instance_id, temperature_k, humidity_percent,
                sensor_latitude, sensor_longitude, download_metadata, created_at
            ) VALUES (
                :kit_id, :sensor_id, :instance_id, :temp_k, :hum,
                :lat, :lng, :meta, :created_at
            )
        ");

        $nowTs = time();
        $todayDate = date('Y-m-d');

        foreach ($sensors as $idx => $s) {
            $calId = sensorsync_uuid_v4();
            $insSensor->execute([
                ':sensor_id' => $s['sensor_id'],
                ':system_id' => $s['system_id'],
                ':model'     => $s['model'],
                ':cal_id'    => $calId,
                ':label'     => $s['label'],
                ':obs'       => 'Temperature, Relative Humidity',
            ]);

            $insMeta->execute([
                ':sensor_id'          => $s['sensor_id'],
                ':sensor_name'        => $s['model'],
                ':sensor_type'        => $s['type_num'],
                ':sensor_model'       => $s['model'],
                ':manufacturer'       => $s['mfr'],
                ':sampling_rate'      => $s['rate'],
                ':accuracy'           => $s['accuracy'],
                ':resolution'         => $s['resolution'],
                ':precision'          => $s['precision'],
                ':interface_type'     => $s['iface'],
                ':power'              => $s['power'],
                ':voltage'            => $s['voltage'],
                ':operating_range'    => $s['op_range'],
                ':measurement_range'  => $s['meas_range'],
                ':calibration_status' => $s['status'],
                ':platform'           => $s['platform'],
                ':min_temperature'    => $s['min_t'],
                ':max_temperature'    => $s['max_t'],
                ':min_humidity'       => $s['min_h'],
                ':max_humidity'       => $s['max_h'],
                ':created_at'         => $nowIso,
                ':updated_at'         => $nowIso,
            ]);

            $insCal->execute([
                ':calibration_id'                   => $calId,
                ':sensor_id'                        => $s['sensor_id'],
                ':sensor_type'                      => $s['model'],
                ':performance_date'                 => date('Y-m-d', strtotime("-" . ($idx * 10 + 5) . " days")),
                ':performance_location'             => 'CSIR-NPL Environmental Standards Lab, New Delhi',
                ':latitude'                         => $s['lat'],
                ':longitude'                        => $s['lng'],
                ':reference_standard'               => 'SPRT-25Ω & Chilled Mirror Hygrometer (NPL-STD-01)',
                ':calibration_method'               => 'Comparison in Controlled Climate Chamber',
                ':standard_measurement_uncertainty' => $s['std_unc'],
                ':coverage_factor'                  => $s['k'],
                ':expanded_measurement_uncertainty' => round($s['std_unc'] * $s['k'], 4),
                ':distribution'                     => 'Normal (Gaussian)',
                ':calibration_status'               => $s['cal_status'],
                ':created_at'                       => $nowIso,
                ':updated_at'                       => $nowIso,
            ]);

            // Seed readings over the past 7 days (every 2 hours) plus recent readings every 15 mins for today/yesterday
            for ($h = 168; $h >= 0; $h -= 2) {
                $t = $nowTs - ($h * 3600);
                $wave = sin(($h + $idx) * 0.4);
                $tempC = round($s['base_t'] + $wave * 1.4, 2);
                $hum   = round($s['base_h'] - $wave * 3.2, 2);
                $insData->execute([
                    ':kit_id'      => $s['system_id'],
                    ':sensor_id'   => $s['sensor_id'],
                    ':instance_id' => $s['sensor_id'],
                    ':temp_k'      => round($tempC + 273.15, 2),
                    ':hum'         => $hum,
                    ':lat'         => $s['lat'],
                    ':lng'         => $s['lng'],
                    ':meta'        => json_encode(['url' => '']),
                    ':created_at'  => date('Y-m-d H:i:s', $t),
                ]);
            }

            // Ensure there are readings explicitly on today's local date AND UTC date
            foreach (['00:05:00', '00:10:00', date('H:i:s', $nowTs - 60), date('H:i:s', $nowTs)] as $k => $tm) {
                $tempC = round($s['base_t'] + ($k * 0.15), 2);
                $hum   = round($s['base_h'] + ($k * 0.4), 2);
                $insData->execute([
                    ':kit_id'      => $s['system_id'],
                    ':sensor_id'   => $s['sensor_id'],
                    ':instance_id' => $s['sensor_id'],
                    ':temp_k'      => round($tempC + 273.15, 2),
                    ':hum'         => $hum,
                    ':lat'         => $s['lat'],
                    ':lng'         => $s['lng'],
                    ':meta'        => json_encode(['url' => '']),
                    ':created_at'  => $todayDate . ' ' . $tm,
                ]);
            }
        }
    }
}

try {
    $pdo = new PDO("sqlite:" . $dbFile, null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA foreign_keys = OFF;');
    $pdo->exec('PRAGMA busy_timeout = 5000;');
    sensorsync_init_db($pdo);
} catch (PDOException $e) {
    error_log("SQLite database connection failed: " . $e->getMessage());
    http_response_code(500);
    header('Content-Type: application/json');
    die(json_encode(['success' => false, 'error' => 'Database connection failed: ' . $e->getMessage()]));
}
?>
