
<?php

require_once __DIR__ . "/auth.php";
require_once __DIR__ . "/../config/db.php";

// Get supplier ID
$supplierId = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$supplierId || $supplierId <= 0) {
    die("Invalid supplier ID.");
}

// Fetch supplier details
$stmt = $conn->prepare(
    "SELECT * FROM suppliers WHERE supplier_id = ?"
);

$stmt->bind_param("i", $supplierId);
$stmt->execute();

$result = $stmt->get_result();

if ($result->num_rows === 0) {
    die("Supplier not found.");
}

$supplier = $result->fetch_assoc();

$stmt->close();

// Helper for safe output
function safeValue($value) {
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Supplier Details | STORA</title>

    <style>

        body {
            font-family: Arial, sans-serif;
            background: #f4f6f9;
            padding: 30px;
        }

        .container {
            max-width: 850px;
            margin: auto;
            background: white;
            padding: 30px;
            border-radius: 10px;
        }

        h1 {
            color: #243b55;
            margin-bottom: 10px;
        }

        .description {
            color: #666;
            margin-bottom: 25px;
        }

        .details-table {
            width: 100%;
            border-collapse: collapse;
        }

        .details-table td {
            padding: 15px;
            border: 1px solid #ddd;
        }

        .details-table td:first-child {
            width: 35%;
            font-weight: bold;
            background: #f8f9fa;
        }

        .active {
            color: green;
            font-weight: bold;
        }

        .inactive {
            color: red;
            font-weight: bold;
        }

        .back-btn,
        .edit-btn {
            display: inline-block;
            padding: 10px 16px;
            margin-top: 20px;
            margin-right: 8px;
            color: white;
            text-decoration: none;
            border-radius: 5px;
        }

        .back-btn {
            background: #6c757d;
        }

        .back-btn:hover {
            background: #5c636a;
        }

        .edit-btn {
            background: #0d6efd;
        }

        .edit-btn:hover {
            background: #0b5ed7;
        }

    </style>

</head>

<body>

<div class="container">

    <h1>Supplier Details</h1>

    <p class="description">
        Complete information about this supplier.
    </p>

    <table class="details-table">

        <tr>
            <td>Supplier ID</td>
            <td><?= safeValue($supplier['supplier_id']) ?></td>
        </tr>

        <tr>
            <td>Supplier Name</td>
            <td><?= safeValue($supplier['supplier_name']) ?></td>
        </tr>

        <tr>
            <td>Contact Person</td>
            <td><?= safeValue($supplier['contact_person']) ?: 'Not provided' ?></td>
        </tr>

        <tr>
            <td>Email</td>
            <td><?= safeValue($supplier['email']) ?: 'Not provided' ?></td>
        </tr>

        <tr>
            <td>Phone</td>
            <td><?= safeValue($supplier['phone']) ?: 'Not provided' ?></td>
        </tr>

        <tr>
            <td>Address</td>
            <td><?= nl2br(safeValue($supplier['address'])) ?: 'Not provided' ?></td>
        </tr>

        <tr>
            <td>Status</td>
            <td class="<?= safeValue($supplier['status']) ?>">
                <?= safeValue(ucfirst($supplier['status'])) ?>
            </td>
        </tr>

        <tr>
            <td>Created At</td>
            <td><?= safeValue($supplier['created_at']) ?></td>
        </tr>

        <tr>
            <td>Last Updated</td>
            <td><?= safeValue($supplier['updated_at']) ?></td>
        </tr>

    </table>

    <a href="suppliers.php" class="back-btn">
        Back to Suppliers
    </a>

    <a
        href="edit_supplier.php?id=<?= (int)$supplier['supplier_id'] ?>"
        class="edit-btn">
        Edit Supplier
    </a>

</div>

</body>
</html>
