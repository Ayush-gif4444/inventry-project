
<?php

require_once __DIR__ . "/auth.php";
require_once __DIR__ . "/../config/db.php";

// Fetch all suppliers
$sql = "SELECT * FROM suppliers ORDER BY supplier_id DESC";
$result = $conn->query($sql);

if (!$result) {
    die("Error fetching suppliers: " . $conn->error);
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Supplier Management | STORA</title>

    <style>

        body {
            font-family: Arial, sans-serif;
            background: #f4f6f9;
            padding: 30px;
        }

        .container {
            max-width: 1100px;
            margin: auto;
            background: white;
            padding: 25px;
            border-radius: 10px;
        }

        h1 {
            color: #243b55;
        }

        .add-btn {
            display: inline-block;
            background: #198754;
            color: white;
            padding: 10px 15px;
            text-decoration: none;
            border-radius: 5px;
            margin-bottom: 20px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th, td {
            padding: 12px;
            border: 1px solid #ddd;
            text-align: left;
        }

        th {
            background: #243b55;
            color: white;
        }

        .active {
            color: green;
            font-weight: bold;
        }

        .inactive {
            color: red;
            font-weight: bold;
        }

        .details-btn {
            display: inline-block;
            background: #198754;
            color: white;
            padding: 7px 12px;
            text-decoration: none;
            border-radius: 5px;
        }

        .details-btn:hover {
            background: #146c43;
        }

        .edit-btn {
            display: inline-block;
            background: #0d6efd;
            color: white;
            padding: 7px 12px;
            text-decoration: none;
            border-radius: 5px;
        }

        .edit-btn:hover {
            background: #0b5ed7;
        }

        .delete-btn {
            display: inline-block;
            background: #dc3545;
            color: white;
            padding: 7px 12px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
        }

        .delete-btn:hover {
            background: #bb2d3b;
        }

    </style>

</head>

<body>

<div class="container">

    <h1>Supplier Management</h1>

    <p>Manage university suppliers and their information.</p>

    <a href="add_supplier.php" class="add-btn">
        + Add New Supplier
    </a>

    <table>

        <tr>
            <th>ID</th>
            <th>Supplier Name</th>
            <th>Contact Person</th>
            <th>Email</th>
            <th>Phone</th>
            <th>Address</th>
            <th>Status</th>
            <th>Action</th>
        </tr>

        <?php if ($result->num_rows > 0) { ?>

            <?php while ($row = $result->fetch_assoc()) { ?>

                <tr>

                    <td>
                        <?= htmlspecialchars($row['supplier_id']) ?>
                    </td>

                    <td>
                        <?= htmlspecialchars($row['supplier_name']) ?>
                    </td>

                    <td>
                        <?= htmlspecialchars($row['contact_person'] ?? '') ?>
                    </td>

                    <td>
                        <?= htmlspecialchars($row['email'] ?? '') ?>
                    </td>

                    <td>
                        <?= htmlspecialchars($row['phone'] ?? '') ?>
                    </td>

                    <td>
                        <?= htmlspecialchars($row['address'] ?? '') ?>
                    </td>

                    <td class="<?= htmlspecialchars($row['status']) ?>">
                        <?= htmlspecialchars(ucfirst($row['status'])) ?>
                    </td>

                    <td>

                        <!-- View Details Button -->
                        <a
                            href="supplier_details.php?id=<?= (int)$row['supplier_id'] ?>"
                            class="details-btn">
                            Details
                        </a>

                        <!-- Edit Button -->
                        <a
                            href="edit_supplier.php?id=<?= (int)$row['supplier_id'] ?>"
                            class="edit-btn">
                            Edit
                        </a>

                        <!-- Delete Button -->
                        <form
                            action="delete_supplier.php"
                            method="POST"
                            style="display:inline;"
                            onsubmit="return confirm('Are you sure you want to delete this supplier?');">

                            <input
                                type="hidden"
                                name="supplier_id"
                                value="<?= (int)$row['supplier_id'] ?>">

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

                            <button type="submit" class="delete-btn">
                                Delete
                            </button>

                        </form>

                    </td>

                </tr>

            <?php } ?>

        <?php } else { ?>

            <tr>
                <td colspan="8">No suppliers found.</td>
            </tr>

        <?php } ?>

    </table>

</div>

</body>
</html>
