
<?php

require_once __DIR__ . "/auth.php";
require_once __DIR__ . "/../config/db.php";

// Validate purchase ID
$purchaseId = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$purchaseId || $purchaseId <= 0) {
    die("Invalid purchase ID.");
}

// Fetch purchase and supplier details
$stmt = $conn->prepare("
    SELECT
        p.purchase_id,
        p.invoice_number,
        p.purchase_date,
        p.total_amount,
        p.status,
        p.notes,
        p.created_at,
        p.updated_at,
        s.supplier_name,
        s.contact_person,
        s.email,
        s.phone,
        s.address
    FROM purchases p
    INNER JOIN suppliers s
        ON p.supplier_id = s.supplier_id
    WHERE p.purchase_id = ?
");

$stmt->bind_param("i", $purchaseId);
$stmt->execute();

$result = $stmt->get_result();
$purchase = $result->fetch_assoc();

$stmt->close();

if (!$purchase) {
    die("Purchase record not found.");
}

// Fetch purchase items
$itemStmt = $conn->prepare("
    SELECT
        product_name,
        quantity,
        unit_price,
        subtotal
    FROM purchase_items
    WHERE purchase_id = ?
    ORDER BY purchase_item_id ASC
");

$itemStmt->bind_param("i", $purchaseId);
$itemStmt->execute();

$items = $itemStmt->get_result();

function safeValue($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Purchase Details | STORA</title>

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
            padding: 30px;
            border-radius: 10px;
        }

        h1, h2 {
            color: #243b55;
        }

        .details-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
            margin-top: 25px;
        }

        .detail-box {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 7px;
        }

        .detail-box strong {
            display: block;
            color: #555;
            margin-bottom: 7px;
        }

        .detail-box span {
            color: #222;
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

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }

        th, td {
            padding: 13px;
            border: 1px solid #ddd;
            text-align: left;
        }

        th {
            background: #243b55;
            color: white;
        }

        .total-row {
            background: #f1f3f5;
            font-weight: bold;
        }

        .grand-total {
            text-align: right;
            font-size: 23px;
            font-weight: bold;
            color: #198754;
            margin-top: 25px;
        }

        .notes {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 7px;
            margin-top: 25px;
        }

        .back-btn {
            display: inline-block;
            background: #243b55;
            color: white;
            padding: 10px 16px;
            text-decoration: none;
            border-radius: 5px;
            margin-top: 25px;
        }

        @media (max-width: 650px) {
            .details-grid {
                grid-template-columns: 1fr;
            }

            .container {
                padding: 15px;
                overflow-x: auto;
            }
        }

    </style>

</head>

<body>

<div class="container">

    <h1>Purchase Details</h1>

    <p>Complete information about this university purchase.</p>

    <h2>Purchase Information</h2>

    <div class="details-grid">

        <div class="detail-box">
            <strong>Purchase ID</strong>
            <span>#<?= (int)$purchase["purchase_id"] ?></span>
        </div>

        <div class="detail-box">
            <strong>Invoice Number</strong>
            <span><?= safeValue($purchase["invoice_number"]) ?></span>
        </div>

        <div class="detail-box">
            <strong>Purchase Date</strong>
            <span><?= safeValue($purchase["purchase_date"]) ?></span>
        </div>

        <div class="detail-box">
            <strong>Status</strong>
            <span class="<?= safeValue($purchase["status"]) ?>">
                <?= safeValue(ucfirst($purchase["status"])) ?>
            </span>
        </div>

    </div>

    <h2>Supplier Information</h2>

    <div class="details-grid">

        <div class="detail-box">
            <strong>Supplier Name</strong>
            <span><?= safeValue($purchase["supplier_name"]) ?></span>
        </div>

        <div class="detail-box">
            <strong>Contact Person</strong>
            <span><?= safeValue($purchase["contact_person"] ?: "Not provided") ?></span>
        </div>

        <div class="detail-box">
            <strong>Email</strong>
            <span><?= safeValue($purchase["email"] ?: "Not provided") ?></span>
        </div>

        <div class="detail-box">
            <strong>Phone</strong>
            <span><?= safeValue($purchase["phone"] ?: "Not provided") ?></span>
        </div>

        <div class="detail-box">
            <strong>Address</strong>
            <span><?= nl2br(safeValue($purchase["address"] ?: "Not provided")) ?></span>
        </div>

    </div>

    <h2>Purchased Products</h2>

    <table>

        <thead>
            <tr>
                <th>SN</th>
                <th>Product Name</th>
                <th>Quantity</th>
                <th>Unit Price</th>
                <th>Subtotal</th>
            </tr>
        </thead>

        <tbody>

            <?php if ($items->num_rows > 0) { ?>

                <?php $sn = 1; ?>

                <?php while ($item = $items->fetch_assoc()) { ?>

                    <tr>

                        <td><?= $sn++ ?></td>

                        <td>
                            <?= safeValue($item["product_name"]) ?>
                        </td>

                        <td>
                            <?= (int)$item["quantity"] ?>
                        </td>

                        <td>
                            Rs. <?= number_format((float)$item["unit_price"], 2) ?>
                        </td>

                        <td>
                            Rs. <?= number_format((float)$item["subtotal"], 2) ?>
                        </td>

                    </tr>

                <?php } ?>

            <?php } else { ?>

                <tr>
                    <td colspan="5" style="text-align:center;">
                        No purchase items found.
                    </td>
                </tr>

            <?php } ?>

        </tbody>

    </table>

    <div class="grand-total">
        Grand Total: Rs.
        <?= number_format((float)$purchase["total_amount"], 2) ?>
    </div>

    <div class="notes">

        <strong>Purchase Notes:</strong>

        <p>
            <?= nl2br(safeValue($purchase["notes"] ?: "No notes available.")) ?>
        </p>

        <strong>Created At:</strong>
        <?= safeValue($purchase["created_at"]) ?>

        <br><br>

        <strong>Last Updated:</strong>
        <?= safeValue($purchase["updated_at"]) ?>

    </div>

    <a href="purchases.php" class="back-btn">
        ← Back to Purchases
    </a>

</div>

</body>
</html>

<?php
$itemStmt->close();
?>
