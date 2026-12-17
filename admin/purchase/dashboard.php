<?php
// ==========================================
// STORA - PURCHASE DASHBOARD
// ==========================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['purchase_csrf'])) {
    $_SESSION['purchase_csrf'] = bin2hex(random_bytes(32));
}

$purchaseMessage = '';
$purchaseError = '';

function purchase_e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// ==========================================
// ADD SUPPLIER / RECORD PURCHASE
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals(
        $_SESSION['purchase_csrf'],
        $_POST['csrf_token'] ?? ''
    )) {
        $purchaseError = "Invalid request. Refresh and try again.";
    }

    elseif (($_POST['action'] ?? '') === 'add_supplier') {

        $name = trim($_POST['supplier_name'] ?? '');
        $contact = trim($_POST['contact_person'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $address = trim($_POST['address'] ?? '');

        if ($name === '') {
            $purchaseError = "Supplier name is required.";
        } else {
            $stmt = $conn->prepare(
                "INSERT INTO suppliers
                (supplier_name, contact_person, phone, email, address)
                VALUES (?, ?, ?, ?, ?)"
            );

            $stmt->bind_param(
                "sssss",
                $name, $contact, $phone, $email, $address
            );

            if ($stmt->execute()) {
                $purchaseMessage = "Supplier added successfully.";
            } else {
                $purchaseError = "Unable to add supplier.";
            }
        }
    }

    elseif (($_POST['action'] ?? '') === 'add_purchase') {

        $supplierId = (int)($_POST['supplier_id'] ?? 0);
        $itemId = (int)($_POST['item_id'] ?? 0);
        $quantity = (int)($_POST['quantity'] ?? 0);
        $unitCost = (float)($_POST['unit_cost'] ?? 0);
        $invoice = trim($_POST['invoice_number'] ?? '');
        $date = $_POST['purchase_date'] ?? date('Y-m-d');
        $payment = $_POST['payment_status'] ?? 'pending';

        if (
            $supplierId <= 0 ||
            $itemId <= 0 ||
            $quantity <= 0 ||
            $unitCost <= 0 ||
            !in_array($payment, ['paid', 'pending', 'partial'], true) ||
            !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)
        ) {
            $purchaseError = "Please enter valid purchase information.";
        } else {

            $conn->begin_transaction();

            try {
                $check = $conn->prepare(
                    "SELECT item_id FROM inventory_items
                     WHERE item_id = ? AND status = 'active'
                     FOR UPDATE"
                );
                $check->bind_param("i", $itemId);
                $check->execute();

                if (!$check->get_result()->fetch_assoc()) {
                    throw new Exception("Selected product is unavailable.");
                }

                $supplierCheck = $conn->prepare(
                    "SELECT supplier_id FROM suppliers
                     WHERE supplier_id = ? AND status = 'active'"
                );
                $supplierCheck->bind_param("i", $supplierId);
                $supplierCheck->execute();

                if (!$supplierCheck->get_result()->fetch_assoc()) {
                    throw new Exception("Invalid supplier.");
                }

                $total = $quantity * $unitCost;

                $stmt = $conn->prepare(
                    "INSERT INTO purchases
                    (supplier_id, invoice_number, purchase_date,
                     total_amount, payment_status)
                    VALUES (?, ?, ?, ?, ?)"
                );

                $stmt->bind_param(
                    "issds",
                    $supplierId, $invoice, $date, $total, $payment
                );

                if (!$stmt->execute()) {
                    throw new Exception("Purchase could not be saved.");
                }

                $purchaseId = $conn->insert_id;

                $stmt = $conn->prepare(
                    "INSERT INTO purchase_items
                    (purchase_id, item_id, quantity, unit_cost, line_total)
                    VALUES (?, ?, ?, ?, ?)"
                );

                $stmt->bind_param(
                    "iiidd",
                    $purchaseId, $itemId, $quantity, $unitCost, $total
                );

                if (!$stmt->execute()) {
                    throw new Exception("Purchase item could not be saved.");
                }

                // Increase existing central inventory.
                $stmt = $conn->prepare(
                    "UPDATE inventory_items
                     SET quantity = quantity + ?
                     WHERE item_id = ?"
                );

                $stmt->bind_param("ii", $quantity, $itemId);

                if (!$stmt->execute()) {
                    throw new Exception("Inventory update failed.");
                }

                $conn->commit();

                $purchaseMessage = "Purchase recorded and inventory updated.";

            } catch (Throwable $e) {
                $conn->rollback();
                $purchaseError = $e->getMessage();
            }
        }
    }
}

