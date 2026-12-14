
<?php

require_once __DIR__ . "/auth.php";
require_once __DIR__ . "/../config/db.php";

// Fetch purchases with supplier names
$sql = "
    SELECT
        p.purchase_id,
        p.invoice_number,
        p.purchase_date,
        p.total_amount,
        p.status,
        s.supplier_name
    FROM purchases p
    INNER JOIN suppliers s
        ON p.supplier_id = s.supplier_id
    ORDER BY p.purchase_id DESC
";

$result = $conn->query($sql);

if (!$result) {
    die("Error fetching purchases: " . $conn->error);
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Purchase Management | STORA</title>

    <style>

        body {
            font-family: Arial, sans-serif;
            background: #f4f6f9;
            padding: 30px;
        }

        .container {
            max-width: 1200px;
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

        .add-btn:hover {
            background: #146c43;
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

        .pending {
            color: #d97706;
            font-weight: bold;
        }

        .received {
            color: green;
            font-weight: bold;
        }

        .cancelled {
            color: red;
            font-weight: bold;
        }

        .empty-message {
            text-align: center;
            color: #777;
        }

        /* Common action buttons */
        .details-btn,
        .edit-btn,
        .receive-btn {
            display: inline-block;
            color: white;
            padding: 8px 12px;
            text-decoration: none;
            border-radius: 5px;
            margin: 3px;
        }

        .details-btn {
            background: #0d6efd;
        }

        .details-btn:hover {
            background: #0b5ed7;
        }

        .edit-btn {
            background: #198754;
        }

        .edit-btn:hover {
            background: #146c43;
        }

        .receive-btn {
            background: #fd7e14;
        }

        .receive-btn:hover {
            background: #e66a00;
        }

        /* Cancel button */
        .cancel-btn {
            display: inline-block;
            background: #6c757d;
            color: white;
            padding: 8px 12px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            margin: 3px;
        }

        .cancel-btn:hover {
            background: #565e64;
        }

        /* Delete button */
        .delete-btn {
            display: inline-block;
            background: #dc3545;
            color: white;
            padding: 8px 12px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            margin: 3px;
        }

        .delete-btn:hover {
            background: #bb2d3b;
        }

    </style>

</head>

<body>

<div class="container">

    <h1>Purchase Management</h1>

    <p>Manage university purchases and supplier transactions.</p>

    <a href="create_purchase.php" class="add-btn">
        + Create New Purchase
    </a>

    <table>

        <tr>
            <th>Purchase ID</th>
            <th>Supplier</th>
            <th>Invoice Number</th>
            <th>Purchase Date</th>
            <th>Total Amount</th>
            <th>Status</th>
            <th>Action</th>
        </tr>

        <?php if ($result->num_rows > 0) { ?>

            <?php while ($row = $result->fetch_assoc()) { ?>

                <tr>

                    <td>
                        <?= (int)$row['purchase_id'] ?>
                    </td>

                    <td>
                        <?= htmlspecialchars($row['supplier_name']) ?>
                    </td>

                    <td>
                        <?= htmlspecialchars($row['invoice_number']) ?>
                    </td>

                    <td>
                        <?= htmlspecialchars($row['purchase_date']) ?>
                    </td>

                    <td>
                        Rs. <?= number_format((float)$row['total_amount'], 2) ?>
                    </td>

                    <td class="<?= htmlspecialchars($row['status']) ?>">
                        <?= htmlspecialchars(ucfirst($row['status'])) ?>
                    </td>

                    <td>

                        <!-- Details button -->
                        <a
                            href="purchase_detail.php?id=<?= (int)$row['purchase_id'] ?>"
                            class="details-btn"
                        >
                            Details
                        </a>

                        <!-- Edit button -->
                        <a
                            href="edit_purchase.php?id=<?= (int)$row['purchase_id'] ?>"
                            class="edit-btn"
                        >
                            Edit
                        </a>

                        <?php if ($row['status'] === 'pending') { ?>

                            <!-- Receive button -->
                            <a
                                href="receive_purchase.php?id=<?= (int)$row['purchase_id'] ?>"
                                class="receive-btn"
                            >
                                Receive
                            </a>

                            <!-- Cancel button -->
                            <form
                                action="cancel_purchase.php"
                                method="POST"
                                style="display:inline;"
                                onsubmit="return confirm('Are you sure you want to cancel this purchase?');"
                            >

                                <input
                                    type="hidden"
                                    name="purchase_id"
                                    value="<?= (int)$row['purchase_id'] ?>"
                                >

                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"
                                >

                                <button type="submit" class="cancel-btn">
                                    Cancel
                                </button>

                            </form>

                        <?php } ?>

                        <?php if (
                            $row['status'] === 'pending' ||
                            $row['status'] === 'cancelled'
                        ) { ?>

                            <!-- Delete button -->
                            <form
                                action="delete_purchase.php"
                                method="POST"
                                style="display:inline;"
                                onsubmit="return confirm('WARNING: Are you sure you want to permanently delete this purchase and its items? This cannot be undone.');"
                            >

                                <input
                                    type="hidden"
                                    name="purchase_id"
                                    value="<?= (int)$row['purchase_id'] ?>"
                                >

                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"
                                >

                                <button type="submit" class="delete-btn">
                                    Delete
                                </button>

                            </form>

                        <?php } ?>

                    </td>

                </tr>

            <?php } ?>

        <?php } else { ?>

            <tr>
                <td colspan="7" class="empty-message">
                    No purchases found.
                </td>
            </tr>

        <?php } ?>

    </table>

</div>

</body>
</html>
