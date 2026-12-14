
<?php

require_once __DIR__ . "/auth.php";
require_once __DIR__ . "/../config/db.php";

// Only allow POST requests
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    die("Invalid request method.");
}

// Verify CSRF token
if (
    !isset($_POST["csrf_token"]) ||
    !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])
) {
    die("Invalid security token.");
}

// Validate purchase ID
if (
    !isset($_POST["purchase_id"]) ||
    !ctype_digit($_POST["purchase_id"])
) {
    die("Invalid purchase ID.");
}

$purchase_id = (int) $_POST["purchase_id"];

// Cancel only pending purchases
$stmt = $conn->prepare("
    UPDATE purchases
    SET status = 'cancelled'
    WHERE purchase_id = ?
    AND status = 'pending'
");

$stmt->bind_param("i", $purchase_id);

if (!$stmt->execute()) {
    die("Error cancelling purchase.");
}

if ($stmt->affected_rows > 0) {
    $stmt->close();

    header("Location: purchases.php?success=cancelled");
    exit();
}

$stmt->close();

// Check why the purchase was not cancelled
$stmt = $conn->prepare("
    SELECT status
    FROM purchases
    WHERE purchase_id = ?
");

$stmt->bind_param("i", $purchase_id);
$stmt->execute();

$result = $stmt->get_result();
$purchase = $result->fetch_assoc();
$stmt->close();

if (!$purchase) {
    die("Purchase not found.");
}

if ($purchase["status"] === "received") {
    die("Received purchases cannot be cancelled.");
}

if ($purchase["status"] === "cancelled") {
    header("Location: purchases.php?success=already_cancelled");
    exit();
}

die("Unable to cancel this purchase.");

?>
