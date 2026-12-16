
<?php
// ==========================================
// STORA - ADD INVENTORY PRODUCT
// This page loads inside index.php
// ==========================================

$errors = [];

$old = [
    'item_code' => '',
    'item_name' => '',
    'category_id' => '',
    'item_type' => 'consumable',
    'unit' => 'pieces',
    'quantity' => '0',
    'minimum_stock' => '0',
    'description' => ''
];

// Success message
$successMessage = $_SESSION['inventory_success'] ?? '';
unset($_SESSION['inventory_success']);

// ==========================================
// LOAD ACTIVE CATEGORIES
// ==========================================

$categories = [];

$categoryResult = $conn->query(
    "SELECT category_id, category_name
     FROM categories
     WHERE status = 'active'
     ORDER BY category_name ASC"
);

if ($categoryResult) {
    while ($category = $categoryResult->fetch_assoc()) {
        $categories[] = $category;
    }
} else {
    $errors[] = "Unable to load categories.";
}

// ==========================================
// HANDLE FORM SUBMISSION
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    foreach ($old as $key => $value) {
        if (isset($_POST[$key]) && !is_array($_POST[$key])) {
            $old[$key] = trim((string) $_POST[$key]);
        }
    }

    // CSRF validation
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $errors[] = "Invalid session token. Please refresh the page.";
    }

    // Product code validation
    if (
        $old['item_code'] === '' ||
        !preg_match('/^[A-Za-z0-9._-]{2,50}$/', $old['item_code'])
    ) {
        $errors[] = "Product code must contain 2-50 valid characters.";
    }

    // Product name validation
    if (
        $old['item_name'] === '' ||
        mb_strlen($old['item_name']) > 150
    ) {
        $errors[] = "Product name is required (maximum 150 characters).";
    }

    // Category validation
    $validCategoryIds = array_map(
        static fn($c) => (string) $c['category_id'],
        $categories
    );

    if (
        $old['category_id'] === '' ||
        !in_array($old['category_id'], $validCategoryIds, true)
    ) {
        $errors[] = "Please select a valid active category.";
    }

    // Item type validation
    if (!in_array($old['item_type'], ['consumable', 'asset'], true)) {
        $errors[] = "Please select a valid item type.";
    }

    // Unit validation
    if ($old['unit'] === '' || mb_strlen($old['unit']) > 30) {
        $errors[] = "Unit is required (maximum 30 characters).";
    }

    // Quantity validation
    if (
        filter_var($old['quantity'], FILTER_VALIDATE_INT) === false ||
        (int)$old['quantity'] < 0
    ) {
        $errors[] = "Quantity must be a non-negative whole number.";
    }

    // Minimum stock validation
    if (
        filter_var($old['minimum_stock'], FILTER_VALIDATE_INT) === false ||
        (int)$old['minimum_stock'] < 0
    ) {
        $errors[] = "Minimum stock must be a non-negative whole number.";
    }

    // Description validation
    if (mb_strlen($old['description']) > 2000) {
        $errors[] = "Description cannot exceed 2000 characters.";
    }

    // ==========================================
    // INSERT PRODUCT INTO DATABASE
    // ==========================================

    if (empty($errors)) {

        $itemCode = $old['item_code'];
        $itemName = $old['item_name'];
        $categoryId = (int)$old['category_id'];
        $itemType = $old['item_type'];
        $unit = $old['unit'];
        $quantity = (int)$old['quantity'];
        $minimumStock = (int)$old['minimum_stock'];
        $description = $old['description'];

        $stmt = $conn->prepare(
            "INSERT INTO inventory_items
            (
                item_code,
                item_name,
                category_id,
                item_type,
                unit,
                quantity,
                minimum_stock,
                description
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
        );

        if (!$stmt) {
            error_log("STORA SQL prepare error: " . $conn->error);
            $errors[] = "Unable to prepare product information.";
        } else {

            $stmt->bind_param(
                "ssissiis",
                $itemCode,
                $itemName,
                $categoryId,
                $itemType,
                $unit,
                $quantity,
                $minimumStock,
                $description
            );

            if ($stmt->execute()) {

                $stmt->close();

                $_SESSION['inventory_success'] =
                    "Product added successfully!";

                // Prevent duplicate form submission
                header("Location: index.php?page=add");
                exit;

            } else {

                if ($stmt->errno === 1062) {
                    $errors[] =
                        "This product code already exists. Please use another code.";
                } else {
                    error_log("STORA SQL insert error: " . $stmt->error);
                    $errors[] =
                        "Product could not be saved. Please try again.";
                }

                $stmt->close();
            }
        }
    }
}
?>

