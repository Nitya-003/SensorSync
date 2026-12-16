<?php
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/../../db_config.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

ini_set('display_errors', 0);
error_reporting(E_ALL & ~E_DEPRECATED);

function sendJsonError($message, $code = 500) {
    header('Content-Type: application/json');
    http_response_code($code);
    echo json_encode(['error' => $message]);
    exit;
}

try {
    $rawBody = file_get_contents('php://input');
    if (empty($rawBody)) {
        sendJsonError("Empty request body. Expected JSON with sensor_id, start, end, data.", 400);
    }

    $payload = json_decode($rawBody, true);
    if ($payload === null) {
        sendJsonError("Invalid JSON in request body: " . json_last_error_msg(), 400);
    }

    if (!isset($payload['sensor_id']) || !isset($payload['start']) || !isset($payload['end']) || !isset($payload['data'])) {
        sendJsonError("Missing required fields: sensor_id, start, end, data", 400);
    }

    $sensor_id = $payload['sensor_id'];
    $start     = $payload['start'];
    $end       = $payload['end'];
    $rows      = $payload['data'];

    if (!is_array($rows)) {
        sendJsonError("'data' must be an array.", 400);
    }

    $sheetData = [
        ['Date', 'Time', 'Temperature (°C)', 'Humidity (%)', 'Status']
    ];

    foreach ($rows as $row) {
        $sheetData[] = [
            $row['date']        ?? '',
            $row['time']        ?? '',
            $row['temperature'] ?? '',
            $row['humidity']    ?? '',
            $row['status']      ?? 'Active'
        ];
    }

    $dataString = '';
    foreach ($sheetData as $row) {
        $dataString .= implode(',', $row);
    }
    $fileHash = hash('sha256', $dataString);

    $spreadsheet = new Spreadsheet();

    $dataSheet = $spreadsheet->getActiveSheet();
    $dataSheet->setTitle('Data');
    $dataSheet->fromArray($sheetData);

    $metaSheet = new Worksheet($spreadsheet, 'MetaData');
    $spreadsheet->addSheet($metaSheet);
    $metaSheet->setCellValue('A1', 'DataHash');
    $metaSheet->setCellValue('B1', $fileHash);
    $file_id = uniqid('file_', true);
    $metaSheet->setCellValue('A2', 'FileID');
    $metaSheet->setCellValue('B2', $file_id);
    $metaSheet->setCellValue('A3', 'SensorID');
    $metaSheet->setCellValue('B3', $sensor_id);
    $metaSheet->setCellValue('A4', 'DateRange');
    $metaSheet->setCellValue('B4', "$start to $end");
    $metaSheet->setSheetState(Worksheet::SHEETSTATE_VERYHIDDEN);

    $finalFilename = "sensor_{$sensor_id}_{$start}_to_{$end}.xlsx";

    try {
        $stmt = $pdo->prepare("
            INSERT INTO file_hashes (file_id, file_hash, filename, created_at)
            VALUES (:file_id, :file_hash, :filename, :created_at)
        ");
        $stmt->execute([
            ':file_id'    => $file_id,
            ':file_hash'  => $fileHash,
            ':filename'   => $finalFilename,
            ':created_at' => gmdate('Y-m-d\TH:i:s\Z'),
        ]);
    } catch (Throwable $logEx) {
        error_log("[generate_secure_download] DB logging error: " . $logEx->getMessage());
    }

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header("Content-Disposition: attachment; filename=\"$finalFilename\"");
    header('Cache-Control: max-age=0');

    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
} catch (Exception $e) {
    sendJsonError($e->getMessage());
}
?>
