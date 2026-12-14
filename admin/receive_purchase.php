
<?php

require_once __DIR__ . "/auth.php";
require_once __DIR__ . "/../config/db.php";

// Validate purchase ID
$purchaseId = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $purchaseId = filter_input(INPUT_POST, "purchase_id", FILTER_VALIDATE_INT);
}

if (!$purchaseId || $purchaseId <= 0) {
    die("Invalid purchase ID.");
}

$errors = [];
$success = "";

// Fetch purchase information
$stmt = $conn->prepare("
    SELECT
        p.purchase_id,
        p.invoice_number,
        p.purchase_date,
        p.total_amount,
        p.status,
        p.notes,
        s.supplier_name,
        s.contact_person,
        s.phone
    FROM purchases p
    INNER JOIN suppliers s
        ON p.supplier_id = s.supplier_id
    WHERE p.purchase_id = ?
");

$stmt->bind_param("i", $purchaseId);
$stmt->execute();

$purchase = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$purchase) {
    die("Purchase not found.");
}

// Fetch purchase items
$stmt = $conn->prepare("
    SELECT
        product_name,
        quantity,
        unit_price,
        subtotal
    FROM purchase_items
    WHERE purchase_id = ?
    ORDER BY purchase_item_id ASC
");

$stmt->bind_param("i", $purchaseId);
$stmt->execute();

$itemsResult = $stmt->get_result();
$items = [];

while ($item = $itemsResult->fetch_assoc()) {
    $items[] = $item;
}

$stmt->close();

// Process receiving confirmation
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Validate CSRF token
    if (
        !isset($_POST["csrf_token"]) ||
        !isset($_SESSION["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])
    ) {
        die("Invalid security token. Please try again.");
    }

    if ($purchase["status"] !== "pending") {
        $errors[] = "Only pending purchases can be received.";
    }

    if (empty($errors)) {

        try {

            $conn->begin_transaction();

            // Lock purchase row and check its current status
            $stmt = $conn->prepare("
                SELECT status
                FROM purchases
                WHERE purchase_id = ?
                FOR UPDATE
            ");

            $stmt->bind_param("i", $purchaseId);
            $stmt->execute();

            $currentPurchase = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$currentPurchase || $currentPurchase["status"] !== "pending") {

                $conn->rollback();

                $errors[] = "This purchase is no longer pending. Refresh the page.";

            } else {

                // Update purchase status
                $stmt = $conn->prepare("
                    UPDATE purchases
                    SET status = 'received'
                    WHERE purchase_id = ?
                      AND status = 'pending'
                ");

                $stmt->bind_param("i", $purchaseId);
                $stmt->execute();

                if ($stmt->affected_rows !== 1) {
                    throw new Exception("Purchase status could not be updated.");
                }

                $stmt->close();

                $conn->commit();

                header("Location: receive_purchase.php?id=" . $purchaseId . "&success=1");
                exit();
            }

        } catch (Throwable $e) {

            try {
                $conn->rollback();
            } catch (Throwable $rollbackError) {
                error_log("Receive purchase rollback failed: " . $rollbackError->getMessage());
            }

            error_log("Receive purchase failed: " . $e->getMessage());

            $errors[] = "Unable to receive this purchase. Please try again.";
        }
    }
}

// Display success message
if (isset($_GET["success"]) && $_GET["success"] === "1") {
    $success = "Purchase successfully marked as received!";
}

// Helper function
function escape($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Receive Goods | STORA</title>

    <style>

        body {
            font-family: Arial, sans-serif;
            background: #f4f6f9;
            padding: 30px;
        }

        .container {
            max-width: 1000px;
            margin: auto;
            background: white;
            padding: 25px;
            border-radius: 10px;
        }

        h1, h2 {
            color: #243b55;
        }

        .info-box {
            background: #f8f9fa;
            padding: 18px;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        .info-box p {
            margin: 10px 0;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 15px;
        }

        th, td {
            border: 1px solid #ddd;
            padding: 12px;
            text-align: left;
        }

        th {
            background: #243b55;
            color: white;
        }

        .total {
            text-align: right;
            font-size: 20px;
            font-weight: bold;
            margin-top: 20px;
        }

        .pending {
            color: #d97706;
            font-weight: bold;
        }

        .received {
            color: green;
            font-weight: bold;
        }

        .success {
            background: #d1e7dd;
            color: #0f5132;
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
        }

        .error {
            background: #f8d7da;
            color: #842029;
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
        }

        .receive-btn {
            background: #198754;
            color: white;
            border: none;
            padding: 12px 20px;
            border-radius: 5px;
            cursor: pointer;
            margin-top: 20px;
        }

        .receive-btn:hover {
            background: #146c43;
        }

        .back-btn {
            display: inline-block;
            background: #6c757d;
            color: white;
            padding: 10px 15px;
            text-decoration: none;
            border-radius: 5px;
            margin-top: 20px;
        }

        .back-btn:hover {
            background: #5c636a;
        }

        @media (max-width: 700px) {
            body {
                padding: 10px;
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

    <h1>Receive Goods</h1>

    <p>Review the purchase and confirm the arrival of goods.</p>

    <?php if ($success !== "") { ?>

        <div class="success">
            <?= escape($success) ?>
        </div>

    <?php } ?>

    <?php if (!empty($errors)) { ?>

        <div class="error">

            <?php foreach ($errors as $error) { ?>
                <p><?= escape($error) ?></p>
            <?php } ?>

        </div>

    <?php } ?>

    <h2>Purchase Information</h2>

    <div class="info-box">

        <p>
            <strong>Purchase ID:</strong>
            <?= (int)$purchase["purchase_id"] ?>
        </p>

        <p>
            <strong>Supplier:</strong>
            <?= escape($purchase["supplier_name"]) ?>
        </p>

        <p>
            <strong>Contact Person:</strong>
            <?= escape($purchase["contact_person"] ?? "N/A") ?>
        </p>

        <p>
            <strong>Phone:</strong>
            <?= escape($purchase["phone"] ?? "N/A") ?>
        </p>

        <p>
            <strong>Invoice Number:</strong>
            <?= escape($purchase["invoice_number"]) ?>
        </p>

        <p>
            <strong>Purchase Date:</strong>
            <?= escape($purchase["purchase_date"]) ?>
        </p>

        <p>
            <strong>Status:</strong>

            <span class="<?= escape($purchase["status"]) ?>">
                <?= escape(ucfirst($purchase["status"])) ?>
            </span>

        </p>

    </div>

    <h2>Purchased Products</h2>

    <table>

        <thead>

            <tr>
                <th>Product Name</th>
                <th>Quantity</th>
                <th>Unit Price</th>
                <th>Subtotal</th>
            </tr>

        </thead>

        <tbody>

            <?php if (!empty($items)) { ?>

                <?php foreach ($items as $item) { ?>

                    <tr>

                        <td>
                            <?= escape($item["product_name"]) ?>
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
                    <td colspan="4">
                        No purchase items found.
                    </td>
                </tr>

            <?php } ?>

        </tbody>

    </table>

    <div class="total">
        Grand Total: Rs.
        <?= number_format((float)$purchase["total_amount"], 2) ?>
    </div>

    <?php if ($purchase["notes"] !== null && $purchase["notes"] !== "") { ?>

        <h2>Notes</h2>

        <div class="info-box">
            <?= nl2br(escape($purchase["notes"])) ?>
        </div>

    <?php } ?>

    <?php if ($purchase["status"] === "pending") { ?>

        <form method="POST" onsubmit="return confirm('Are you sure the goods have arrived? This will mark the purchase as received.');">

            <input
                type="hidden"
                name="purchase_id"
                value="<?= (int)$purchaseId ?>"
            >

            <input
                type="hidden"
                name="csrf_token"
                value="<?= escape($_SESSION["csrf_token"]) ?>"
            >

            <button type="submit" class="receive-btn">
                Confirm Goods Received
            </button>

        </form>

    <?php } elseif ($purchase["status"] === "received") { ?>

        <div class="success">
            These goods have already been received.
        </div>

    <?php } else { ?>

        <div class="error">
            This purchase is cancelled and cannot be received.
        </div>

    <?php } ?>

    <br>

    <a href="purchases.php" class="back-btn">
        Back to Purchases
    </a>

</div>

</body>
</html>
