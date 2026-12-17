
<?php
// ==========================================
// STORA - EDIT INVENTORY PRODUCT
// This page loads inside index.php
// ==========================================

$errors = [];
$product = null;
$categories = [];
$successMessage = '';

// ==========================================
// GET PRODUCT ID
// ==========================================

$productId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$productId || $productId <= 0) {
    echo '<div class="inventory-alert error">Invalid product ID.</div>';
    return;
}

// ==========================================
// LOAD PRODUCT
// ==========================================

$stmt = $conn->prepare(
    "SELECT *
     FROM inventory_items
     WHERE item_id = ?
     LIMIT 1"
);

if (!$stmt) {
    error_log("STORA SQL error: " . $conn->error);
    echo '<div class="inventory-alert error">Unable to load product.</div>';
    return;
}

$stmt->bind_param("i", $productId);
$stmt->execute();

$result = $stmt->get_result();
$product = $result->fetch_assoc();

$stmt->close();

if (!$product) {
    echo '<div class="inventory-alert error">Product not found.</div>';
    return;
}

// ==========================================
// INITIAL FORM VALUES
// ==========================================

$old = [
    'item_name' => $product['item_name'],
    'category_id' => (string)$product['category_id'],
    'item_type' => $product['item_type'],
    'unit' => $product['unit'],
    'quantity' => (string)$product['quantity'],
    'minimum_stock' => (string)$product['minimum_stock'],
    'description' => $product['description'] ?? '',
    'status' => $product['status']
];

// ==========================================
// SUCCESS MESSAGE
// ==========================================

$successMessage = $_SESSION['inventory_success'] ?? '';
unset($_SESSION['inventory_success']);

// ==========================================
// LOAD CATEGORIES
// Show active categories plus the product's
// current category, even if inactive.
// ==========================================

$stmt = $conn->prepare(
    "SELECT category_id, category_name, status
     FROM categories
     WHERE status = 'active'
        OR category_id = ?
     ORDER BY category_name ASC"
);

if ($stmt) {
    $currentCategoryId = (int)$product['category_id'];

    $stmt->bind_param("i", $currentCategoryId);
    $stmt->execute();

    $categoryResult = $stmt->get_result();

    while ($category = $categoryResult->fetch_assoc()) {
        $categories[] = $category;
    }

    $stmt->close();
} else {
    error_log("STORA category query error: " . $conn->error);
    $errors[] = "Unable to load product categories.";
}

