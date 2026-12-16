<?php
ini_set('display_errors', '0');
error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);

$sessDir = __DIR__ . '/../.sessions';
if (!is_dir($sessDir)) {
    @mkdir($sessDir, 0777, true);
}
if (is_dir($sessDir) && is_writable($sessDir)) {
    session_save_path($sessDir);
}
session_start();

// --- CORS Headers ---
$allowed_origins = [
    'http://localhost:5173',
    'http://localhost:5174',
    'http://127.0.0.1:5173',
    'http://127.0.0.1:5174',
    'https://lostdevs.io'
];

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';

if (in_array($origin, $allowed_origins)) {
    header("Access-Control-Allow-Origin: $origin");
    header("Access-Control-Allow-Credentials: true");
} elseif ($origin !== '') {
    header("Access-Control-Allow-Origin: $origin");
    header("Access-Control-Allow-Credentials: true");
} else {
    header("Access-Control-Allow-Origin: *");
}

header("Access-Control-Allow-Headers: Content-Type");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

require __DIR__ . '/../db_config.php';

function hashPassword($password) {
    return password_hash($password, PASSWORD_BCRYPT);
}
function verifyPassword($password, $hash) {
    return password_verify($password, $hash);
}
function generateToken($length = 24) {
    return bin2hex(random_bytes($length));
}

$action = $_POST['action'] ?? '';
$email = trim($_POST['email'] ?? '');
$password = $_POST['password'] ?? '';
$fullName = trim($_POST['fullName'] ?? '');

if ($action === 'register') {
    if (!$email || !$password) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Missing parameters']);
        exit;
    }

    try {
        $stmt = $pdo->prepare("SELECT id FROM users WHERE LOWER(email) = LOWER(:email) LIMIT 1");
        $stmt->execute([':email' => $email]);
        if ($stmt->fetch()) {
            http_response_code(409);
            echo json_encode(['success' => false, 'error' => 'Email already exists']);
            exit;
        }

        $password_hash = hashPassword($password);
        $now = gmdate('Y-m-d\TH:i:s\Z');

        $stmt = $pdo->prepare(
            "INSERT INTO users (email, password_hash, full_name, role, created_at, updated_at, is_active, login_attempts)
             VALUES (:email, :password_hash, :full_name, 'user', :created_at, :updated_at, 1, 0)"
        );
        $stmt->execute([
            ':email' => $email,
            ':password_hash' => $password_hash,
            ':full_name' => $fullName,
            ':created_at' => $now,
            ':updated_at' => $now,
        ]);
        $newId = $pdo->lastInsertId();

        $_SESSION['user'] = ['id' => $newId, 'email' => $email, 'name' => $fullName, 'role' => 'user'];
        echo json_encode(['success' => true, 'id' => $newId, 'email' => $email, 'name' => $fullName, 'role' => 'user']);
    } catch (PDOException $e) {
        error_log('auth register error: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Registration failed']);
    }
    exit;
}

if ($action === 'login') {
    if (!$email || !$password) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Missing parameters']);
        exit;
    }

    try {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE LOWER(email) = LOWER(:email) LIMIT 1");
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user) {
            http_response_code(401);
            echo json_encode(['success' => false, 'error' => 'Invalid credentials']);
            exit;
        }
        if (!(int)$user['is_active']) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Account is inactive']);
            exit;
        }

        if (!verifyPassword($password, $user['password_hash'])) {
            $attempts = ((int)($user['login_attempts'] ?? 0)) + 1;
            $now = gmdate('Y-m-d\TH:i:s\Z');
            $upd = $pdo->prepare(
                "UPDATE users SET login_attempts = :attempts, last_failed_login = :now, updated_at = :now2 WHERE id = :id"
            );
            $upd->execute([':attempts' => $attempts, ':now' => $now, ':now2' => $now, ':id' => $user['id']]);

            http_response_code(401);
            echo json_encode(['success' => false, 'error' => 'Invalid credentials']);
            exit;
        }

        $now = gmdate('Y-m-d\TH:i:s\Z');
        $upd = $pdo->prepare(
            "UPDATE users SET last_login = :now, login_attempts = 0, updated_at = :now2 WHERE id = :id"
        );
        $upd->execute([':now' => $now, ':now2' => $now, ':id' => $user['id']]);

        $role = strtolower($user['role'] ?? 'user');
        $_SESSION['user'] = [
            'id' => $user['id'],
            'email' => $user['email'],
            'name' => $user['full_name'],
            'role' => $role
        ];
        echo json_encode([
            'success' => true,
            'id' => $user['id'],
            'email' => $user['email'],
            'name' => $user['full_name'],
            'role' => $role,
            'last_login' => $now
        ]);
    } catch (PDOException $e) {
        error_log('auth login error: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Login failed']);
    }
    exit;
}

if ($action === 'logout') {
    session_unset();
    session_destroy();
    echo json_encode(['success' => true]);
    exit;
}

if ($action === 'forgot') {
    if (!$email) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Missing email']);
        exit;
    }

    try {
        $stmt = $pdo->prepare("SELECT id FROM users WHERE LOWER(email) = LOWER(:email) LIMIT 1");
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user) {
            $reset_token = generateToken(24);
            $reset_expiry = gmdate('Y-m-d\TH:i:s\Z', time() + 60 * 60 * 2);

            $upd = $pdo->prepare(
                "UPDATE users SET reset_token = :token, reset_token_expiry = :expiry, updated_at = :now WHERE id = :id"
            );
            $upd->execute([
                ':token' => $reset_token,
                ':expiry' => $reset_expiry,
                ':now' => gmdate('Y-m-d\TH:i:s\Z'),
                ':id' => $user['id'],
            ]);

            $reset_link = "http://localhost:8000/lostdevs/backend/ctrl2/reset.html?token=" . urlencode($reset_token);
            $subject = "Reset Your SensorSync Portal Password";
            $message = "Hello,\n\nTo reset your password, click the link below:\n\n$reset_link\n\nThis link will expire in 2 hours.\n\nRegards,\nSensorSync Portal";
            $headers = "From: no-reply@lostdevs.io\r\n";
            @mail($email, $subject, $message, $headers);
        }

        echo json_encode([
            'success' => true,
            'message' => 'If this email exists, a reset link will be sent to it.'
        ]);
    } catch (PDOException $e) {
        error_log('auth forgot error: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Could not process request']);
    }
    exit;
}

if ($action === 'reset') {
    $token = $_POST['token'] ?? '';
    $newPassword = $_POST['newPassword'] ?? '';
    if (!$token || !$newPassword) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Missing token or password']);
        exit;
    }

    try {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE reset_token = :token LIMIT 1");
        $stmt->execute([':token' => $token]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Invalid or expired reset link.']);
            exit;
        }

        $now = gmdate('Y-m-d\TH:i:s\Z');
        if (empty($user['reset_token_expiry']) || $user['reset_token_expiry'] < $now) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Reset link has expired.']);
            exit;
        }

        $password_hash = hashPassword($newPassword);
        $upd = $pdo->prepare(
            "UPDATE users SET password_hash = :hash, reset_token = NULL, reset_token_expiry = NULL, updated_at = :now WHERE id = :id"
        );
        $upd->execute([':hash' => $password_hash, ':now' => $now, ':id' => $user['id']]);

        echo json_encode(['success' => true, 'message' => 'Password reset successful! You can now log in.']);
    } catch (PDOException $e) {
        error_log('auth reset error: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Failed to update password.']);
    }
    exit;
}

http_response_code(400);
echo json_encode(['success' => false, 'error' => 'Invalid action']);
?>
