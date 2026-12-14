
<?php
// ==========================================
// STORA - VIEW INVENTORY
// ==========================================

$search = trim($_GET['search'] ?? '');
$categoryFilter = isset($_GET['category']) ? (int)$_GET['category'] : 0;

$typeFilter = $_GET['type'] ?? '';

if (!in_array($typeFilter, ['', 'consumable', 'asset'], true)) {
    $typeFilter = '';
}

// ==========================================
// LOAD CATEGORIES
// ==========================================

$categories = [];

$categoryResult = $conn->query(
    "SELECT category_id, category_name
     FROM categories
     ORDER BY category_name ASC"
);

if ($categoryResult) {
    while ($row = $categoryResult->fetch_assoc()) {
        $categories[] = $row;
    }
}

// ==========================================
// INVENTORY SUMMARY
// ==========================================

$totalProducts = 0;
$lowStockCount = 0;
$totalQuantity = 0;

$summaryResult = $conn->query(
    "SELECT
        COUNT(*) AS total_products,
        COALESCE(SUM(quantity), 0) AS total_quantity,
        SUM(CASE
            WHEN quantity <= minimum_stock THEN 1
            ELSE 0
        END) AS low_stock
     FROM inventory_items
     WHERE status = 'active'"
);

if ($summaryResult) {
    $summary = $summaryResult->fetch_assoc();

    $totalProducts = (int)$summary['total_products'];
    $totalQuantity = (int)$summary['total_quantity'];
    $lowStockCount = (int)$summary['low_stock'];
}

// ==========================================
// SEARCH AND FILTER INVENTORY
// ==========================================

$searchTerm = '%' . $search . '%';

$sql = "
    SELECT
        i.item_id,
        i.item_code,
        i.item_name,
        i.item_type,
        i.unit,
        i.quantity,
        i.minimum_stock,
        i.status,
        c.category_name
    FROM inventory_items i
    LEFT JOIN categories c
        ON i.category_id = c.category_id
    WHERE
        (i.item_name LIKE ? OR i.item_code LIKE ?)
        AND (? = 0 OR i.category_id = ?)
        AND (? = '' OR i.item_type = ?)
    ORDER BY i.created_at DESC
";

$stmt = $conn->prepare($sql);

$stmt->bind_param(
    "ssiiss",
    $searchTerm,
    $searchTerm,
    $categoryFilter,
    $categoryFilter,
    $typeFilter,
    $typeFilter
);

$stmt->execute();

$result = $stmt->get_result();

$products = [];

while ($row = $result->fetch_assoc()) {
    $products[] = $row;
}

$stmt->close();
?>

<!-- ==========================================
     PAGE HEADING
========================================== -->

<div class="inventory-page-heading">

    <div>
        <h1>View Inventory</h1>
        <p>View, search and manage all inventory products.</p>
    </div>

    <a href="index.php?page=add" class="inventory-add-button">
        <i class="fa-solid fa-plus"></i>
        Add New Product
    </a>

</div>


<!-- ==========================================
     SUMMARY CARDS
========================================== -->

<div class="inventory-summary-grid">

    <div class="inventory-summary-card">
        <div class="inventory-summary-icon blue">
            <i class="fa-solid fa-boxes-stacked"></i>
        </div>

        <div>
            <span>Total Products</span>
            <h2><?php echo number_format($totalProducts); ?></h2>
        </div>
    </div>


    <div class="inventory-summary-card">
        <div class="inventory-summary-icon green">
            <i class="fa-solid fa-cubes"></i>
        </div>

        <div>
            <span>Total Quantity</span>
            <h2><?php echo number_format($totalQuantity); ?></h2>
        </div>
    </div>


    <div class="inventory-summary-card">
        <div class="inventory-summary-icon orange">
            <i class="fa-solid fa-triangle-exclamation"></i>
        </div>

        <div>
            <span>Low Stock Products</span>
            <h2><?php echo number_format($lowStockCount); ?></h2>
        </div>
    </div>

</div>


<!-- ==========================================
     INVENTORY TABLE CARD
========================================== -->