// ==========================================
// HANDLE FORM SUBMISSION
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Keep submitted values
    foreach ($old as $key => $value) {
        if (isset($_POST[$key]) && !is_array($_POST[$key])) {
            $old[$key] = trim((string)$_POST[$key]);
        }
    }

    // ======================================
    // CSRF VALIDATION
    // ======================================

    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $errors[] = "Invalid session token. Please refresh the page.";
    }

    // ======================================
    // PRODUCT NAME VALIDATION
    // ======================================

    if (
        $old['item_name'] === '' ||
        mb_strlen($old['item_name']) > 150
    ) {
        $errors[] = "Product name is required (maximum 150 characters).";
    }

    // ======================================
    // CATEGORY VALIDATION
    // ======================================

    $validCategoryIds = array_map(
        static fn($category) => (string)$category['category_id'],
        $categories
    );

    if (
        $old['category_id'] === '' ||
        !in_array($old['category_id'], $validCategoryIds, true)
    ) {
        $errors[] = "Please select a valid category.";
    }

    // ======================================
    // ITEM TYPE VALIDATION
    // ======================================

    if (!in_array($old['item_type'], ['consumable', 'asset'], true)) {
        $errors[] = "Please select a valid item type.";
    }

    // ======================================
    // UNIT VALIDATION
    // ======================================

    if (
        $old['unit'] === '' ||
        mb_strlen($old['unit']) > 30
    ) {
        $errors[] = "Unit is required (maximum 30 characters).";
    }

    // ======================================
    // QUANTITY VALIDATION
    // ======================================

    if (
        filter_var($old['quantity'], FILTER_VALIDATE_INT) === false ||
        (int)$old['quantity'] < 0
    ) {
        $errors[] = "Quantity must be a non-negative whole number.";
    }

    // ======================================
    // MINIMUM STOCK VALIDATION
    // ======================================

    if (
        filter_var($old['minimum_stock'], FILTER_VALIDATE_INT) === false ||
        (int)$old['minimum_stock'] < 0
    ) {
        $errors[] = "Minimum stock must be a non-negative whole number.";
    }

    // ======================================
    // DESCRIPTION VALIDATION
    // ======================================

    if (mb_strlen($old['description']) > 2000) {
        $errors[] = "Description cannot exceed 2000 characters.";
    }

    // ======================================
    // STATUS VALIDATION
    // ======================================

    if (!in_array($old['status'], ['active', 'inactive'], true)) {
        $errors[] = "Please select a valid product status.";
    }

    // ======================================
    // UPDATE PRODUCT
    // ======================================

    if (empty($errors)) {

        $itemName = $old['item_name'];
        $categoryId = (int)$old['category_id'];
        $itemType = $old['item_type'];
        $unit = $old['unit'];
        $quantity = (int)$old['quantity'];
        $minimumStock = (int)$old['minimum_stock'];
        $description = $old['description'];
        $status = $old['status'];

        $stmt = $conn->prepare(
            "UPDATE inventory_items
             SET
                item_name = ?,
                category_id = ?,
                item_type = ?,
                unit = ?,
                quantity = ?,
                minimum_stock = ?,
                description = ?,
                status = ?
             WHERE item_id = ?"
        );

        if (!$stmt) {

            error_log("STORA update prepare error: " . $conn->error);
            $errors[] = "Unable to prepare product update.";

        } else {

            $stmt->bind_param(
                "sissiissi",
                $itemName,
                $categoryId,
                $itemType,
                $unit,
                $quantity,
                $minimumStock,
                $description,
                $status,
                $productId
            );

            if ($stmt->execute()) {

                $stmt->close();

                $_SESSION['inventory_success'] =
                    "Product updated successfully!";

                header("Location: index.php?page=edit&id=" . $productId);
                exit;

            } else {

                error_log("STORA update error: " . $stmt->error);

                $errors[] = "Product could not be updated. Please try again.";

                $stmt->close();
            }
        }
    }
}

// ==========================================
// HELPER FOR SAFE OUTPUT
// ==========================================

