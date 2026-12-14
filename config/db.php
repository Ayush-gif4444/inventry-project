
<?php

// ==========================================
// ENVIRONMENT & ERROR HANDLING
// ==========================================

// Load .env file (simple dotenv loader)
$envFile = __DIR__ . "/../.env";
if (is_file($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if (strpos($line, '#') === 0 || strpos($line, '=') === false) {
            continue;
        }
        list($key, $value) = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);
        // Strip surrounding quotes
        if (preg_match('/^"(.*?)"$/', $value, $m)) {
            $value = $m[1];
        } elseif (preg_match("/^'(.*?)'$/", $value, $m)) {
            $value = $m[1];
        }
        if (!isset($_ENV[$key]) && !getenv($key)) {
            putenv("$key=$value");
            $_ENV[$key] = $value;
        }
    }
}

// Production mode: disable error display, enable logging
$isProduction = getenv("APP_ENV") === "production";

if ($isProduction) {
    error_reporting(0);
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    ini_set('error_log', __DIR__ . "/../logs/php_errors.log");
} else {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
    ini_set('display_startup_errors', '1');
    ini_set('log_errors', '1');
}

// Load security helpers
require_once __DIR__ . "/security.php";

// ==========================================
// DATABASE CONNECTION
// ==========================================

$host = getenv("DB_HOST") ?: "127.0.0.1";
$port = (int)(getenv("DB_PORT") ?: 3306);
$username = getenv("DB_USERNAME") ?: "root";
$password = getenv("DB_PASSWORD") ?: "";
$database = getenv("DB_DATABASE") ?: "UniversityInventory";

$conn = new mysqli(
    $host,
    $username,
    $password,
    $database,
    $port
);

if ($conn->connect_error) {
    error_log("Database connection failed: " . $conn->connect_error);
    die("Database connection failed.");
}

$conn->set_charset("utf8mb4");

?>
