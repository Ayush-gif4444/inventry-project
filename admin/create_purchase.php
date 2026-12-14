
<?php

require_once __DIR__ . "/auth.php";
require_once __DIR__ . "/../config/db.php";

$error = "";

// Fetch active suppliers
$suppliers = $conn->query("
    SELECT supplier_id, supplier_name
    FROM suppliers
    WHERE status = 'active'
    ORDER BY supplier_name ASC
");

if (!$suppliers) {
    die("Error fetching suppliers: " . $conn->error);
}

// Process purchase form
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Validate CSRF token
    if (
        !isset($_POST["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])
    ) {
        die("Invalid security token. Please refresh and try again.");
    }

    $supplierId = filter_input(
        INPUT_POST,
        "supplier_id",
        FILTER_VALIDATE_INT
    );

    $invoiceNumber = trim($_POST["invoice_number"] ?? "");
    $purchaseDate = trim($_POST["purchase_date"] ?? "");
    $notes = trim($_POST["notes"] ?? "");

    $productNames = $_POST["product_name"] ?? [];
    $quantities = $_POST["quantity"] ?? [];
    $unitPrices = $_POST["unit_price"] ?? [];

    try {

        // Validate basic fields
        if (!$supplierId || $supplierId <= 0) {
            throw new Exception("Please select a valid supplier.");
        }

        if ($invoiceNumber === "" || strlen($invoiceNumber) > 100) {
            throw new Exception("Please enter a valid invoice number (maximum 100 characters).");
        }

        $dateObject = DateTime::createFromFormat("!Y-m-d", $purchaseDate);

        if (!$dateObject || $dateObject->format("Y-m-d") !== $purchaseDate) {
            throw new Exception("Please enter a valid purchase date.");
        }

        // Confirm supplier is active
        $supplierCheck = $conn->prepare("
            SELECT supplier_id
            FROM suppliers
            WHERE supplier_id = ? AND status = 'active'
        ");

        $supplierCheck->bind_param("i", $supplierId);
        $supplierCheck->execute();
        $supplierResult = $supplierCheck->get_result();

        if ($supplierResult->num_rows !== 1) {
            throw new Exception("Selected supplier does not exist or is inactive.");
        }

        $supplierCheck->close();

        // Validate and calculate purchase items
        if (
            !is_array($productNames) ||
            !is_array($quantities) ||
            !is_array($unitPrices) ||
            count($productNames) === 0 ||
            count($productNames) !== count($quantities) ||
            count($productNames) !== count($unitPrices) ||
            count($productNames) > 100
        ) {
            throw new Exception("Please provide valid purchase items.");
        }

        $items = [];
        $grandTotal = 0;

        foreach ($productNames as $index => $name) {

            $name = trim((string)$name);
            $quantityInput = $quantities[$index] ?? "";
            $priceInput = $unitPrices[$index] ?? "";

            if ($name === "" || strlen($name) > 150) {
                throw new Exception("Each product must have a name (maximum 150 characters).");
            }

            if (
                !is_scalar($quantityInput) ||
                filter_var($quantityInput, FILTER_VALIDATE_INT) === false ||
                (int)$quantityInput <= 0
            ) {
                throw new Exception("Product quantity must be a positive whole number.");
            }

            if (
                !is_scalar($priceInput) ||
                !preg_match('/^\d{1,10}(\.\d{1,2})?$/', (string)$priceInput)
            ) {
                throw new Exception("Please enter a valid unit price.");
            }

            $quantity = (int)$quantityInput;
            $unitPrice = (float)$priceInput;
            $subtotal = round($quantity * $unitPrice, 2);

            if (!is_finite($subtotal) || $subtotal <= 0 || $subtotal > 9999999999.99) {
                throw new Exception("The product subtotal is outside the allowed range.");
            }

            $grandTotal = round($grandTotal + $subtotal, 2);

            if ($grandTotal > 9999999999.99) {
                throw new Exception("The purchase total is too large.");
            }

            $items[] = [
                "name" => $name,
                "quantity" => $quantity,
                "unit_price" => $unitPrice,
                "subtotal" => $subtotal
            ];
        }

        // Save purchase and items together
        $conn->begin_transaction();

        $purchaseStmt = $conn->prepare("
            INSERT INTO purchases
            (supplier_id, invoice_number, purchase_date, total_amount, notes)
            VALUES (?, ?, ?, ?, ?)
        ");

        $purchaseStmt->bind_param(
            "issds",
            $supplierId,
            $invoiceNumber,
            $purchaseDate,
            $grandTotal,
            $notes
        );

        $purchaseStmt->execute();

        $purchaseId = $conn->insert_id;

        $purchaseStmt->close();

        // Insert purchase items
        $itemStmt = $conn->prepare("
            INSERT INTO purchase_items
            (purchase_id, product_name, quantity, unit_price, subtotal)
            VALUES (?, ?, ?, ?, ?)
        ");

        foreach ($items as $item) {

            $itemStmt->bind_param(
                "isidd",
                $purchaseId,
                $item["name"],
                $item["quantity"],
                $item["unit_price"],
                $item["subtotal"]
            );

            $itemStmt->execute();
        }

        $itemStmt->close();

        $conn->commit();

        header("Location: purchases.php?success=created");
        exit();

    } catch (Throwable $e) {

        if ($conn->errno || $conn->connect_errno === 0) {
            try {
                $conn->rollback();
            } catch (Throwable $rollbackError) {
                error_log("Purchase rollback failed: " . $rollbackError->getMessage());
            }
        }

        error_log("Purchase creation failed: " . $e->getMessage());

        $error = $e instanceof mysqli_sql_exception
            ? "Unable to save purchase. Please check the details and try again."
            : $e->getMessage();
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Create Purchase | STORA</title>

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

        h1 {
            color: #243b55;
        }

        label {
            display: block;
            margin-top: 15px;
            font-weight: bold;
        }

        input, select, textarea {
            width: 100%;
            padding: 10px;
            margin-top: 7px;
            border: 1px solid #ccc;
            border-radius: 5px;
            box-sizing: border-box;
        }

        .item-row {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr 1fr auto;
            gap: 10px;
            align-items: end;
            margin-top: 15px;
        }

        .item-row label {
            margin-top: 0;
        }

        .remove-btn {
            background: #dc3545;
            color: white;
            border: none;
            padding: 11px;
            border-radius: 5px;
            cursor: pointer;
        }

        .add-btn {
            background: #198754;
            color: white;
            border: none;
            padding: 11px 15px;
            margin-top: 20px;
            border-radius: 5px;
            cursor: pointer;
        }

        .save-btn {
            background: #243b55;
            color: white;
            border: none;
            padding: 12px 20px;
            margin-top: 25px;
            border-radius: 5px;
            cursor: pointer;
        }

        .back-btn {
            display: inline-block;
            margin-top: 20px;
            color: #243b55;
        }

        .total {
            text-align: right;
            font-size: 22px;
            font-weight: bold;
            margin-top: 25px;
        }

        .error {
            background: #f8d7da;
            color: #842029;
            padding: 12px;
            border-radius: 5px;
            margin-bottom: 15px;
        }

        @media (max-width: 700px) {
            .item-row {
                grid-template-columns: 1fr;
            }
        }

    </style>

</head>

<body>

<div class="container">

    <h1>Create New Purchase</h1>

    <p>Enter supplier and purchase details below.</p>

    <?php if ($error !== "") { ?>
        <div class="error">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php } ?>

    <form method="POST">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>"
        >

        <label>Supplier</label>

        <select name="supplier_id" required>

            <option value="">Select Supplier</option>

            <?php while ($supplier = $suppliers->fetch_assoc()) { ?>

                <option
                    value="<?= (int)$supplier["supplier_id"] ?>"
                    <?= (($_POST["supplier_id"] ?? "") == $supplier["supplier_id"]) ? "selected" : "" ?>
                >
                    <?= htmlspecialchars($supplier["supplier_name"]) ?>
                </option>

            <?php } ?>

        </select>

        <label>Invoice Number</label>

        <input
            type="text"
            name="invoice_number"
            maxlength="100"
            value="<?= htmlspecialchars($_POST["invoice_number"] ?? "") ?>"
            required
        >

        <label>Purchase Date</label>

        <input
            type="date"
            name="purchase_date"
            value="<?= htmlspecialchars($_POST["purchase_date"] ?? date("Y-m-d")) ?>"
            required
        >

        <h2>Purchase Items</h2>

        <div id="items-container">

            <div class="item-row">

                <div>
                    <label>Product Name</label>
                    <input type="text" name="product_name[]" maxlength="150" required>
                </div>

                <div>
                    <label>Quantity</label>
                    <input type="number" name="quantity[]" min="1" step="1" required>
                </div>

                <div>
                    <label>Unit Price</label>
                    <input type="number" name="unit_price[]" min="0.01" step="0.01" required>
                </div>

                <div>
                    <label>Subtotal</label>
                    <input type="text" class="subtotal" value="0.00" readonly>
                </div>

                <button type="button" class="remove-btn" onclick="removeItem(this)">
                    Remove
                </button>

            </div>

        </div>

        <button type="button" class="add-btn" onclick="addItem()">
            + Add Another Item
        </button>

        <div class="total">
            Grand Total: Rs. <span id="grand-total">0.00</span>
        </div>

        <label>Notes</label>

        <textarea name="notes" rows="4"><?= htmlspecialchars($_POST["notes"] ?? "") ?></textarea>

        <button type="submit" class="save-btn">
            Save Purchase
        </button>

    </form>

    <a href="purchases.php" class="back-btn">
        ← Back to Purchases
    </a>

</div>

<script>

    function calculateTotal() {

        let grandTotal = 0;

        document.querySelectorAll(".item-row").forEach(row => {

            const quantity = parseFloat(row.querySelector('[name="quantity[]"]').value) || 0;
            const price = parseFloat(row.querySelector('[name="unit_price[]"]').value) || 0;

            const subtotal = quantity * price;

            row.querySelector(".subtotal").value = subtotal.toFixed(2);

            grandTotal += subtotal;

        });

        document.getElementById("grand-total").textContent = grandTotal.toFixed(2);

    }

    function addItem() {

        const container = document.getElementById("items-container");

        const row = document.createElement("div");

        row.className = "item-row";

        row.innerHTML = `
            <div>
                <label>Product Name</label>
                <input type="text" name="product_name[]" maxlength="150" required>
            </div>

            <div>
                <label>Quantity</label>
                <input type="number" name="quantity[]" min="1" step="1" required>
            </div>

            <div>
                <label>Unit Price</label>
                <input type="number" name="unit_price[]" min="0.01" step="0.01" required>
            </div>

            <div>
                <label>Subtotal</label>
                <input type="text" class="subtotal" value="0.00" readonly>
            </div>

            <button type="button" class="remove-btn" onclick="removeItem(this)">
                Remove
            </button>
        `;

        container.appendChild(row);

    }

    function removeItem(button) {

        const rows = document.querySelectorAll(".item-row");

        if (rows.length > 1) {
            button.closest(".item-row").remove();
            calculateTotal();
        } else {
            alert("At least one purchase item is required.");
        }

    }

    document.addEventListener("input", function(event) {

        if (
            event.target.matches('[name="quantity[]"]') ||
            event.target.matches('[name="unit_price[]"]')
        ) {
            calculateTotal();
        }

    });

</script>

</body>
</html>
