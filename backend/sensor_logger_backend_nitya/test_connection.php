<?php
// ========================================================================================================================
// SCRIPT NAME : test_connection.php — Connection Identity Verifier
// PURPOSE     : Confirms the backend's PDO connection is actually talking to 'sensor_logger_nitya' (and no other
//               database) by running the exact check requested:
//                   SELECT current_database(), current_user;
// USAGE       : Place this file next to api.php / db_config_nitya.php (i.e. inside
//               sensor_logger_backend_keshav/), then open it directly in a browser or hit it with curl:
//                   https://lostdevs.io/sensor_logger_backend_keshav/test_connection.php
// NOTE        : This file does not modify any schema, table, or API logic — it only reads connection identity.
// ========================================================================================================================

header('Content-Type: application/json');

// Reuses the SAME dedicated connection file api.php already relies on, so this test verifies the exact
// connection every real API request would get — not a separate, hand-rolled one.
require_once __DIR__ . '/db_config_nitya.php';

// If we got this far, db_config_nitya.php's own hard identity guard already passed —
// but we still run the person's exact requested query here, explicitly, for a visible confirmation.
try {
    $stmt = $pdo->query('SELECT current_database() AS current_database, current_user AS current_user');
    $result = $stmt->fetch(PDO::FETCH_ASSOC);

    $expectedDb = 'sensor_logger_nitya';
    $isCorrectDb = isset($result['current_database']) && $result['current_database'] === $expectedDb;

    http_response_code($isCorrectDb ? 200 : 500);
    echo json_encode([
        "success"            => $isCorrectDb,
        "message"            => $isCorrectDb
            ? "Connected correctly to '$expectedDb'."
            : "WARNING: Connected to the wrong database!",
        "current_database"   => $result['current_database'] ?? null,
        "current_user"       => $result['current_user'] ?? null,
        "expected_database"  => $expectedDb,
    ], JSON_PRETTY_PRINT);

} catch (PDOException $e) {
    error_log("test_connection.php query error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Failed to run identity check query.",
        "detail"  => $e->getMessage()
    ], JSON_PRETTY_PRINT);
}
?>