<!-- ==========================================
     PAGE HEADING
========================================== -->

<div class="inventory-page-heading">

    <div>
        <h1>Add New Product</h1>
        <p>
            Enter product information to add it to the central inventory.
        </p>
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
        <?php echo htmlspecialchars($successMessage); ?>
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
                <li>
                    <?php echo htmlspecialchars($error); ?>
                </li>
            <?php endforeach; ?>
        </ul>

    </div>

<?php endif; ?>


<!-- ==========================================
     ADD PRODUCT FORM
========================================== -->

<div class="inventory-form-card">

    <div class="inventory-form-card-heading">

        <div class="inventory-form-icon">
            <i class="fa-solid fa-box-open"></i>
        </div>

        <div>
            <h2>Product Information</h2>
            <p>Fields marked with * are required.</p>
        </div>

    </div>


    <form
        method="POST"
        action="index.php?page=add"
        class="inventory-form"
        autocomplete="off"
    >

        <input
            type="hidden"
            name="csrf_token"
            value="<?php echo htmlspecialchars(generateCSRFToken()); ?>"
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
                    placeholder="e.g. Desktop Computer"
                    value="<?php echo htmlspecialchars($old['item_name']); ?>"
                >

            </div>


            <!-- PRODUCT CODE -->

            <div class="inventory-field">

                <label for="item_code">
                    Product Code <span>*</span>
                </label>

                <input
                    type="text"
                    id="item_code"
                    name="item_code"
                    maxlength="50"
                    required
                    placeholder="e.g. IT-001"
                    value="<?php echo htmlspecialchars($old['item_code']); ?>"
                >

                <small>
                    Product code must be unique.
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

                    <option value="">Select a category</option>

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
                            echo htmlspecialchars($category['category_name']);
                            ?>

                        </option>

                    <?php endforeach; ?>

                </select>

                <?php if (empty($categories)): ?>
                    <small>
                        Please create an active category first.
                    </small>
                <?php endif; ?>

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
                    placeholder="e.g. pieces, boxes, kg"
                    value="<?php echo htmlspecialchars($old['unit']); ?>"
                >

            </div>


            <!-- QUANTITY -->

            <div class="inventory-field">

                <label for="quantity">
                    Initial Quantity <span>*</span>
                </label>

                <input
                    type="number"
                    id="quantity"
                    name="quantity"
                    min="0"
                    step="1"
                    required
                    value="<?php echo htmlspecialchars($old['quantity']); ?>"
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
                    value="<?php echo htmlspecialchars($old['minimum_stock']); ?>"
                >

            </div>


            <!-- DESCRIPTION -->

            <div class="inventory-field inventory-field-full">

                <label for="description">
                    Description
                </label>

                <textarea
                    id="description"
                    name="description"
                    rows="4"
                    maxlength="2000"
                    placeholder="Optional product description..."
                ><?php echo htmlspecialchars($old['description']); ?></textarea>

            </div>


        </div>


        <!-- FORM BUTTONS -->

        <div class="inventory-form-actions">

            <a href="index.php" class="inventory-cancel-button">
                Cancel
            </a>

            <button
                type="submit"
                class="inventory-submit-button"
                <?php echo empty($categories) ? 'disabled' : ''; ?>
            >

                <i class="fa-solid fa-plus"></i>
                Add Product

            </button>

        </div>

    </form>

</div>
