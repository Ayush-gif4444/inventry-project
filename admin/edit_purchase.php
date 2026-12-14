
<?php

require_once __DIR__ . "/auth.php";
require_once __DIR__ . "/../config/db.php";

// Get purchase ID
$purchaseId = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $purchaseId = filter_input(INPUT_POST, "purchase_id", FILTER_VALIDATE_INT);
}

if (!$purchaseId || $purchaseId <= 0) {
    die("Invalid purchase ID.");
}

// Fetch existing purchase
$stmt = $conn->prepare("
    SELECT *
    FROM purchases
    WHERE purchase_id = ?
");
$stmt->bind_param("i", $purchaseId);
$stmt->execute();
$purchaseResult = $stmt->get_result();
$purchase = $purchaseResult->fetch_assoc();
$stmt->close();

if (!$purchase) {
    die("Purchase not found.");
}

// Fetch suppliers
$suppliersResult = $conn->query("
    SELECT supplier_id, supplier_name
    FROM suppliers
    ORDER BY supplier_name ASC
");

// Load existing purchase items
$stmt = $conn->prepare("
    SELECT product_name, quantity, unit_price
    FROM purchase_items
    WHERE purchase_id = ?
    ORDER BY purchase_item_id ASC
");
$stmt->bind_param("i", $purchaseId);
$stmt->execute();
$itemsResult = $stmt->get_result();

$itemRows = [];

while ($item = $itemsResult->fetch_assoc()) {
    $itemRows[] = $item;
}

$stmt->close();

if (empty($itemRows)) {
    $itemRows[] = [
        "product_name" => "",
        "quantity" => 1,
        "unit_price" => 0
    ];
}

$errors = [];

// Process form submission
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Check CSRF token
    if (
        !isset($_POST["csrf_token"]) ||
        !isset($_SESSION["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])
    ) {
        die("Invalid security token. Please go back and try again.");
    }

    $supplierId = filter_var(
        $_POST["supplier_id"] ?? "",
        FILTER_VALIDATE_INT
    );

    $invoiceNumber = trim($_POST["invoice_number"] ?? "");
    $purchaseDate = trim($_POST["purchase_date"] ?? "");
    $notes = trim($_POST["notes"] ?? "");

    $productNames = $_POST["product_name"] ?? [];
    $quantities = $_POST["quantity"] ?? [];
    $unitPrices = $_POST["unit_price"] ?? [];

    // Preserve submitted values if validation fails
    $itemRows = [];

    if (
        is_array($productNames) &&
        is_array($quantities) &&
        is_array($unitPrices)
    ) {
        $rowCount = min(
            count($productNames),
            count($quantities),
            count($unitPrices)
        );

        for ($i = 0; $i < $rowCount; $i++) {
            $itemRows[] = [
                "product_name" => trim((string)$productNames[$i]),
                "quantity" => $quantities[$i],
                "unit_price" => $unitPrices[$i]
            ];
        }
    }

    // Validate supplier
    if (!$supplierId || $supplierId <= 0) {
        $errors[] = "Please select a valid supplier.";
    } else {
        $checkSupplier = $conn->prepare("
            SELECT supplier_id
            FROM suppliers
            WHERE supplier_id = ?
        ");
        $checkSupplier->bind_param("i", $supplierId);
        $checkSupplier->execute();

        if ($checkSupplier->get_result()->num_rows === 0) {
            $errors[] = "Selected supplier does not exist.";
        }

        $checkSupplier->close();
    }

    // Validate invoice number
    if ($invoiceNumber === "") {
        $errors[] = "Invoice number is required.";
    } elseif (strlen($invoiceNumber) > 100) {
        $errors[] = "Invoice number cannot exceed 100 characters.";
    }

    // Validate purchase date
    $dateObject = DateTime::createFromFormat("!Y-m-d", $purchaseDate);

    if (
        !$dateObject ||
        $dateObject->format("Y-m-d") !== $purchaseDate
    ) {
        $errors[] = "Please enter a valid purchase date.";
    }

    // Validate notes
    if (strlen($notes) > 10000) {
        $errors[] = "Notes are too long.";
    }

    // Validate product items
    $validItems = [];
    $totalAmount = 0;

    if (
        !is_array($productNames) ||
        !is_array($quantities) ||
        !is_array($unitPrices)
    ) {
        $errors[] = "Invalid product information.";
    } elseif (count($productNames) > 100) {
        $errors[] = "You cannot add more than 100 product rows.";
    } else {

        foreach ($itemRows as $item) {

            $name = trim((string)$item["product_name"]);
            $quantityValue = trim((string)$item["quantity"]);
            $priceValue = trim((string)$item["unit_price"]);

            // Ignore completely empty rows
            if (
                $name === "" &&
                $quantityValue === "" &&
                $priceValue === ""
            ) {
                continue;
            }

            if ($name === "") {
                $errors[] = "Every product row must have a product name.";
                continue;
            }

            if (strlen($name) > 150) {
                $errors[] = "Product names cannot exceed 150 characters.";
                continue;
            }

            if (
                !ctype_digit($quantityValue) ||
                (int)$quantityValue <= 0
            ) {
                $errors[] = "Product quantity must be a positive whole number.";
                continue;
            }

            if (
                !is_numeric($priceValue) ||
                !is_finite((float)$priceValue) ||
                (float)$priceValue < 0 ||
                (float)$priceValue > 9999999999.99
            ) {
                $errors[] = "Please enter a valid unit price.";
                continue;
            }

            $quantity = (int)$quantityValue;
            $unitPrice = round((float)$priceValue, 2);
            $subtotal = round($quantity * $unitPrice, 2);

            if (!is_finite($subtotal)) {
                $errors[] = "Product subtotal is invalid.";
                continue;
            }

            $totalAmount += $subtotal;

            $validItems[] = [
                "product_name" => $name,
                "quantity" => $quantity,
                "unit_price" => $unitPrice,
                "subtotal" => $subtotal
            ];
        }
    }

    if (empty($validItems)) {
        $errors[] = "Please add at least one valid product.";
    }

    if ($totalAmount > 9999999999.99) {
        $errors[] = "Total purchase amount is too large.";
    }

    // Save changes if validation succeeds
    if (empty($errors)) {

        try {

            $conn->begin_transaction();

            // Update purchase information
            $stmt = $conn->prepare("
                UPDATE purchases
                SET
                    supplier_id = ?,
                    invoice_number = ?,
                    purchase_date = ?,
                    total_amount = ?,
                    notes = ?
                WHERE purchase_id = ?
            ");

            $notesValue = $notes === "" ? null : $notes;

            $stmt->bind_param(
                "issdsi",
                $supplierId,
                $invoiceNumber,
                $purchaseDate,
                $totalAmount,
                $notesValue,
                $purchaseId
            );

            $stmt->execute();
            $stmt->close();

            // Remove old purchase items
            $stmt = $conn->prepare("
                DELETE FROM purchase_items
                WHERE purchase_id = ?
            ");

            $stmt->bind_param("i", $purchaseId);
            $stmt->execute();
            $stmt->close();

            // Insert updated purchase items
            $stmt = $conn->prepare("
                INSERT INTO purchase_items
                (
                    purchase_id,
                    product_name,
                    quantity,
                    unit_price,
                    subtotal
                )
                VALUES (?, ?, ?, ?, ?)
            ");

            foreach ($validItems as $item) {

                $name = $item["product_name"];
                $quantity = $item["quantity"];
                $unitPrice = $item["unit_price"];
                $subtotal = $item["subtotal"];

                $stmt->bind_param(
                    "isidd",
                    $purchaseId,
                    $name,
                    $quantity,
                    $unitPrice,
                    $subtotal
                );

                $stmt->execute();
            }

            $stmt->close();

            $conn->commit();

            header("Location: purchases.php?success=updated");
            exit();

        } catch (Throwable $e) {

            $conn->rollback();

            error_log("Purchase update failed: " . $e->getMessage());

            $errors[] = "Unable to update purchase. Please try again.";
        }
    }

    // Keep entered values in the form
    $purchase["supplier_id"] = $supplierId ?: $purchase["supplier_id"];
    $purchase["invoice_number"] = $invoiceNumber;
    $purchase["purchase_date"] = $purchaseDate;
    $purchase["notes"] = $notes;
}

// Helper for safe HTML output
function escape($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Edit Purchase | STORA</title>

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

        label {
            display: block;
            margin-top: 15px;
            margin-bottom: 6px;
            font-weight: bold;
        }

        input, select, textarea {
            width: 100%;
            padding: 10px;
            border: 1px solid #ccc;
            border-radius: 5px;
            box-sizing: border-box;
        }

        textarea {
            resize: vertical;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 15px;
        }

        th, td {
            padding: 10px;
            border: 1px solid #ddd;
        }

        th {
            background: #243b55;
            color: white;
        }

        .product-input {
            min-width: 100px;
        }

        .remove-btn {
            background: #dc3545;
            color: white;
            border: none;
            padding: 8px 10px;
            border-radius: 5px;
            cursor: pointer;
        }

        .add-btn {
            background: #198754;
            color: white;
            border: none;
            padding: 10px 15px;
            border-radius: 5px;
            cursor: pointer;
            margin-top: 15px;
        }

        .save-btn {
            background: #0d6efd;
            color: white;
            border: none;
            padding: 12px 20px;
            border-radius: 5px;
            cursor: pointer;
            margin-top: 20px;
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

        .total {
            text-align: right;
            font-size: 20px;
            font-weight: bold;
            margin-top: 20px;
        }

        .error {
            background: #f8d7da;
            color: #842029;
            padding: 12px;
            border-radius: 5px;
            margin-bottom: 15px;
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

    <h1>Edit Purchase #<?= (int)$purchaseId ?></h1>

    <p>Update purchase information and product items.</p>

    <?php if (!empty($errors)) { ?>
        <div class="error">
            <strong>Please correct the following:</strong>
            <ul>
                <?php foreach ($errors as $error) { ?>
                    <li><?= escape($error) ?></li>
                <?php } ?>
            </ul>
        </div>
    <?php } ?>

    <form method="POST" id="purchaseForm">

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

        <label>Supplier</label>

        <select name="supplier_id" required>

            <option value="">Select Supplier</option>

            <?php while ($supplier = $suppliersResult->fetch_assoc()) { ?>

                <option
                    value="<?= (int)$supplier["supplier_id"] ?>"
                    <?= (
                        (int)$purchase["supplier_id"] ===
                        (int)$supplier["supplier_id"]
                    ) ? "selected" : "" ?>
                >
                    <?= escape($supplier["supplier_name"]) ?>
                </option>

            <?php } ?>

        </select>

        <label>Invoice Number</label>

        <input
            type="text"
            name="invoice_number"
            maxlength="100"
            value="<?= escape($purchase["invoice_number"]) ?>"
            required
        >

        <label>Purchase Date</label>

        <input
            type="date"
            name="purchase_date"
            value="<?= escape($purchase["purchase_date"]) ?>"
            required
        >

        <h2>Purchase Items</h2>

        <table>

            <thead>
                <tr>
                    <th>Product Name</th>
                    <th>Quantity</th>
                    <th>Unit Price (Rs.)</th>
                    <th>Subtotal (Rs.)</th>
                    <th>Action</th>
                </tr>
            </thead>

            <tbody id="itemRows">

                <?php foreach ($itemRows as $item) { ?>

                    <tr>

                        <td>
                            <input
                                class="product-input"
                                type="text"
                                name="product_name[]"
                                maxlength="150"
                                value="<?= escape($item["product_name"]) ?>"
                                required
                            >
                        </td>

                        <td>
                            <input
                                class="quantity-input"
                                type="number"
                                name="quantity[]"
                                min="1"
                                step="1"
                                value="<?= escape($item["quantity"]) ?>"
                                required
                            >
                        </td>

                        <td>
                            <input
                                class="price-input"
                                type="number"
                                name="unit_price[]"
                                min="0"
                                step="0.01"
                                value="<?= escape($item["unit_price"]) ?>"
                                required
                            >
                        </td>

                        <td class="subtotal">0.00</td>

                        <td>
                            <button
                                type="button"
                                class="remove-btn"
                                onclick="removeRow(this)"
                            >
                                Remove
                            </button>
                        </td>

                    </tr>

                <?php } ?>

            </tbody>

        </table>

        <button
            type="button"
            class="add-btn"
            onclick="addRow()"
        >
            + Add Product
        </button>

        <div class="total">
            Grand Total: Rs. <span id="grandTotal">0.00</span>
        </div>

        <label>Notes</label>

        <textarea name="notes" rows="4"><?= escape($purchase["notes"] ?? "") ?></textarea>

        <br>

        <button type="submit" class="save-btn">
            Update Purchase
        </button>

    </form>

    <a href="purchases.php" class="back-btn">
        Back to Purchases
    </a>

</div>

<script>

function calculateTotal() {

    let grandTotal = 0;

    document.querySelectorAll("#itemRows tr").forEach(row => {

        const quantity =
            parseFloat(row.querySelector(".quantity-input").value) || 0;

        const price =
            parseFloat(row.querySelector(".price-input").value) || 0;

        const subtotal = quantity * price;

        row.querySelector(".subtotal").textContent =
            subtotal.toFixed(2);

        grandTotal += subtotal;

    });

    document.getElementById("grandTotal").textContent =
        grandTotal.toFixed(2);
}

function addRow() {

    const tbody = document.getElementById("itemRows");

    const row = document.createElement("tr");

    row.innerHTML = `
        <td>
            <input
                class="product-input"
                type="text"
                name="product_name[]"
                maxlength="150"
                required
            >
        </td>

        <td>
            <input
                class="quantity-input"
                type="number"
                name="quantity[]"
                min="1"
                step="1"
                value="1"
                required
            >
        </td>

        <td>
            <input
                class="price-input"
                type="number"
                name="unit_price[]"
                min="0"
                step="0.01"
                value="0"
                required
            >
        </td>

        <td class="subtotal">0.00</td>

        <td>
            <button
                type="button"
                class="remove-btn"
                onclick="removeRow(this)"
            >
                Remove
            </button>
        </td>
    `;

    tbody.appendChild(row);

    calculateTotal();
}

function removeRow(button) {

    const tbody = document.getElementById("itemRows");

    if (tbody.rows.length <= 1) {
        alert("At least one product row is required.");
        return;
    }

    button.closest("tr").remove();

    calculateTotal();
}

document.getElementById("itemRows").addEventListener("input", function() {
    calculateTotal();
});

calculateTotal();

</script>

</body>
</html>
