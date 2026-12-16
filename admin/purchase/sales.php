<?php
// ==========================================
// STORA - DEPARTMENT ALLOCATION
// ==========================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['purchase_csrf'])) {
    $_SESSION['purchase_csrf'] = bin2hex(random_bytes(32));
}

$allocationMessage = '';
$allocationError = '';

function allocation_e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// ==========================================
// SAVE ALLOCATION
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals(
        $_SESSION['purchase_csrf'],
        $_POST['csrf_token'] ?? ''
    )) {
        $allocationError = "Invalid request.";
    }

    else {

        $department = trim($_POST['department_name'] ?? '');
        $itemId = (int)($_POST['item_id'] ?? 0);
        $quantity = (int)($_POST['quantity'] ?? 0);
        $date = $_POST['allocation_date'] ?? date('Y-m-d');
        $notes = trim($_POST['notes'] ?? '');

        if (
            $department === '' ||
            $itemId <= 0 ||
            $quantity <= 0 ||
            !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)
        ) {
            $allocationError = "Please enter valid allocation information.";
        }

        else {

            $conn->begin_transaction();

            try {

                $stmt = $conn->prepare(
                    "SELECT quantity, item_name
                     FROM inventory_items
                     WHERE item_id = ? AND status = 'active'
                     FOR UPDATE"
                );

                $stmt->bind_param("i", $itemId);
                $stmt->execute();

                $product = $stmt->get_result()->fetch_assoc();

                if (!$product) {
                    throw new Exception("Product not found.");
                }

                if ($product['quantity'] < $quantity) {
                    throw new Exception("Insufficient central inventory stock.");
                }

                $stmt = $conn->prepare(
                    "INSERT INTO department_allocations
                    (department_name, item_id, quantity,
                     allocation_date, notes)
                    VALUES (?, ?, ?, ?, ?)"
                );

                $stmt->bind_param(
                    "siiss",
                    $department, $itemId, $quantity, $date, $notes
                );

                if (!$stmt->execute()) {
                    throw new Exception("Allocation could not be saved.");
                }

                $stmt = $conn->prepare(
                    "UPDATE inventory_items
                     SET quantity = quantity - ?
                     WHERE item_id = ?"
                );

                $stmt->bind_param("ii", $quantity, $itemId);

                if (!$stmt->execute()) {
                    throw new Exception("Inventory update failed.");
                }

                $conn->commit();

                $allocationMessage = "Products successfully allocated to department.";

            } catch (Throwable $e) {

                $conn->rollback();
                $allocationError = $e->getMessage();

            }
        }
    }
}

// ==========================================
// PRODUCTS
// ==========================================

$products = $conn->query(
    "SELECT item_id, item_name, item_code, quantity
     FROM inventory_items
     WHERE status='active' AND quantity > 0
     ORDER BY item_name"
);

// ==========================================
// ALLOCATION STATISTICS
// ==========================================

$totalAllocations = (int)$conn->query(
    "SELECT COUNT(*) AS total
     FROM department_allocations
     WHERE status='allocated'"
)->fetch_assoc()['total'];

$totalAllocated = (int)$conn->query(
    "SELECT COALESCE(SUM(quantity),0) AS total
     FROM department_allocations
     WHERE status='allocated'"
)->fetch_assoc()['total'];

$totalDepartments = (int)$conn->query(
    "SELECT COUNT(DISTINCT department_name) AS total
     FROM department_allocations
     WHERE status='allocated'"
)->fetch_assoc()['total'];

// ==========================================
// ALLOCATION HISTORY
// ==========================================

$allocations = $conn->query(
    "SELECT a.*, i.item_name, i.item_code
     FROM department_allocations a
     JOIN inventory_items i ON a.item_id=i.item_id
     ORDER BY a.allocation_id DESC
     LIMIT 50"
);
?>

