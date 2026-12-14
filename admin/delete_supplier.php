
<?php

require_once __DIR__ . "/auth.php";
require_once __DIR__ . "/../config/db.php";

// Allow deletion only through POST
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: suppliers.php");
    exit();
}

// Validate CSRF token
if (
    !isset($_POST["csrf_token"]) ||
    !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])
) {
    die("Invalid security token. Please go back and try again.");
}

// Validate supplier ID
$supplierId = filter_input(INPUT_POST, "supplier_id", FILTER_VALIDATE_INT);

if (!$supplierId || $supplierId <= 0) {
    header("Location: suppliers.php?error=invalid_id");
    exit();
}

// Delete supplier using a prepared statement
try {
    $stmt = $conn->prepare(
        "DELETE FROM suppliers WHERE supplier_id = ?"
    );

    $stmt->bind_param("i", $supplierId);
    $stmt->execute();

    if ($stmt->affected_rows > 0) {
        $stmt->close();
        header("Location: suppliers.php?success=deleted");
        exit();
    }

    $stmt->close();

    header("Location: suppliers.php?error=not_found");
    exit();

} catch (mysqli_sql_exception $e) {
    error_log("Supplier deletion failed: " . $e->getMessage());

    header("Location: suppliers.php?error=delete_failed");
    exit();
}

?>
