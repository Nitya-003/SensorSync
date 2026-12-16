<?php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
header('Content-Type: application/json');

// Static sensor list to mock the API response
// 'DHT11' expected by rtdbms.php
$sensors = [
    [
        "id" => 1,
        //"name" => "Environmental Sensor - Lab 1",
        "name" => "DHT11 Sensor",
        "type" => "DHT11",
        "location" => "Server Room"
    ],

    // [
    //     "id" => 2,
    //     //"name" => "Environmental Sensor - Lab 2",
    //     "name" => "HTU21D Sensor",
    //     "type" => "HTU21D",
    //     "location" => "Server Room"
    // ],

    [
        "id" => 2,
        //"name" => "Environmental Sensor - Lab 2",
        "name" => "HTU2X Sensor",
        "type" => "HTU2X",
        "location" => "Server Room"
    ],


    [
        "id" => 3,
        //"name" => "Environmental Sensor - Lab 3",
        "name" => "AHT10 Sensor",
        "type" => "AHT10",
        "location" => "Server Room"
    ],

    [
        "id" => 4,
        //"name" => "Environmental Sensor - Lab 2",
        "name" => "BME280 Sensor",
        "type" => "BME280",
        "location" => "Server Room"
    ]
];

echo json_encode($sensors);
?>