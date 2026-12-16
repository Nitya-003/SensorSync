<?php
header('Content-Type: application/json');
echo json_encode([
    "status" => "success",
    "message" => "ESP8266 can reach this file!",
    "server" => $_SERVER['SERVER_NAME'],
    "method" => $_SERVER['REQUEST_METHOD']
]);
?>