
<?php

session_start();

// Clear remember me cookie and token from database
if (isset($_SESSION["user_id"])) {
    require_once __DIR__ . "/config/db.php";

    // Clear remember token in database
    $stmt = $conn->prepare("UPDATE users SET remember_token = NULL WHERE user_id = ?");
    $stmt->bind_param("i", $_SESSION["user_id"]);
    $stmt->execute();
    $stmt->close();
    $conn->close();

    // Clear remember me cookie
    if (isset($_COOKIE["remember_token"])) {
        setcookie("remember_token", "", time() - 3600, "/", "", true, true);
    }
}

// Clear session
$_SESSION = [];
session_destroy();

header("Location: login.php");
exit();