<div class="purchase-page">

    <div class="purchase-heading">
        <div>
            <h2>Department Allocation</h2>
            <p>Allocate central inventory to university departments.</p>
        </div>
    </div>

    <?php if ($allocationMessage): ?>
        <div class="purchase-alert success">
            <?= allocation_e($allocationMessage) ?>
        </div>
    <?php endif; ?>

    <?php if ($allocationError): ?>
        <div class="purchase-alert error">
            <?= allocation_e($allocationError) ?>
        </div>
    <?php endif; ?>

    <div class="purchase-stats">

        <div class="purchase-stat">
            <span>Total Allocations</span>
            <h2><?= $totalAllocations ?></h2>
            <i class="fa-solid fa-file-invoice"></i>
        </div>

        <div class="purchase-stat">
            <span>Products Allocated</span>
            <h2><?= $totalAllocated ?></h2>
            <i class="fa-solid fa-box"></i>
        </div>

        <div class="purchase-stat">
            <span>Departments Served</span>
            <h2><?= $totalDepartments ?></h2>
            <i class="fa-solid fa-building"></i>
        </div>

    </div>

    <!-- NEW ALLOCATION -->

    <div class="purchase-panel">

        <h3>New Department Allocation</h3>
        <p>Choose an inventory product and allocate its quantity.</p>

        <form method="POST" class="purchase-form">

            <input type="hidden" name="csrf_token"
                   value="<?= allocation_e($_SESSION['purchase_csrf']) ?>">

            <div class="purchase-form-grid">

                <div>
                    <label>Department Name</label>
                    <input type="text" name="department_name"
                           placeholder="Enter department name" required>
                </div>

                <div>
                    <label>Inventory Product</label>
                    <select name="item_id" required>
                        <option value="">Select Product</option>

                        <?php while ($p = $products->fetch_assoc()): ?>
                            <option value="<?= $p['item_id'] ?>">
                                <?= allocation_e($p['item_name']) ?>
                                - Available: <?= $p['quantity'] ?>
                            </option>
                        <?php endwhile; ?>

                    </select>
                </div>

                <div>
                    <label>Allocation Quantity</label>
                    <input type="number" name="quantity"
                           min="1" required>
                </div>

                <div>
                    <label>Allocation Date</label>
                    <input type="date" name="allocation_date"
                           value="<?= date('Y-m-d') ?>" required>
                </div>

                <div class="full-width">
                    <label>Notes</label>
                    <textarea name="notes"
                              placeholder="Optional allocation notes"></textarea>
                </div>

            </div>

            <button type="submit" class="purchase-btn primary">
                <i class="fa-solid fa-paper-plane"></i>
                Allocate Products
            </button>

        </form>

    </div>

    <!-- ALLOCATION HISTORY -->

    <div class="purchase-panel">

        <div class="purchase-panel-heading">
            <div>
                <h3>Allocation History</h3>
                <p>Products allocated to departments.</p>
            </div>
        </div>

        <div class="purchase-table-wrap">

            <table class="purchase-table">

                <thead>
                    <tr>
                        <th>Allocation ID</th>
                        <th>Department</th>
                        <th>Product</th>
                        <th>Item Code</th>
                        <th>Quantity</th>
                        <th>Date</th>
                        <th>Status</th>
                    </tr>
                </thead>

                <tbody>

                <?php if ($allocations && $allocations->num_rows > 0): ?>

                    <?php while ($a = $allocations->fetch_assoc()): ?>

                        <tr>
                            <td>#<?= $a['allocation_id'] ?></td>
                            <td><?= allocation_e($a['department_name']) ?></td>
                            <td><?= allocation_e($a['item_name']) ?></td>
                            <td><?= allocation_e($a['item_code']) ?></td>
                            <td><?= $a['quantity'] ?></td>
                            <td><?= allocation_e($a['allocation_date']) ?></td>
                            <td>
                                <span class="purchase-status <?= allocation_e($a['status']) ?>">
                                    <?= ucfirst($a['status']) ?>
                                </span>
                            </td>
                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="7" class="empty-row">
                            No allocation records found.
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

</div>