<?php
// db_config.php - Global Database Connection File

$host = 'localhost';
$port = '5432';                 
$dbname = 'postgres';     
$user = 'postgres';             
$password = 'Prateek@12';    

try {
    $dsn = "pgsql:host=$host;port=$port;dbname=$dbname";
    $pdo = new PDO($dsn, $user, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // THIS MUST REMAIN COMMENTED OUT:
    // echo "Connected to PostgreSQL successfully!";

} catch (PDOException $e) {
    error_log("Database connection failed: " . $e->getMessage());
    die(json_encode(['success' => false, 'error' => 'Database connection failed.']));
}
?>
