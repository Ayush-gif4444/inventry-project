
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
// DATABASE CONNECTION (PDO + SSL/TLS)
// ==========================================
// TiDB Cloud requires secure connections. Insecure transport is prohibited.

$host     = getenv("DB_HOST")     ?: "127.0.0.1";
$port     = (int)(getenv("DB_PORT") ?: 3307);
$username = getenv("DB_USERNAME") ?: "root";
$password = getenv("DB_PASSWORD") ?: "";
$database = getenv("DB_DATABASE") ?: "UniversityInventory";
$sslCa    = getenv("DB_SSL_CA")   ?: ""; // Path to TiDB Cloud CA certificate (optional)

// TiDB Cloud (and any remote host) requires SSL/TLS
$isTiDBCloud = (stripos($host, 'tidbcloud.com') !== false);

// System CA bundle paths for TiDB Cloud Let's Encrypt certificates
$systemCaPaths = [
    "/etc/ssl/cert.pem",                          // macOS / Alpine
    "/etc/ssl/certs/ca-certificates.crt",         // Debian / Ubuntu / Arch
    "/etc/pki/tls/certs/ca-bundle.crt",           // RedHat / Fedora / CentOS
    "/etc/ssl/ca-bundle.pem",                     // OpenSUSE
];

// Determine the CA file to use for SSL verification
$resolvedSslCa = "";
if (!empty($sslCa) && is_file($sslCa)) {
    // User-provided CA certificate takes precedence
    $resolvedSslCa = $sslCa;
} elseif ($isTiDBCloud) {
    // For TiDB Cloud, try system CA bundles (TiDB Cloud uses Let's Encrypt ISRG Root X1)
    foreach ($systemCaPaths as $caPath) {
        if (is_file($caPath)) {
            $resolvedSslCa = $caPath;
            break;
        }
    }
}

try {
    $dsn = "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4";

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    // Set SSL CA if we have one
    if (!empty($resolvedSslCa)) {
        $sslCaConstant = defined('Pdo\Mysql::ATTR_SSL_CA')
            ? 'Pdo\Mysql::ATTR_SSL_CA'
            : 'PDO::MYSQL_ATTR_SSL_CA';
        $options[constant($sslCaConstant)] = $resolvedSslCa;
    }

    if ($isTiDBCloud) {
        // Require SSL for TiDB Cloud.
        // If we have a CA bundle (system or user-provided via DB_SSL_CA),
        // verify the server certificate. Otherwise (e.g. Windows without
        // a downloaded cert), connect with SSL encryption but skip
        // server cert verification so the app still works out of the box.
        $sslVerifyConstant = defined('Pdo\Mysql::ATTR_SSL_VERIFY_SERVER_CERT')
            ? 'Pdo\Mysql::ATTR_SSL_VERIFY_SERVER_CERT'
            : 'PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT';
        $options[constant($sslVerifyConstant)] = !empty($resolvedSslCa);
    }

    $pdo = new PDO($dsn, $username, $password, $options);
} catch (PDOException $e) {
    error_log("Database connection failed: " . $e->getMessage());
    $msg = $isProduction ? "Database connection failed." : "Database connection failed: " . $e->getMessage();
    die($msg);
}

// ==========================================
// mysqli-compatibility wrapper over PDO
// ==========================================
// Allows the rest of the application to keep using $conn->prepare(), ->query(),
// ->bind_param(), ->get_result(), ->fetch_assoc(), ->num_rows, ->close(), etc.

class DbResultCompat {
    /** @var array */
    private $rows = [];
    /** @var int */
    private $index = 0;
    /** @var int */
    public $num_rows = 0;

    public function __construct($pdoStatement) {
        $this->rows = $pdoStatement->fetchAll(PDO::FETCH_ASSOC);
        $this->num_rows = count($this->rows);
    }

    public function fetch_assoc(): ?array {
        if ($this->index < count($this->rows)) {
            return $this->rows[$this->index++];
        }
        return null;
    }
}

class DbStmtCompat {
    /** @var \PDOStatement */
    private $stmt;
    /** @var \PDO */
    private $pdo;
    /** @var DbResultCompat|null */
    private $result = null;
    /** @var int */
    public $num_rows = 0;
    /** @var int|null */
    public $insert_id = null;
    /** @var int|null */
    public $affected_rows = null;

    public function __construct(\PDOStatement $stmt, \PDO $pdo) {
        $this->stmt = $stmt;
        $this->pdo = $pdo;
    }

    /** Bind parameters (mysqli-style: "s"=string, "i"=int, "d"=double, "b"=blob) */
    public function bind_param(string $types, ...$vars): void {
        $typeMap = [
            's' => PDO::PARAM_STR,
            'i' => PDO::PARAM_INT,
            'd' => PDO::PARAM_STR,
            'b' => PDO::PARAM_LOB,
        ];
        foreach ($vars as $i => $var) {
            $type = $typeMap[$types[$i] ?? 's'] ?? PDO::PARAM_STR;
            $this->stmt->bindValue($i + 1, $var, $type);
        }
    }

    public function execute(): bool {
        $ok = $this->stmt->execute();
        $this->num_rows = (int)$this->stmt->rowCount();
        $this->affected_rows = $this->num_rows;
        $this->insert_id = $ok ? (int)$this->pdo->lastInsertId() : null;
        return $ok;
    }

    public function get_result(): DbResultCompat {
        if ($this->result === null) {
            $this->result = new DbResultCompat($this->stmt);
        }
        return $this->result;
    }

    public function fetch_assoc(): ?array {
        return $this->stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function close(): void {
        $this->stmt = null;
        $this->result = null;
    }
}

class DbConnCompat {
    /** @var \PDO */
    private $pdo;
    /** @var string|null */
    public $connect_error = null;
    /** @var string|null */
    public $error = null;

    public function __construct(\PDO $pdo) {
        $this->pdo = $pdo;
    }

    public function prepare(string $sql): DbStmtCompat {
        return new DbStmtCompat($this->pdo->prepare($sql), $this->pdo);
    }

    public function query(string $sql): ?DbResultCompat {
        try {
            $stmt = $this->pdo->query($sql);
            return $stmt ? new DbResultCompat($stmt) : null;
        } catch (\PDOException $e) {
            $this->error = $e->getMessage();
            error_log("STORA SQL error: " . $this->error);
            return null;
        }
    }

    public function close(): void {
        $this->pdo = null;
    }

    public function set_charset(string $charset): void {
        // Charset is set via DSN; kept for compatibility.
    }
}

$conn = new DbConnCompat($pdo);

?> 
