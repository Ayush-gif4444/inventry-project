
<?php
require_once __DIR__ . "/auth.php";
require_once __DIR__ . "/../config/db.php";

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Verify CSRF token
    if (
        !isset($_POST["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])
    ) {
        die("Invalid security token.");
    }

    // Get form data
    $supplier_name = trim($_POST["supplier_name"] ?? "");
    $contact_person = trim($_POST["contact_person"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $phone = trim($_POST["phone"] ?? "");
    $address = trim($_POST["address"] ?? "");

    if ($supplier_name === "") {
        $error = "Supplier name is required.";
    } elseif (
        $email !== "" &&
        !filter_var($email, FILTER_VALIDATE_EMAIL)
    ) {
        $error = "Please enter a valid email address.";
    } else {

        $sql = "INSERT INTO suppliers
                (supplier_name, contact_person, email, phone, address)
                VALUES (?, ?, ?, ?, ?)";

        $stmt = $conn->prepare($sql);

        if (!$stmt) {
            $error = "Database error. Please try again.";
            error_log($conn->error);
        } else {
            $stmt->bind_param(
                "sssss",
                $supplier_name,
                $contact_person,
                $email,
                $phone,
                $address
            );

            if ($stmt->execute()) {
                header("Location: suppliers.php?success=added");
                exit();
            } else {
                $error = "Unable to add supplier.";
                error_log($stmt->error);
            }

            $stmt->close();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Add Supplier | STORA</title>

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

        input, textarea {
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
            background: #198754;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
        }

        .error {
            color: red;
            margin-bottom: 15px;
        }

        .back {
            display: inline-block;
            margin-top: 20px;
        }
    </style>
</head>

<body>

<div class="container">

    <h1>Add New Supplier</h1>

    <?php if ($error !== "") { ?>
        <p class="error">
            <?= htmlspecialchars($error) ?>
        </p>
    <?php } ?>

    <form method="POST">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>"
        >

        <label>Supplier Name *</label>
        <input type="text" name="supplier_name"
               maxlength="150" required>

        <label>Contact Person</label>
        <input type="text" name="contact_person"
               maxlength="100">

        <label>Email</label>
        <input type="email" name="email"
               maxlength="150">

        <label>Phone</label>
        <input type="text" name="phone"
               maxlength="20">

        <label>Address</label>
        <textarea name="address" rows="4"></textarea>

        <button type="submit">Save Supplier</button>

    </form>

    <a href="suppliers.php" class="back">
        ← Back to Suppliers
    </a>

</div>

</body>
</html>