<div class="inventory-table-card">

    <div class="inventory-table-heading">

        <div>
            <h2>All Products</h2>
            <p>
                Showing <?php echo count($products); ?> products
            </p>
        </div>

    </div>


    <!-- SEARCH AND FILTERS -->

    <form method="GET" action="index.php" class="inventory-filter-form">

        <input type="hidden" name="page" value="view">

        <div class="inventory-search-field">
            <i class="fa-solid fa-magnifying-glass"></i>

            <input
                type="search"
                name="search"
                placeholder="Search product name or code..."
                value="<?php echo htmlspecialchars($search); ?>"
            >
        </div>


        <select name="category">

            <option value="0">All Categories</option>

            <?php foreach ($categories as $category): ?>

                <option
                    value="<?php echo (int)$category['category_id']; ?>"
                    <?php echo $categoryFilter === (int)$category['category_id'] ? 'selected' : ''; ?>
                >
                    <?php echo htmlspecialchars($category['category_name']); ?>
                </option>

            <?php endforeach; ?>

        </select>


        <select name="type">

            <option value="">All Types</option>

            <option
                value="consumable"
                <?php echo $typeFilter === 'consumable' ? 'selected' : ''; ?>
            >
                Consumable
            </option>

            <option
                value="asset"
                <?php echo $typeFilter === 'asset' ? 'selected' : ''; ?>
            >
                Asset
            </option>

        </select>


        <button type="submit" class="inventory-filter-button">
            <i class="fa-solid fa-filter"></i>
            Filter
        </button>

        <a href="index.php?page=view" class="inventory-reset-button">
            Reset
        </a>

    </form>


    <!-- PRODUCT TABLE -->

    <div class="inventory-table-wrapper">

        <table class="inventory-products-table">

            <thead>
                <tr>
                    <th>PRODUCT</th>
                    <th>CODE</th>
                    <th>CATEGORY</th>
                    <th>TYPE</th>
                    <th>QUANTITY</th>
                    <th>MIN. STOCK</th>
                    <th>STATUS</th>
                    <th>ACTIONS</th>
                </tr>
            </thead>


            <tbody>

                <?php if (!empty($products)): ?>

                    <?php foreach ($products as $product): ?>

                        <?php
                        $isLowStock =
                            (int)$product['quantity'] <=
                            (int)$product['minimum_stock'];

                        $isActive = $product['status'] === 'active';
                        ?>

                        <tr>

                            <td>
                                <div class="inventory-product-name">
                                    <div class="product-table-icon">
                                        <i class="fa-solid fa-box"></i>
                                    </div>

                                    <strong>
                                        <?php echo htmlspecialchars($product['item_name']); ?>
                                    </strong>
                                </div>
                            </td>


                            <td>
                                <span class="product-code">
                                    <?php echo htmlspecialchars($product['item_code']); ?>
                                </span>
                            </td>


                            <td>
                                <?php
                                echo htmlspecialchars(
                                    $product['category_name'] ?? 'Uncategorized'
                                );
                                ?>
                            </td>


                            <td>
                                <span class="product-type-badge">
                                    <?php echo ucfirst(htmlspecialchars($product['item_type'])); ?>
                                </span>
                            </td>


                            <td>
                                <strong>
                                    <?php echo number_format((int)$product['quantity']); ?>
                                </strong>

                                <small>
                                    <?php echo htmlspecialchars($product['unit']); ?>
                                </small>
                            </td>


                            <td>
                                <?php echo number_format((int)$product['minimum_stock']); ?>
                            </td>


                            <td>

                                <?php if (!$isActive): ?>

                                    <span class="product-status inactive">
                                        Inactive
                                    </span>

                                <?php elseif ($isLowStock): ?>

                                    <span class="product-status low">
                                        Low Stock
                                    </span>

                                <?php else: ?>

                                    <span class="product-status active">
                                        In Stock
                                    </span>

                                <?php endif; ?>

                            </td>


                            <td>
                                <div class="inventory-action-buttons">

                                    <a
                                        href="index.php?page=details&id=<?php echo (int)$product['item_id']; ?>"
                                        title="View Details"
                                        class="inventory-action view"
                                    >
                                        <i class="fa-solid fa-eye"></i>
                                    </a>


                                    <a
                                        href="index.php?page=edit&id=<?php echo (int)$product['item_id']; ?>"
                                        title="Edit Product"
                                        class="inventory-action edit"
                                    >
                                        <i class="fa-solid fa-pen"></i>
                                    </a>

                                </div>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="8" class="inventory-empty-state">

                            <i class="fa-solid fa-box-open"></i>

                            <h3>No Products Found</h3>

                            <p>
                                No inventory products match your search or filters.
                            </p>

                            <a href="index.php?page=add">
                                Add your first product
                            </a>

                        </td>
                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>
