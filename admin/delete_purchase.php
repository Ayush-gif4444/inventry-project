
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

// Check purchase status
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

// Check whether purchase exists
if (!$purchase) {
    die("Purchase not found.");
}

// Prevent deletion of received purchases
if ($purchase["status"] === "received") {
    die("Received purchases cannot be deleted.");
}

// Delete pending or cancelled purchase
$stmt = $conn->prepare("
    DELETE FROM purchases
    WHERE purchase_id = ?
    AND status IN ('pending', 'cancelled')
");

$stmt->bind_param("i", $purchase_id);

if ($stmt->execute() && $stmt->affected_rows > 0) {

    $stmt->close();

    header("Location: purchases.php?success=deleted");
    exit();

}

$stmt->close();

die("Unable to delete purchase.");

?>
