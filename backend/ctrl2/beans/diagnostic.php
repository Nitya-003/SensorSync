<?php
// diagnostic.php - Test script to diagnose fetch_history_all.php issues
// Place this in: C:\xampp\htdocs\lostdevs\backend\ctrl2\beans\diagnostic.php
// Access via: https://lostdevs.io/backend/ctrl2/beans/diagnostic.php

header('Content-Type: text/html; charset=utf-8');
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<h1>Diagnostic Report for fetch_history_all.php</h1>";
echo "<hr>";

// Test 1: PHP Version
echo "<h2>1. PHP Configuration</h2>";
echo "<p><strong>PHP Version:</strong> " . phpversion() . "</p>";
echo "<p><strong>Error Reporting:</strong> " . (error_reporting() ? "Enabled" : "Disabled") . "</p>";

// Test 2: Check if config.php exists
echo "<h2>2. Configuration File Check</h2>";
$config_path = __DIR__ . '/../../ctrl1/config.php';
echo "<p><strong>Looking for config.php at:</strong> <code>$config_path</code></p>";

if (file_exists($config_path)) {
    echo "<p style='color: green;'>✓ Config file EXISTS</p>";
    
    // Try to load it
    try {
        require_once $config_path;
        echo "<p style='color: green;'>✓ Config file loaded successfully</p>";
        
        // Check for required variables
        echo "<h3>Configuration Variables:</h3>";
        if (isset($supabase_url)) {
            echo "<p style='color: green;'>✓ \$supabase_url is set: <code>" . htmlspecialchars($supabase_url) . "</code></p>";
        } else {
            echo "<p style='color: red;'>✗ \$supabase_url is NOT set</p>";
        }
        
        if (isset($supabase_api_key)) {
            $masked_key = substr($supabase_api_key, 0, 10) . "..." . substr($supabase_api_key, -10);
            echo "<p style='color: green;'>✓ \$supabase_api_key is set: <code>$masked_key</code></p>";
        } else {
            echo "<p style='color: red;'>✗ \$supabase_api_key is NOT set</p>";
        }
        
    } catch (Exception $e) {
        echo "<p style='color: red;'>✗ Error loading config file: " . htmlspecialchars($e->getMessage()) . "</p>";
    }
} else {
    echo "<p style='color: red;'>✗ Config file DOES NOT EXIST</p>";
    echo "<p>Create the file at this location with your Supabase credentials.</p>";
}

// Test 3: Check cURL
echo "<h2>3. cURL Extension</h2>";
if (function_exists('curl_init')) {
    echo "<p style='color: green;'>✓ cURL is enabled</p>";
    $curl_version = curl_version();
    echo "<p><strong>cURL Version:</strong> " . $curl_version['version'] . "</p>";
} else {
    echo "<p style='color: red;'>✗ cURL is NOT enabled - Please enable it in php.ini</p>";
}

// Test 4: Test Supabase connection (if config exists)
if (isset($supabase_url) && isset($supabase_api_key)) {
    echo "<h2>4. Supabase Connection Test</h2>";
    
    // Simple test query
    $test_url = $supabase_url . "?select=*&limit=1";
    
    $ch = curl_init($test_url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "apikey: $supabase_api_key",
        "Authorization: Bearer $supabase_api_key",
        "Content-Type: application/json"
    ]);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    
    $response = curl_exec($ch);
    $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_error = curl_error($ch);
    curl_close($ch);
    
    echo "<p><strong>Test URL:</strong> <code>" . htmlspecialchars($test_url) . "</code></p>";
    echo "<p><strong>HTTP Status Code:</strong> $httpcode</p>";
    
    if ($response === false) {
        echo "<p style='color: red;'>✗ cURL Error: " . htmlspecialchars($curl_error) . "</p>";
    } elseif ($httpcode === 200 || $httpcode === 206) {
        echo "<p style='color: green;'>✓ Successfully connected to Supabase</p>";
        $data = json_decode($response, true);
        if (is_array($data)) {
            echo "<p>Received " . count($data) . " record(s) from database</p>";
        }
    } else {
        echo "<p style='color: red;'>✗ HTTP Error $httpcode</p>";
        echo "<p><strong>Response:</strong> <pre>" . htmlspecialchars($response) . "</pre></p>";
    }
}

// Test 5: Check file permissions
echo "<h2>5. File Permissions</h2>";
$fetch_file = __DIR__ . '/fetch_history_all.php';
if (file_exists($fetch_file)) {
    echo "<p style='color: green;'>✓ fetch_history_all.php exists</p>";
    if (is_readable($fetch_file)) {
        echo "<p style='color: green;'>✓ File is readable</p>";
    } else {
        echo "<p style='color: red;'>✗ File is NOT readable - Check permissions</p>";
    }
} else {
    echo "<p style='color: red;'>✗ fetch_history_all.php NOT found at: <code>$fetch_file</code></p>";
}

// Test 6: Check PHP error log
echo "<h2>6. Recent PHP Errors</h2>";
$error_log = ini_get('error_log');
if ($error_log && file_exists($error_log)) {
    echo "<p><strong>Error log location:</strong> <code>$error_log</code></p>";
    echo "<p>Check this file for recent errors</p>";
} else {
    echo "<p><strong>Default error log:</strong> Check C:\\xampp\\apache\\logs\\error.log</p>";
}

echo "<hr>";
echo "<h2>Summary</h2>";
echo "<p>If all tests pass above but you still get a 500 error, check the Apache error log for specific PHP errors.</p>";
echo "<p><strong>Next steps:</strong></p>";
echo "<ul>";
echo "<li>Ensure config.php has correct Supabase URL and API key</li>";
echo "<li>Verify your Supabase table name matches the URL</li>";
echo "<li>Check that your sensor has data for the requested date range</li>";
echo "<li>Review Apache error logs: C:\\xampp\\apache\\logs\\error.log</li>";
echo "</ul>";

?>