// ==========================================
// DASHBOARD STATISTICS
// ==========================================

$totalPurchases = (int)$conn->query(
    "SELECT COUNT(*) AS total FROM purchases"
)->fetch_assoc()['total'];

$totalSuppliers = (int)$conn->query(
    "SELECT COUNT(*) AS total FROM suppliers WHERE status='active'"
)->fetch_assoc()['total'];

$totalSpent = (float)$conn->query(
    "SELECT COALESCE(SUM(total_amount),0) AS total
     FROM purchases"
)->fetch_assoc()['total'];

$totalPurchasedItems = (int)$conn->query(
    "SELECT COALESCE(SUM(quantity),0) AS total
     FROM purchase_items"
)->fetch_assoc()['total'];

// ==========================================
// DROPDOWN DATA
// ==========================================

$suppliers = $conn->query(
    "SELECT supplier_id, supplier_name
     FROM suppliers
     WHERE status='active'
     ORDER BY supplier_name"
);

$products = $conn->query(
    "SELECT item_id, item_name, item_code
     FROM inventory_items
     WHERE status='active'
     ORDER BY item_name"
);

// ==========================================
// RECENT PURCHASES
// ==========================================

$recentPurchases = $conn->query(
    "SELECT p.*, s.supplier_name,
     COUNT(pi.purchase_item_id) AS product_count
     FROM purchases p
     JOIN suppliers s ON p.supplier_id=s.supplier_id
     LEFT JOIN purchase_items pi ON p.purchase_id=pi.purchase_id
     GROUP BY p.purchase_id
     ORDER BY p.purchase_id DESC
     LIMIT 8"
);
?>

