
<?php
// ==========================================
// STORA - INVENTORY PRODUCT DETAILS
// This page loads inside index.php
// ==========================================

// ==========================================
// HELPER FOR SAFE OUTPUT
// ==========================================

function detailsEscape($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// ==========================================
// GET PRODUCT ID
// ==========================================

$productId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$productId || $productId <= 0) {
    echo '<div class="inventory-alert error">
            Invalid product ID.
          </div>';
    return;
}

// ==========================================
// LOAD PRODUCT DETAILS
// ==========================================

$stmt = $conn->prepare(
    "SELECT
        i.item_id,
        i.item_code,
        i.item_name,
        i.category_id,
        i.item_type,
        i.unit,
        i.quantity,
        i.minimum_stock,
        i.description,
        i.status,
        i.created_at,
        i.updated_at,
        c.category_name,
        c.status AS category_status
     FROM inventory_items i
     LEFT JOIN categories c
        ON i.category_id = c.category_id
     WHERE i.item_id = ?
     LIMIT 1"
);

if (!$stmt) {
    error_log("STORA details query error: " . $conn->error);

    echo '<div class="inventory-alert error">
            Unable to load product details.
          </div>';
    return;
}

$stmt->bind_param("i", $productId);
$stmt->execute();

$result = $stmt->get_result();
$product = $result->fetch_assoc();

$stmt->close();

// ==========================================
// CHECK PRODUCT EXISTS
// ==========================================

if (!$product) {
    echo '<div class="inventory-alert error">
            Product not found.
          </div>';
    return;
}

// ==========================================
// CALCULATE STOCK STATUS
// ==========================================

$quantity = (int)$product['quantity'];
$minimumStock = (int)$product['minimum_stock'];

$isActive = $product['status'] === 'active';

if (!$isActive) {
    $stockStatus = 'Inactive';
    $stockClass = 'inactive';
} elseif ($quantity <= 0) {
    $stockStatus = 'Out of Stock';
    $stockClass = 'low';
} elseif ($quantity <= $minimumStock) {
    $stockStatus = 'Low Stock';
    $stockClass = 'low';
} else {
    $stockStatus = 'In Stock';
    $stockClass = 'active';
}

// ==========================================
// PRODUCT TYPE
// ==========================================

$itemType = ucfirst($product['item_type']);

// ==========================================
// CATEGORY
// ==========================================

$categoryName = $product['category_name'] ?? 'Uncategorized';

?>

<!-- ==========================================
     PAGE HEADING
========================================== -->

<div class="inventory-page-heading">

    <div>
        <h1>Product Details</h1>
        <p>View complete information about this inventory product.</p>
    </div>

    <a href="index.php?page=view" class="inventory-back-link">
        <i class="fa-solid fa-arrow-left"></i>
        Back to Inventory
    </a>

</div>


<!-- ==========================================
     PRODUCT OVERVIEW
========================================== -->

<div class="inventory-form-card details-overview-card">

    <div class="details-product-header">

        <div class="details-product-icon">
            <i class="fa-solid fa-box-open"></i>
        </div>

        <div class="details-product-heading">

            <h2>
                <?php echo detailsEscape($product['item_name']); ?>
            </h2>

            <p>
                Product Code:
                <strong>
                    <?php echo detailsEscape($product['item_code']); ?>
                </strong>
            </p>

            <div class="details-badges">

                <span class="product-status <?php echo $isActive ? 'active' : 'inactive'; ?>">
                    <?php echo $isActive ? 'Active' : 'Inactive'; ?>
                </span>

                <span class="product-status <?php echo detailsEscape($stockClass); ?>">
                    <?php echo detailsEscape($stockStatus); ?>
                </span>

            </div>

        </div>

    </div>

</div>


<!-- ==========================================
     QUANTITY SUMMARY
========================================== -->