function editProductEscape($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

?>

<!-- ==========================================
     PAGE HEADING
========================================== -->

<div class="inventory-page-heading">

    <div>
        <h1>Edit Product</h1>
        <p>Update the information of your inventory product.</p>
    </div>

    <a href="index.php?page=view" class="inventory-back-link">
        <i class="fa-solid fa-arrow-left"></i>
        View Inventory
    </a>

</div>


<!-- ==========================================
     SUCCESS MESSAGE
========================================== -->

<?php if (!empty($successMessage)): ?>

    <div class="inventory-alert success">
        <i class="fa-solid fa-circle-check"></i>
        <?php echo editProductEscape($successMessage); ?>
    </div>

<?php endif; ?>


<!-- ==========================================
     ERROR MESSAGES
========================================== -->

<?php if (!empty($errors)): ?>

    <div class="inventory-alert error" role="alert">

        <strong>Please correct the following:</strong>

        <ul>
            <?php foreach ($errors as $error): ?>
                <li><?php echo editProductEscape($error); ?></li>
            <?php endforeach; ?>
        </ul>

    </div>

<?php endif; ?>


<!-- ==========================================
     EDIT PRODUCT FORM
========================================== -->

<div class="inventory-form-card">

    <div class="inventory-form-card-heading">

        <div class="inventory-form-icon">
            <i class="fa-solid fa-pen-to-square"></i>
        </div>

        <div>
            <h2>Product Information</h2>
            <p>Update the product details below.</p>
        </div>

    </div>


    <form
        method="POST"
        action="index.php?page=edit&id=<?php echo (int)$productId; ?>"
        class="inventory-form"
        autocomplete="off"
    >

        <input
            type="hidden"
            name="csrf_token"
            value="<?php echo editProductEscape(generateCSRFToken()); ?>"
        >


        <div class="inventory-form-grid">


            <!-- PRODUCT NAME -->

            <div class="inventory-field">

                <label for="item_name">
                    Product Name <span>*</span>
                </label>

                <input
                    type="text"
                    id="item_name"
                    name="item_name"
                    maxlength="150"
                    required
                    value="<?php echo editProductEscape($old['item_name']); ?>"
                >

            </div>


            <!-- PRODUCT CODE -->

            <div class="inventory-field">

                <label for="item_code">
                    Product Code
                </label>

                <input
                    type="text"
                    id="item_code"
                    value="<?php echo editProductEscape($product['item_code']); ?>"
                    readonly
                >

                <small>
                    Product code cannot be changed.
                </small>

            </div>


            <!-- CATEGORY -->

            <div class="inventory-field">

                <label for="category_id">
                    Category <span>*</span>
                </label>

                <select
                    id="category_id"
                    name="category_id"
                    required
                >

                    <?php foreach ($categories as $category): ?>

                        <option
                            value="<?php echo (int)$category['category_id']; ?>"
                            <?php
                            echo $old['category_id'] ===
                            (string)$category['category_id']
                                ? 'selected'
                                : '';
                            ?>
                        >

                            <?php
                            echo editProductEscape($category['category_name']);

                            if ($category['status'] === 'inactive') {
                                echo ' (Inactive - Current Category)';
                            }
                            ?>

                        </option>

                    <?php endforeach; ?>

                </select>

                <small>
                    Only active categories can be selected, except the product's existing inactive category.
                </small>

            </div>


            <!-- ITEM TYPE -->

            <div class="inventory-field">

                <label for="item_type">
                    Item Type <span>*</span>
                </label>

                <select
                    id="item_type"
                    name="item_type"
                    required
                >

                    <option
                        value="consumable"
                        <?php echo $old['item_type'] === 'consumable' ? 'selected' : ''; ?>
                    >
                        Consumable
                    </option>

                    <option
                        value="asset"
                        <?php echo $old['item_type'] === 'asset' ? 'selected' : ''; ?>
                    >
                        Asset
                    </option>

                </select>

            </div>


            <!-- UNIT -->

            <div class="inventory-field">

                <label for="unit">
                    Unit <span>*</span>
                </label>

                <input
                    type="text"
                    id="unit"
                    name="unit"
                    maxlength="30"
                    required
                    value="<?php echo editProductEscape($old['unit']); ?>"
                >

            </div>


            <!-- QUANTITY -->

            <div class="inventory-field">

                <label for="quantity">
                    Quantity <span>*</span>
                </label>

                <input
                    type="number"
                    id="quantity"
                    name="quantity"
                    min="0"
                    step="1"
                    required
                    value="<?php echo editProductEscape($old['quantity']); ?>"
                >

            </div>


            <!-- MINIMUM STOCK -->

            <div class="inventory-field">

                <label for="minimum_stock">
                    Minimum Stock Level <span>*</span>
                </label>

                <input
                    type="number"
                    id="minimum_stock"
                    name="minimum_stock"
                    min="0"
                    step="1"
                    required
                    value="<?php echo editProductEscape($old['minimum_stock']); ?>"
                >

            </div>


            <!-- STATUS -->

            <div class="inventory-field">

                <label for="status">
                    Product Status <span>*</span>
                </label>

                <select
                    id="status"
                    name="status"
                    required
                >

                    <option
                        value="active"
                        <?php echo $old['status'] === 'active' ? 'selected' : ''; ?>
                    >
                        Active
                    </option>

                    <option
                        value="inactive"
                        <?php echo $old['status'] === 'inactive' ? 'selected' : ''; ?>
                    >
                        Inactive
                    </option>

                </select>

            </div>


            <!-- DESCRIPTION -->

            <div class="inventory-field full-width">

                <label for="description">
                    Description
                </label>

                <textarea
                    id="description"
                    name="description"
                    rows="4"
                    maxlength="2000"
                    placeholder="Enter product description..."
                ><?php echo editProductEscape($old['description']); ?></textarea>

            </div>


        </div>


        <!-- FORM ACTIONS -->

        <div class="inventory-form-actions">

            <a
                href="index.php?page=view"
                class="inventory-cancel-button"
            >
                Cancel
            </a>

            <button
                type="submit"
                class="inventory-submit-button"
            >
                <i class="fa-solid fa-floppy-disk"></i>
                Save Changes
            </button>

        </div>

    </form>

</div>
