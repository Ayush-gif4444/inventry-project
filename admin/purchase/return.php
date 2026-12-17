<?php
// ==================================================
// STORA - RETURN & REFUND MANAGEMENT
// Administrator Dashboard
// ==================================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ==================================================
// CSRF PROTECTION
// ==================================================

if (empty($_SESSION['purchase_csrf'])) {
    $_SESSION['purchase_csrf'] = bin2hex(random_bytes(32));
}

$returnMessage = '';
$returnError = '';

function return_e($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

// ==================================================
// HELPER: VALIDATE DATE
// ==================================================

function return_valid_date($date) {

    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m)) {
        return false;
    }

    return checkdate(
        (int)$m[2],
        (int)$m[3],
        (int)$m[1]
    );
}

// ==================================================
// HANDLE FORM SUBMISSIONS
// ==================================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['purchase_csrf'], $token)
    ) {

        $returnError = "Invalid request. Please refresh the page.";

    } else {

        $action = $_POST['action'] ?? '';

        // ==========================================
        // 1. ADD NEW RETURN
        // ==========================================

        if ($action === 'add_return') {

            $itemId = filter_input(
                INPUT_POST,
                'item_id',
                FILTER_VALIDATE_INT
            );

            $supplierId = filter_input(
                INPUT_POST,
                'supplier_id',
                FILTER_VALIDATE_INT
            );

            $quantity = filter_input(
                INPUT_POST,
                'quantity',
                FILTER_VALIDATE_INT
            );

            $returnDate = trim($_POST['return_date'] ?? '');
            $reason = trim($_POST['reason'] ?? '');

            if (
                !$itemId ||
                $itemId <= 0 ||
                $supplierId === false ||
                $supplierId === null ||
                $supplierId < 0 ||
                !$quantity ||
                $quantity <= 0 ||
                !return_valid_date($returnDate)
            ) {

                $returnError = "Please enter valid return information.";

            } else {

                try {

                    // Check product exists.
                    $stmt = $conn->prepare(
                        "SELECT item_id
                         FROM inventory_items
                         WHERE item_id = ?"
                    );

                    $stmt->bind_param("i", $itemId);
                    $stmt->execute();

                    if (!$stmt->get_result()->fetch_assoc()) {
                        throw new Exception("Selected product does not exist.");
                    }

                    // Check supplier if selected.
                    if ($supplierId > 0) {

                        $stmt = $conn->prepare(
                            "SELECT supplier_id
                             FROM suppliers
                             WHERE supplier_id = ?
                             AND status = 'active'"
                        );

                        $stmt->bind_param("i", $supplierId);
                        $stmt->execute();

                        if (!$stmt->get_result()->fetch_assoc()) {
                            throw new Exception("Selected supplier is unavailable.");
                        }

                    }

                    // Create return request.
                    $stmt = $conn->prepare(
                        "INSERT INTO purchase_returns
                        (
                            item_id,
                            supplier_id,
                            quantity,
                            return_date,
                            reason,
                            status,
                            refund_amount,
                            refund_status
                        )
                        VALUES (
                            ?, NULLIF(?, 0), ?, ?, ?,
                            'pending', 0, 'pending'
                        )"
                    );

                    $stmt->bind_param(
                        "iiiss",
                        $itemId,
                        $supplierId,
                        $quantity,
                        $returnDate,
                        $reason
                    );

                    if (!$stmt->execute()) {
                        throw new Exception("Unable to create return request.");
                    }

                    $returnMessage = "New return request added successfully.";

                } catch (Throwable $e) {

                    $returnError = $e->getMessage();

                }
            }
        }

        // ==========================================
        // 2. APPROVE RETURN
        // ==========================================

        elseif ($action === 'approve') {

            $returnId = filter_input(
                INPUT_POST,
                'return_id',
                FILTER_VALIDATE_INT
            );

            if (!$returnId || $returnId <= 0) {

                $returnError = "Invalid return ID.";

            } else {

                $conn->begin_transaction();

                try {

                    // Lock return record.
                    $stmt = $conn->prepare(
                        "SELECT
                            return_id,
                            item_id,
                            quantity,
                            status
                         FROM purchase_returns
                         WHERE return_id = ?
                         FOR UPDATE"
                    );

                    $stmt->bind_param("i", $returnId);
                    $stmt->execute();

                    $record = $stmt->get_result()->fetch_assoc();

                    if (!$record) {
                        throw new Exception("Return record not found.");
                    }

                    if ($record['status'] !== 'pending') {
                        throw new Exception("Only pending returns can be approved.");
                    }

                    // Lock inventory product.
                    $stmt = $conn->prepare(
                        "SELECT item_id, quantity
                         FROM inventory_items
                         WHERE item_id = ?
                         FOR UPDATE"
                    );

                    $stmt->bind_param("i", $record['item_id']);
                    $stmt->execute();

                    $product = $stmt->get_result()->fetch_assoc();

                    if (!$product) {
                        throw new Exception("Inventory product not found.");
                    }

                    // Check sufficient stock.
                    if ($product['quantity'] < $record['quantity']) {
                        throw new Exception(
                            "Insufficient central inventory quantity for this return."
                        );
                    }

                    // Deduct supplier-returned quantity.
                    $stmt = $conn->prepare(
                        "UPDATE inventory_items
                         SET quantity = quantity - ?
                         WHERE item_id = ?
                         AND quantity >= ?"
                    );

                    $stmt->bind_param(
                        "iii",
                        $record['quantity'],
                        $record['item_id'],
                        $record['quantity']
                    );

                    if (!$stmt->execute() || $stmt->affected_rows !== 1) {
                        throw new Exception("Inventory update failed.");
                    }

                    // Approve return.
                    $stmt = $conn->prepare(
                        "UPDATE purchase_returns
                         SET status = 'approved'
                         WHERE return_id = ?
                         AND status = 'pending'"
                    );

                    $stmt->bind_param("i", $returnId);

                    if (!$stmt->execute() || $stmt->affected_rows !== 1) {
                        throw new Exception("Unable to approve return.");
                    }

                    $conn->commit();

                    $returnMessage =
                        "Return approved and central inventory updated successfully.";

                } catch (Throwable $e) {

                    $conn->rollback();
                    $returnError = $e->getMessage();

                }
            }
        }

        // ==========================================
        // 3. REJECT RETURN
        // ==========================================

        elseif ($action === 'reject') {

            $returnId = filter_input(
                INPUT_POST,
                'return_id',
                FILTER_VALIDATE_INT
            );

            if (!$returnId || $returnId <= 0) {

                $returnError = "Invalid return ID.";

            } else {

                $stmt = $conn->prepare(
                    "UPDATE purchase_returns
                     SET status = 'rejected'
                     WHERE return_id = ?
                     AND status = 'pending'"
                );

                $stmt->bind_param("i", $returnId);

                if ($stmt->execute() && $stmt->affected_rows === 1) {

                    $returnMessage = "Return rejected successfully.";

                } else {

                    $returnError = "Only pending returns can be rejected.";

                }
            }
        }

        // ==========================================
        // 4. PROCESS REFUND
        // ==========================================

        elseif ($action === 'refund') {

            $returnId = filter_input(
                INPUT_POST,
                'return_id',
                FILTER_VALIDATE_INT
            );

            $amount = filter_input(
                INPUT_POST,
                'refund_amount',
                FILTER_VALIDATE_FLOAT
            );

            $method = trim($_POST['refund_method'] ?? '');
            $refundDate = trim($_POST['refund_date'] ?? '');

            $allowedMethods = [
                'Cash',
                'Bank Transfer',
                'Other'
            ];

            if (
                !$returnId ||
                $returnId <= 0 ||
                $amount === false ||
                $amount === null ||
                $amount <= 0 ||
                !in_array($method, $allowedMethods, true) ||
                !return_valid_date($refundDate)
            ) {

                $returnError = "Please enter valid refund information.";

            } else {

                $conn->begin_transaction();

                try {

                    // Lock approved return.
                    $stmt = $conn->prepare(
                        "SELECT return_id, status, refund_status
                         FROM purchase_returns
                         WHERE return_id = ?
                         FOR UPDATE"
                    );

                    $stmt->bind_param("i", $returnId);
                    $stmt->execute();

                    $record = $stmt->get_result()->fetch_assoc();

                    if (!$record) {
                        throw new Exception("Return record not found.");
                    }

                    if (
                        $record['status'] !== 'approved' ||
                        $record['refund_status'] !== 'pending'
                    ) {
                        throw new Exception(
                            "Only approved and unprocessed returns can be refunded."
                        );
                    }

                    // Save refund information.
                    $stmt = $conn->prepare(
                        "UPDATE purchase_returns
                         SET
                            status = 'refunded',
                            refund_amount = ?,
                            refund_method = ?,
                            refund_date = ?,
                            refund_status = 'completed'
                         WHERE return_id = ?"
                    );

                    $stmt->bind_param(
                        "dssi",
                        $amount,
                        $method,
                        $refundDate,
                        $returnId
                    );

                    if (!$stmt->execute()) {
                        throw new Exception("Unable to process refund.");
                    }

                    $conn->commit();

                    $returnMessage = "Refund recorded successfully.";

                } catch (Throwable $e) {

                    $conn->rollback();
                    $returnError = $e->getMessage();

                }
            }
        }

        else {

            $returnError = "Invalid action.";

        }
    }
}

