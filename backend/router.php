<?php
// router.php — Built-in PHP dev server router for SensorSync
// Usage: php -S 127.0.0.1:8000 router.php (from E:\SensorSync\backend\backend)
// Maps both /lostdevs/backend/... and /backend/... and /... to this directory.

$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$rel = $uri;

if (strpos($rel, '/lostdevs/backend/') === 0) {
    $rel = substr($rel, strlen('/lostdevs/backend'));
} elseif (strpos($rel, '/backend/') === 0) {
    $rel = substr($rel, strlen('/backend'));
}

$rel = '/' . ltrim($rel, '/');
$target = __DIR__ . str_replace('/', DIRECTORY_SEPARATOR, $rel);

// Case-insensitive fallback (e.g. sensorlist.php -> Sensorlist.php)
if (!is_file($target)) {
    $dir = dirname($target);
    $base = strtolower(basename($target));
    if (is_dir($dir)) {
        foreach (scandir($dir) as $entry) {
            if (strtolower($entry) === $base && is_file($dir . DIRECTORY_SEPARATOR . $entry)) {
                $target = $dir . DIRECTORY_SEPARATOR . $entry;
                break;
            }
        }
    }
}

if (is_file($target)) {
    $ext = strtolower(pathinfo($target, PATHINFO_EXTENSION));
    if ($ext === 'php') {
        chdir(dirname($target));
        include $target;
        return true;
    }
    if ($ext === 'ttl') {
        header('Content-Type: text/turtle; charset=utf-8');
        readfile($target);
        return true;
    }
    return false;
}

http_response_code(404);
header('Content-Type: application/json');
echo json_encode(['success' => false, 'error' => 'Endpoint not found: ' . $uri]);
return true;
?>