<div class="purchase-page">

    <div class="purchase-heading">
        <div>
            <h2>Purchase Management</h2>
            <p>Monitor supplier purchases and incoming inventory.</p>
        </div>

        <button class="purchase-btn primary"
                onclick="document.getElementById('purchaseForm').scrollIntoView({behavior:'smooth'})">
            <i class="fa-solid fa-plus"></i> Add New Purchase
        </button>
    </div>

    <?php if ($purchaseMessage): ?>
        <div class="purchase-alert success">
            <?= purchase_e($purchaseMessage) ?>
        </div>
    <?php endif; ?>

    <?php if ($purchaseError): ?>
        <div class="purchase-alert error">
            <?= purchase_e($purchaseError) ?>
        </div>
    <?php endif; ?>

    <div class="purchase-stats">

        <div class="purchase-stat">
            <span>Total Purchases</span>
            <h2><?= $totalPurchases ?></h2>
            <i class="fa-solid fa-cart-shopping"></i>
        </div>

        <div class="purchase-stat">
            <span>Products Purchased</span>
            <h2><?= $totalPurchasedItems ?></h2>
            <i class="fa-solid fa-boxes-stacked"></i>
        </div>

        <div class="purchase-stat">
            <span>Active Suppliers</span>
            <h2><?= $totalSuppliers ?></h2>
            <i class="fa-solid fa-truck"></i>
        </div>

        <div class="purchase-stat">
            <span>Total Purchase Amount</span>
            <h2>Rs. <?= number_format($totalSpent, 2) ?></h2>
            <i class="fa-solid fa-money-bill-wave"></i>
        </div>

    </div>

    <!-- ADD PURCHASE -->

    <div class="purchase-panel" id="purchaseForm">

        <div class="purchase-panel-heading">
            <div>
                <h3>Record New Purchase</h3>
                <p>Record products received from a supplier.</p>
            </div>
        </div>

        <form method="POST" class="purchase-form">

            <input type="hidden" name="csrf_token"
                   value="<?= purchase_e($_SESSION['purchase_csrf']) ?>">

            <input type="hidden" name="action" value="add_purchase">

            <div class="purchase-form-grid">

                <div>
                    <label>Supplier</label>
                    <select name="supplier_id" required>
                        <option value="">Select Supplier</option>
                        <?php while ($s = $suppliers->fetch_assoc()): ?>
                            <option value="<?= $s['supplier_id'] ?>">
                                <?= purchase_e($s['supplier_name']) ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>

                <div>
                    <label>Inventory Product</label>
                    <select name="item_id" required>
                        <option value="">Select Product</option>
                        <?php while ($p = $products->fetch_assoc()): ?>
                            <option value="<?= $p['item_id'] ?>">
                                <?= purchase_e($p['item_name']) ?>
                                (<?= purchase_e($p['item_code']) ?>)
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>

                <div>
                    <label>Invoice Number</label>
                    <input type="text" name="invoice_number"
                           placeholder="Invoice number">
                </div>

                <div>
                    <label>Purchase Date</label>
                    <input type="date" name="purchase_date"
                           value="<?= date('Y-m-d') ?>" required>
                </div>

                <div>
                    <label>Quantity Received</label>
                    <input type="number" name="quantity"
                           min="1" required>
                </div>

                <div>
                    <label>Unit Cost (Rs.)</label>
                    <input type="number" name="unit_cost"
                           min="0.01" step="0.01" required>
                </div>

                <div>
                    <label>Payment Status</label>
                    <select name="payment_status">
                        <option value="pending">Pending</option>
                        <option value="paid">Paid</option>
                        <option value="partial">Partial</option>
                    </select>
                </div>

            </div>

            <button class="purchase-btn primary" type="submit">
                Save Purchase
            </button>

        </form>

    </div>

    <!-- ADD SUPPLIER -->

    <div class="purchase-panel">

        <h3>Add New Supplier</h3>

        <form method="POST" class="purchase-form">

            <input type="hidden" name="csrf_token"
                   value="<?= purchase_e($_SESSION['purchase_csrf']) ?>">

            <input type="hidden" name="action" value="add_supplier">

            <div class="purchase-form-grid">

                <div>
                    <label>Supplier Name</label>
                    <input type="text" name="supplier_name" required>
                </div>

                <div>
                    <label>Contact Person</label>
                    <input type="text" name="contact_person">
                </div>

                <div>
                    <label>Phone</label>
                    <input type="text" name="phone">
                </div>

                <div>
                    <label>Email</label>
                    <input type="email" name="email">
                </div>

                <div class="full-width">
                    <label>Address</label>
                    <input type="text" name="address">
                </div>

            </div>

            <button class="purchase-btn secondary" type="submit">
                Add Supplier
            </button>

        </form>

    </div>

    <!-- RECENT PURCHASES -->

    <div class="purchase-panel">

        <div class="purchase-panel-heading">
            <div>
                <h3>Recent Purchases</h3>
                <p>Latest supplier purchase records.</p>
            </div>
        </div>

        <div class="purchase-table-wrap">

            <table class="purchase-table">

                <thead>
                    <tr>
                        <th>Purchase ID</th>
                        <th>Supplier</th>
                        <th>Invoice</th>
                        <th>Date</th>
                        <th>Products</th>
                        <th>Amount</th>
                        <th>Payment</th>
                    </tr>
                </thead>

                <tbody>

                <?php if ($recentPurchases && $recentPurchases->num_rows > 0): ?>

                    <?php while ($row = $recentPurchases->fetch_assoc()): ?>

                        <tr>
                            <td>#<?= $row['purchase_id'] ?></td>
                            <td><?= purchase_e($row['supplier_name']) ?></td>
                            <td><?= purchase_e($row['invoice_number']) ?></td>
                            <td><?= purchase_e($row['purchase_date']) ?></td>
                            <td><?= $row['product_count'] ?></td>
                            <td>Rs. <?= number_format($row['total_amount'], 2) ?></td>
                            <td>
                                <span class="purchase-status <?= purchase_e($row['payment_status']) ?>">
                                    <?= ucfirst($row['payment_status']) ?>
                                </span>
                            </td>
                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="7" class="empty-row">
                            No purchases recorded yet.
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

</div>