// ==================================================
// DASHBOARD STATISTICS
// ==================================================

$totalReturns = (int)$conn->query(
    "SELECT COUNT(*) AS total
     FROM purchase_returns"
)->fetch_assoc()['total'];

$pendingReturns = (int)$conn->query(
    "SELECT COUNT(*) AS total
     FROM purchase_returns
     WHERE status = 'pending'"
)->fetch_assoc()['total'];

$approvedReturns = (int)$conn->query(
    "SELECT COUNT(*) AS total
     FROM purchase_returns
     WHERE status = 'approved'"
)->fetch_assoc()['total'];

$rejectedReturns = (int)$conn->query(
    "SELECT COUNT(*) AS total
     FROM purchase_returns
     WHERE status = 'rejected'"
)->fetch_assoc()['total'];

$refundedReturns = (int)$conn->query(
    "SELECT COUNT(*) AS total
     FROM purchase_returns
     WHERE status = 'refunded'"
)->fetch_assoc()['total'];

$totalRefundAmount = (float)$conn->query(
    "SELECT COALESCE(SUM(refund_amount), 0) AS total
     FROM purchase_returns
     WHERE refund_status = 'completed'"
)->fetch_assoc()['total'];

// ==================================================
// PRODUCT AND SUPPLIER DROPDOWNS
// ==================================================

