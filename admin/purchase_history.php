
<?php

require_once __DIR__ . "/auth.php";
require_once __DIR__ . "/../config/db.php";

// Fetch suppliers for the filter dropdown
$suppliers = $conn->query("
    SELECT supplier_id, supplier_name
    FROM suppliers
    ORDER BY supplier_name ASC
");

// Get filter values
$search = trim($_GET["search"] ?? "");
$status = $_GET["status"] ?? "";
$supplier_id = $_GET["supplier_id"] ?? "0";
$date_from = $_GET["date_from"] ?? "";
$date_to = $_GET["date_to"] ?? "";

// Validate supplier ID
if (!ctype_digit((string)$supplier_id)) {
    $supplier_id = "0";
}

// Validate status
$allowed_statuses = ["pending", "received", "cancelled"];

if (!in_array($status, $allowed_statuses, true)) {
    $status = "";
}

// Validate dates
if ($date_from !== "" &&
    !DateTime::createFromFormat("Y-m-d", $date_from)) {
    $date_from = "";
}

if ($date_to !== "" &&
    !DateTime::createFromFormat("Y-m-d", $date_to)) {
    $date_to = "";
}

// Search and filter purchases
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
    WHERE
        (? = ''
            OR p.invoice_number LIKE ?
            OR s.supplier_name LIKE ?
            OR CAST(p.purchase_id AS CHAR) LIKE ?)
        AND (? = '' OR p.status = ?)
        AND (? = 0 OR p.supplier_id = ?)
        AND p.purchase_date >= COALESCE(NULLIF(?, ''), '1000-01-01')
        AND p.purchase_date <= COALESCE(NULLIF(?, ''), '9999-12-31')
    ORDER BY p.purchase_date DESC, p.purchase_id DESC
";

$stmt = $conn->prepare($sql);

$search_like = "%" . $search . "%";
$supplier_number = (int)$supplier_id;

$stmt->bind_param(
    "ssssssiiss",
    $search,
    $search_like,
    $search_like,
    $search_like,
    $status,
    $status,
    $supplier_number,
    $supplier_number,
    $date_from,
    $date_to
);

$stmt->execute();
$result = $stmt->get_result();

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Purchase History</title>

    <style>
        body {
            font-family: Arial, sans-serif;
            background: #f4f6f9;
            margin: 0;
            padding: 25px;
        }

        .container {
            max-width: 1200px;
            margin: auto;
            background: white;
            padding: 25px;
            border-radius: 8px;
        }

        h2 {
            margin-top: 0;
            color: #222;
        }

        .filters {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 20px;
        }

        input, select, button {
            padding: 10px;
            border: 1px solid #ccc;
            border-radius: 5px;
        }

        button {
            background: #2563eb;
            color: white;
            border: none;
            cursor: pointer;
        }

        .reset {
            background: #64748b;
            color: white;
            text-decoration: none;
            padding: 10px;
            border-radius: 5px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 15px;
        }

        th, td {
            padding: 12px;
            border-bottom: 1px solid #ddd;
            text-align: left;
        }

        th {
            background: #f1f5f9;
        }

        .status {
            padding: 5px 9px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: bold;
            text-transform: capitalize;
        }

        .pending {
            background: #fef3c7;
            color: #92400e;
        }

        .received {
            background: #dcfce7;
            color: #166534;
        }

        .cancelled {
            background: #fee2e2;
            color: #991b1b;
        }

        .view-btn {
            background: #2563eb;
            color: white;
            padding: 7px 10px;
            text-decoration: none;
            border-radius: 4px;
        }

        .empty {
            text-align: center;
            padding: 25px;
            color: #666;
        }

        .back {
            display: inline-block;
            margin-bottom: 15px;
            text-decoration: none;
            color: #2563eb;
        }

        @media (max-width: 700px) {
            .container {
                overflow-x: auto;
            }

            table {
                min-width: 750px;
            }
        }
    </style>
</head>

<body>

<div class="container">

    <a href="purchases.php" class="back">
        ← Back to Purchase Management
    </a>

    <h2>Purchase History</h2>

    <p>View and search all purchase records.</p>

    <form method="GET" class="filters">

        <input
            type="text"
            name="search"
            placeholder="Search invoice, supplier or ID"
            value="<?= htmlspecialchars($search) ?>"
        >

        <select name="status">
            <option value="">All Statuses</option>

            <option value="pending"
                <?= $status === "pending" ? "selected" : "" ?>>
                Pending
            </option>

            <option value="received"
                <?= $status === "received" ? "selected" : "" ?>>
                Received
            </option>

            <option value="cancelled"
                <?= $status === "cancelled" ? "selected" : "" ?>>
                Cancelled
            </option>
        </select>

        <select name="supplier_id">
            <option value="0">All Suppliers</option>

            <?php while ($supplier = $suppliers->fetch_assoc()) { ?>

                <option
                    value="<?= (int)$supplier["supplier_id"] ?>"
                    <?= (string)$supplier_id ===
                        (string)$supplier["supplier_id"]
                        ? "selected" : "" ?>
                >
                    <?= htmlspecialchars($supplier["supplier_name"]) ?>
                </option>

            <?php } ?>
        </select>

        <input
            type="date"
            name="date_from"
            value="<?= htmlspecialchars($date_from) ?>"
            title="From date"
        >

        <input
            type="date"
            name="date_to"
            value="<?= htmlspecialchars($date_to) ?>"
            title="To date"
        >

        <button type="submit">Search</button>

        <a href="purchase_history.php" class="reset">
            Reset
        </a>

    </form>

    <table>

        <thead>
            <tr>
                <th>Purchase ID</th>
                <th>Supplier</th>
                <th>Invoice Number</th>
                <th>Purchase Date</th>
                <th>Total Amount</th>
                <th>Status</th>
                <th>Action</th>
            </tr>
        </thead>

        <tbody>

        <?php if ($result->num_rows > 0) { ?>

            <?php while ($row = $result->fetch_assoc()) { ?>

                <tr>

                    <td>
                        <?= (int)$row["purchase_id"] ?>
                    </td>

                    <td>
                        <?= htmlspecialchars($row["supplier_name"]) ?>
                    </td>

                    <td>
                        <?= htmlspecialchars($row["invoice_number"]) ?>
                    </td>

                    <td>
                        <?= htmlspecialchars($row["purchase_date"]) ?>
                    </td>

                    <td>
                        Rs. <?= number_format(
                            (float)$row["total_amount"], 2
                        ) ?>
                    </td>

                    <td>
                        <span class="status <?= htmlspecialchars($row["status"]) ?>">
                            <?= htmlspecialchars($row["status"]) ?>
                        </span>
                    </td>

                    <td>
                        <a
                            class="view-btn"
                            href="purchase_detail.php?id=<?= (int)$row["purchase_id"] ?>"
                        >
                            View Details
                        </a>
                    </td>

                </tr>

            <?php } ?>

        <?php } else { ?>

            <tr>
                <td colspan="7" class="empty">
                    No purchase records found.
                </td>
            </tr>

        <?php } ?>

        </tbody>

    </table>

</div>

</body>
</html>

<?php
$stmt->close();
?>