<div class="inventory-summary-grid details-summary-grid">

    <div class="inventory-summary-card">

        <div class="inventory-summary-icon blue">
            <i class="fa-solid fa-cubes"></i>
        </div>

        <div>
            <span>Available Quantity</span>

            <h2>
                <?php echo number_format($quantity); ?>
            </h2>

            <small>
                <?php echo detailsEscape($product['unit']); ?>
            </small>
        </div>

    </div>


    <div class="inventory-summary-card">

        <div class="inventory-summary-icon orange">
            <i class="fa-solid fa-triangle-exclamation"></i>
        </div>

        <div>
            <span>Minimum Stock Level</span>

            <h2>
                <?php echo number_format($minimumStock); ?>
            </h2>

            <small>
                <?php echo detailsEscape($product['unit']); ?>
            </small>
        </div>

    </div>


    <div class="inventory-summary-card">

        <div class="inventory-summary-icon green">
            <i class="fa-solid fa-chart-line"></i>
        </div>

        <div>
            <span>Stock Difference</span>

            <h2>
                <?php echo number_format($quantity - $minimumStock); ?>
            </h2>

            <small>
                Compared with minimum stock
            </small>
        </div>

    </div>

</div>


<!-- ==========================================
     PRODUCT INFORMATION
========================================== -->

<div class="inventory-form-card details-information-card">

    <div class="inventory-form-card-heading">

        <div class="inventory-form-icon">
            <i class="fa-solid fa-circle-info"></i>
        </div>

        <div>
            <h2>Product Information</h2>
            <p>General information about this inventory item.</p>
        </div>

    </div>


    <div class="details-information-grid">


        <div class="details-information-item">

            <span>Product Name</span>

            <strong>
                <?php echo detailsEscape($product['item_name']); ?>
            </strong>

        </div>


        <div class="details-information-item">

            <span>Product Code</span>

            <strong>
                <?php echo detailsEscape($product['item_code']); ?>
            </strong>

        </div>


        <div class="details-information-item">

            <span>Category</span>

            <strong>
                <?php echo detailsEscape($categoryName); ?>
            </strong>

            <?php if (($product['category_status'] ?? '') === 'inactive'): ?>
                <small class="details-muted">Category currently inactive</small>
            <?php endif; ?>

        </div>


        <div class="details-information-item">

            <span>Item Type</span>

            <strong>
                <?php echo detailsEscape($itemType); ?>
            </strong>

        </div>


        <div class="details-information-item">

            <span>Unit of Measurement</span>

            <strong>
                <?php echo detailsEscape($product['unit']); ?>
            </strong>

        </div>


        <div class="details-information-item">

            <span>Product Status</span>

            <strong>
                <?php echo detailsEscape(ucfirst($product['status'])); ?>
            </strong>

        </div>


        <div class="details-information-item">

            <span>Created Date</span>

            <strong>
                <?php
                echo !empty($product['created_at'])
                    ? detailsEscape(date('d M Y, h:i A', strtotime($product['created_at'])))
                    : 'Not available';
                ?>
            </strong>

        </div>


        <div class="details-information-item">

            <span>Last Updated</span>

            <strong>
                <?php
                echo !empty($product['updated_at'])
                    ? detailsEscape(date('d M Y, h:i A', strtotime($product['updated_at'])))
                    : 'Not available';
                ?>
            </strong>

        </div>


    </div>


    <!-- DESCRIPTION -->

    <div class="details-description">

        <span>Description</span>

        <p>
            <?php
            echo !empty($product['description'])
                ? nl2br(detailsEscape($product['description']))
                : 'No description has been added for this product.';
            ?>
        </p>

    </div>


    <!-- ======================================
         ACTION BUTTONS
    ====================================== -->

    <div class="inventory-form-actions">

        <a
            href="index.php?page=view"
            class="inventory-cancel-button"
        >
            <i class="fa-solid fa-arrow-left"></i>
            Back
        </a>


        <a
            href="index.php?page=edit&id=<?php echo (int)$product['item_id']; ?>"
            class="inventory-submit-button details-edit-button"
        >
            <i class="fa-solid fa-pen"></i>
            Edit Product
        </a>

    </div>

</div>
