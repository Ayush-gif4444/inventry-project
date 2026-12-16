
<?php

// Start the session (only if not already active)
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

// Load config and security helpers
require_once __DIR__ . "/../config/db.php";

// Enforce HTTPS in production
enforceHTTPS();

// Check whether the user is logged in as an admin
if (
    !isset($_SESSION["user_id"]) ||
    !isset($_SESSION["role"]) ||
    $_SESSION["role"] !== "admin"
) {
    header("Location: ../login.php");
    exit();
}

// Check session timeout
if (isSessionExpired()) {
    $_SESSION = [];
    session_destroy();
    header("Location: ../login.php?expired=1");
    exit();
}

// Update session activity
updateSessionActivity();

// Check email verification
if (EMAIL_VERIFY_REQUIRED && empty($_SESSION['email_verified'])) {
    header("Location: ../verify-email.php");
    exit();
}

// Generate CSRF token for security
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

?>