$products = $conn->query(
    "SELECT item_id, item_name, item_code
     FROM inventory_items
     ORDER BY item_name"
);

$suppliers = $conn->query(
    "SELECT supplier_id, supplier_name
     FROM suppliers
     WHERE status = 'active'
     ORDER BY supplier_name"
);

// ==================================================
// RETURN RECORDS
// ==================================================

$returns = $conn->query(
    "SELECT
        r.*,
        i.item_name,
        i.item_code,
        s.supplier_name
     FROM purchase_returns r
     INNER JOIN inventory_items i
        ON r.item_id = i.item_id
     LEFT JOIN suppliers s
        ON r.supplier_id = s.supplier_id
     ORDER BY r.return_id DESC"
);
?>

<!-- ==================================================
     PAGE CONTENT
================================================== -->

<div class="purchase-page">

    <!-- PAGE HEADER -->

    <div class="purchase-heading">

        <div>
            <h2>Return & Refund Management</h2>

            <p>
                Manage returned products, return requests
                and supplier refunds.
            </p>
        </div>

    </div>


    <!-- ALERT MESSAGES -->

    <?php if ($returnMessage): ?>

        <div class="purchase-alert success">
            <i class="fa-solid fa-circle-check"></i>

            <?= return_e($returnMessage) ?>
        </div>

    <?php endif; ?>


    <?php if ($returnError): ?>

        <div class="purchase-alert error">
            <i class="fa-solid fa-circle-exclamation"></i>

            <?= return_e($returnError) ?>
        </div>

    <?php endif; ?>


    <!-- ==================================================
         SUMMARY CARDS
    ================================================== -->

    <div class="purchase-stats">

        <div class="purchase-stat">
            <span>Total Returns</span>

            <h2><?= $totalReturns ?></h2>

            <i class="fa-solid fa-rotate-left"></i>
        </div>


        <div class="purchase-stat">
            <span>Pending Returns</span>

            <h2><?= $pendingReturns ?></h2>

            <i class="fa-solid fa-clock"></i>
        </div>


        <div class="purchase-stat">
            <span>Approved Returns</span>

            <h2><?= $approvedReturns ?></h2>

            <i class="fa-solid fa-circle-check"></i>
        </div>


        <div class="purchase-stat">
            <span>Rejected Returns</span>

            <h2><?= $rejectedReturns ?></h2>

            <i class="fa-solid fa-circle-xmark"></i>
        </div>


        <div class="purchase-stat">
            <span>Refunded Returns</span>

            <h2><?= $refundedReturns ?></h2>

            <i class="fa-solid fa-money-bill-transfer"></i>
        </div>


        <div class="purchase-stat">
            <span>Total Refund Amount</span>

            <h2>
                Rs. <?= number_format($totalRefundAmount, 2) ?>
            </h2>

            <i class="fa-solid fa-wallet"></i>
        </div>

    </div>


    <!-- ==================================================
         MAIN ACTION BUTTONS
    ================================================== -->

    <div class="return-actions">

        <button
            type="button"
            class="purchase-btn primary"
            onclick="returnScrollTo('newReturn')"
        >
            <i class="fa-solid fa-plus"></i>

            Add New Return
        </button>


        <button
            type="button"
            class="purchase-btn secondary"
            onclick="returnScrollTo('refundSection')"
        >
            <i class="fa-solid fa-money-bill-transfer"></i>

            Process Refund
        </button>


        <button
            type="button"
            class="purchase-btn secondary"
            onclick="returnScrollTo('returnRecords')"
        >
            <i class="fa-solid fa-list"></i>

            View All Returns
        </button>

    </div>


    <!-- ==================================================
         ADD NEW RETURN FORM
    ================================================== -->

    <div class="purchase-panel" id="newReturn">

        <div class="purchase-panel-heading">

            <div>
                <h3>Add New Return</h3>

                <p>
                    Record a product being returned to its supplier.
                </p>
            </div>

            <i class="fa-solid fa-box-open"></i>

        </div>


        <form method="POST" class="purchase-form">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= return_e($_SESSION['purchase_csrf']) ?>"
            >

            <input
                type="hidden"
                name="action"
                value="add_return"
            >


            <div class="purchase-form-grid">


                <!-- PRODUCT -->

                <div>

                    <label>Product Name</label>

                    <select name="item_id" required>

                        <option value="">
                            Select Inventory Product
                        </option>

                        <?php while ($product = $products->fetch_assoc()): ?>

                            <option value="<?= (int)$product['item_id'] ?>">

                                <?= return_e($product['item_name']) ?>

                                (<?= return_e($product['item_code']) ?>)

                            </option>

                        <?php endwhile; ?>

                    </select>

                </div>


                <!-- SUPPLIER -->

                <div>

                    <label>Supplier</label>

                    <select name="supplier_id">

                        <option value="0">
                            Select Supplier
                        </option>

                        <?php while ($supplier = $suppliers->fetch_assoc()): ?>

                            <option value="<?= (int)$supplier['supplier_id'] ?>">

                                <?= return_e($supplier['supplier_name']) ?>

                            </option>

                        <?php endwhile; ?>

                    </select>

                </div>


                <!-- QUANTITY -->

                <div>

                    <label>Return Quantity</label>

                    <input
                        type="number"
                        name="quantity"
                        min="1"
                        placeholder="Enter quantity"
                        required
                    >

                </div>


                <!-- RETURN DATE -->

                <div>

                    <label>Return Date</label>

                    <input
                        type="date"
                        name="return_date"
                        value="<?= date('Y-m-d') ?>"
                        max="<?= date('Y-m-d') ?>"
                        required
                    >

                </div>


                <!-- REASON -->

                <div class="full-width">

                    <label>Return Reason</label>

                    <textarea
                        name="reason"
                        rows="3"
                        placeholder="Enter the reason for returning the product..."
                    ></textarea>

                </div>


            </div>


            <button
                type="submit"
                class="purchase-btn primary"
            >

                <i class="fa-solid fa-plus"></i>

                Submit Return Request

            </button>

        </form>

    </div>


    <!-- ==================================================
         ALL RETURN RECORDS
    ================================================== -->

    <div class="purchase-panel" id="returnRecords">

        <div class="purchase-panel-heading">

            <div>
                <h3>All Return Records</h3>

                <p>
                    View, approve or reject return requests.
                </p>
            </div>

        </div>


        <div class="purchase-table-wrap">

            <table class="purchase-table">

                <thead>

                    <tr>

                        <th>RETURN ID</th>

                        <th>ITEM NAME</th>

                        <th>SUPPLIER</th>

                        <th>QUANTITY</th>

                        <th>RETURN DATE</th>

                        <th>STATUS</th>

                        <th>REFUNDED DATE</th>

                        <th>ACTION</th>

                    </tr>

                </thead>


                <tbody>

                <?php if ($returns && $returns->num_rows > 0): ?>

                    <?php while ($return = $returns->fetch_assoc()): ?>

                        <tr>

                            <!-- RETURN ID -->

                            <td>
                                <strong>
                                    #<?= (int)$return['return_id'] ?>
                                </strong>
                            </td>


                            <!-- ITEM -->

                            <td>

                                <?= return_e($return['item_name']) ?>

                                <small class="table-subtext">

                                    <?= return_e($return['item_code']) ?>

                                </small>

                            </td>


                            <!-- SUPPLIER -->

                            <td>

                                <?= return_e(
                                    $return['supplier_name'] ?? 'Not specified'
                                ) ?>

                            </td>


                            <!-- QUANTITY -->

                            <td>
                                <?= (int)$return['quantity'] ?>
                            </td>


                            <!-- RETURN DATE -->

                            <td>
                                <?= return_e($return['return_date']) ?>
                            </td>


                            <!-- STATUS -->

                            <td>

                                <span class="purchase-status <?= return_e($return['status']) ?>">

                                    <?= ucfirst(return_e($return['status'])) ?>

                                </span>

                            </td>


                            <!-- REFUND DATE -->

                            <td>

                                <?php if ($return['refund_date']): ?>

                                    <?= return_e($return['refund_date']) ?>

                                <?php else: ?>

                                    —

                                <?php endif; ?>

                            </td>


                            <!-- ACTION -->

                            <td>

                                <?php if ($return['status'] === 'pending'): ?>

                                    <div class="return-row-actions">


                                        <!-- APPROVE -->

                                        <form method="POST">

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= return_e($_SESSION['purchase_csrf']) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="return_id"
                                                value="<?= (int)$return['return_id'] ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="approve"
                                            >

                                            <button
                                                type="submit"
                                                class="small-action approve"
                                                onclick="return confirm('Approve this supplier return? Inventory quantity will be deducted.')"
                                            >
                                                Approve
                                            </button>

                                        </form>


                                        <!-- REJECT -->

                                        <form method="POST">

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= return_e($_SESSION['purchase_csrf']) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="return_id"
                                                value="<?= (int)$return['return_id'] ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="reject"
                                            >

                                            <button
                                                type="submit"
                                                class="small-action reject"
                                                onclick="return confirm('Reject this return request?')"
                                            >
                                                Reject
                                            </button>

                                        </form>

                                    </div>


                                <?php elseif ($return['status'] === 'approved'): ?>


                                    <button
                                        type="button"
                                        class="small-action refund-trigger"
                                        onclick="openReturnRefund(<?= (int)$return['return_id'] ?>)"
                                    >

                                        Process Refund

                                    </button>


                                <?php elseif ($return['status'] === 'refunded'): ?>


                                    <span class="purchase-status completed">

                                        Refunded

                                    </span>


                                <?php elseif ($return['status'] === 'rejected'): ?>


                                    <span class="table-subtext">

                                        No action available

                                    </span>


                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>

                        <td colspan="8" class="empty-row">

                            <i class="fa-solid fa-box-open"></i>

                            <p>No return records found.</p>

                        </td>

                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>


    <!-- ==================================================
         REFUND INFORMATION
    ================================================== -->

    <div class="purchase-panel" id="refundSection">

        <div class="purchase-panel-heading">

            <div>

                <h3>Process Refund</h3>

                <p>
                    Enter refund information for an approved return.
                </p>

            </div>

            <i class="fa-solid fa-wallet"></i>

        </div>


        <form method="POST" class="purchase-form">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= return_e($_SESSION['purchase_csrf']) ?>"
            >

            <input
                type="hidden"
                name="action"
                value="refund"
            >


            <div class="purchase-form-grid">


                <!-- RETURN ID -->

                <div>

                    <label>Return ID</label>

                    <input
                        type="number"
                        name="return_id"
                        id="refundReturnId"
                        min="1"
                        placeholder="Enter approved return ID"
                        required
                    >

                </div>


                <!-- REFUND AMOUNT -->

                <div>

                    <label>Refund Amount (Rs.)</label>

                    <input
                        type="number"
                        name="refund_amount"
                        min="0.01"
                        step="0.01"
                        placeholder="Enter refund amount"
                        required
                    >

                </div>


                <!-- REFUND METHOD -->

                <div>

                    <label>Refund Method</label>

                    <select name="refund_method" required>

                        <option value="">
                            Select Refund Method
                        </option>

                        <option value="Cash">
                            Cash
                        </option>

                        <option value="Bank Transfer">
                            Bank Transfer
                        </option>

                        <option value="Other">
                            Other
                        </option>

                    </select>

                </div>


                <!-- REFUND DATE -->

                <div>

                    <label>Refund Date</label>

                    <input
                        type="date"
                        name="refund_date"
                        value="<?= date('Y-m-d') ?>"
                        max="<?= date('Y-m-d') ?>"
                        required
                    >

                </div>


            </div>


            <button
                type="submit"
                class="purchase-btn primary"
                onclick="return confirm('Confirm that this supplier refund has actually been completed?')"
            >

                <i class="fa-solid fa-check"></i>

                Confirm Refund

            </button>

        </form>

    </div>


</div>


<!-- ==================================================
     JAVASCRIPT
================================================== -->

<script>

function returnScrollTo(elementId) {

    const element = document.getElementById(elementId);

    if (element) {

        element.scrollIntoView({
            behavior: 'smooth',
            block: 'start'
        });

    }

}


function openReturnRefund(returnId) {

    const input = document.getElementById('refundReturnId');

    input.value = returnId;

    returnScrollTo('refundSection');

    input.focus();

}

</script>