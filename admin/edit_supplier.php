
<?php

require_once __DIR__ . "/auth.php";
require_once __DIR__ . "/../config/db.php";

$error = "";

// Get supplier ID
$supplier_id = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $supplier_id = filter_input(INPUT_POST, "supplier_id", FILTER_VALIDATE_INT);

    // Verify CSRF token
    if (
        !isset($_POST["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])
    ) {
        die("Invalid security token.");
    }

    $supplier_name = trim($_POST["supplier_name"] ?? "");
    $contact_person = trim($_POST["contact_person"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $phone = trim($_POST["phone"] ?? "");
    $address = trim($_POST["address"] ?? "");
    $status = $_POST["status"] ?? "";

    if (!$supplier_id || $supplier_id <= 0) {
        $error = "Invalid supplier ID.";
    } elseif ($supplier_name === "") {
        $error = "Supplier name is required.";
    } elseif ($email !== "" && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    } elseif (!in_array($status, ["active", "inactive"], true)) {
        $error = "Invalid supplier status.";
    } else {

        $sql = "UPDATE suppliers
                SET supplier_name = ?,
                    contact_person = ?,
                    email = ?,
                    phone = ?,
                    address = ?,
                    status = ?
                WHERE supplier_id = ?";

        $stmt = $conn->prepare($sql);

        if (!$stmt) {
            error_log($conn->error);
            $error = "Database error. Please try again.";
        } else {
            $stmt->bind_param(
                "ssssssi",
                $supplier_name,
                $contact_person,
                $email,
                $phone,
                $address,
                $status,
                $supplier_id
            );

            if ($stmt->execute()) {
                $stmt->close();

                header("Location: suppliers.php?success=updated");
                exit();
            } else {
                error_log($stmt->error);
                $error = "Unable to update supplier.";
                $stmt->close();
            }
        }
    }
}

// Validate supplier ID
if (!$supplier_id || $supplier_id <= 0) {
    die("Invalid supplier ID.");
}

// Fetch existing supplier information
$stmt = $conn->prepare(
    "SELECT * FROM suppliers WHERE supplier_id = ?"
);

$stmt->bind_param("i", $supplier_id);
$stmt->execute();

$result = $stmt->get_result();
$supplier = $result->fetch_assoc();

$stmt->close();

if (!$supplier) {
    die("Supplier not found.");
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Edit Supplier | STORA</title>

    <style>
        body {
            font-family: Arial, sans-serif;
            background: #f4f6f9;
            padding: 30px;
        }

        .container {
            max-width: 650px;
            margin: auto;
            background: white;
            padding: 30px;
            border-radius: 10px;
        }

        h1 {
            color: #243b55;
        }

        label {
            display: block;
            margin-top: 15px;
            font-weight: bold;
        }

        input, textarea, select {
            width: 100%;
            padding: 11px;
            margin-top: 7px;
            border: 1px solid #ccc;
            border-radius: 5px;
            box-sizing: border-box;
        }

        button {
            margin-top: 20px;
            padding: 12px 20px;
            background: #0d6efd;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
        }

        .error {
            color: red;
        }

        .back {
            display: inline-block;
            margin-top: 20px;
        }
    </style>

</head>

<body>

<div class="container">

    <h1>Edit Supplier</h1>

    <?php if ($error !== "") { ?>
        <p class="error">
            <?= htmlspecialchars($error) ?>
        </p>
    <?php } ?>

    <form method="POST">

        <input type="hidden"
               name="csrf_token"
               value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>">

        <input type="hidden"
               name="supplier_id"
               value="<?= htmlspecialchars($supplier["supplier_id"]) ?>">

        <label>Supplier Name *</label>

        <input type="text"
               name="supplier_name"
               maxlength="150"
               value="<?= htmlspecialchars($supplier["supplier_name"]) ?>"
               required>

        <label>Contact Person</label>

        <input type="text"
               name="contact_person"
               maxlength="100"
               value="<?= htmlspecialchars($supplier["contact_person"] ?? "") ?>">

        <label>Email</label>

        <input type="email"
               name="email"
               maxlength="150"
               value="<?= htmlspecialchars($supplier["email"] ?? "") ?>">

        <label>Phone</label>

        <input type="text"
               name="phone"
               maxlength="20"
               value="<?= htmlspecialchars($supplier["phone"] ?? "") ?>">

        <label>Address</label>

        <textarea name="address" rows="4"><?= htmlspecialchars($supplier["address"] ?? "") ?></textarea>

        <label>Status</label>

        <select name="status">
            <option value="active"
                <?= $supplier["status"] === "active" ? "selected" : "" ?>>
                Active
            </option>

            <option value="inactive"
                <?= $supplier["status"] === "inactive" ? "selected" : "" ?>>
                Inactive
            </option>
        </select>

        <button type="submit">Update Supplier</button>

    </form>

    <a href="suppliers.php" class="back">
        ← Back to Suppliers
    </a>

</div>

</body>
</html>
