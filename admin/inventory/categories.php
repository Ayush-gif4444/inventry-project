
<?php
// ==========================================
// STORA - CATEGORY MANAGEMENT
// ==========================================

$errors = [];

$successMessage = $_SESSION['category_success'] ?? '';
unset($_SESSION['category_success']);

$editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT);
$editCategory = null;

// ==========================================
// HANDLE FORM SUBMISSION
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? '';

    // CSRF validation
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $errors[] = "Invalid session token. Please refresh the page.";
    }

    // ======================================
    // ADD CATEGORY
    // ======================================

    if ($action === 'add' && empty($errors)) {

        $name = trim($_POST['category_name'] ?? '');
        $description = trim($_POST['description'] ?? '');

        if ($name === '' || mb_strlen($name) > 100) {
            $errors[] = "Category name is required (maximum 100 characters).";
        }

        if (mb_strlen($description) > 2000) {
            $errors[] = "Description cannot exceed 2000 characters.";
        }

        if (empty($errors)) {

            $stmt = $conn->prepare(
                "INSERT INTO categories (category_name, description)
                 VALUES (?, ?)"
            );

            if ($stmt) {

                $stmt->bind_param("ss", $name, $description);

                if ($stmt->execute()) {

                    $stmt->close();

                    $_SESSION['category_success'] =
                        "Category added successfully!";

                    header("Location: index.php?page=categories");
                    exit;

                } else {

                    if ($stmt->errno === 1062) {
                        $errors[] = "This category already exists.";
                    } else {
                        error_log("STORA category insert error: " . $stmt->error);
                        $errors[] = "Unable to add category. Please try again.";
                    }

                    $stmt->close();
                }

            } else {
                $errors[] = "Unable to prepare category information.";
            }
        }
    }

    // ======================================
    // UPDATE CATEGORY
    // ======================================

    elseif ($action === 'update' && empty($errors)) {

        $categoryId = filter_var(
            $_POST['category_id'] ?? '',
            FILTER_VALIDATE_INT
        );

        $name = trim($_POST['category_name'] ?? '');
        $description = trim($_POST['description'] ?? '');

        if (!$categoryId || $categoryId < 1) {
            $errors[] = "Invalid category.";
        }

        if ($name === '' || mb_strlen($name) > 100) {
            $errors[] = "Category name is required (maximum 100 characters).";
        }

        if (mb_strlen($description) > 2000) {
            $errors[] = "Description cannot exceed 2000 characters.";
        }

        if (empty($errors)) {

            $stmt = $conn->prepare(
                "UPDATE categories
                 SET category_name = ?, description = ?
                 WHERE category_id = ?"
            );

            if ($stmt) {

                $stmt->bind_param(
                    "ssi",
                    $name,
                    $description,
                    $categoryId
                );

                if ($stmt->execute()) {

                    $stmt->close();

                    $_SESSION['category_success'] =
                        "Category updated successfully!";

                    header("Location: index.php?page=categories");
                    exit;

                } else {

                    if ($stmt->errno === 1062) {
                        $errors[] = "Another category already uses this name.";
                    } else {
                        error_log("STORA category update error: " . $stmt->error);
                        $errors[] = "Unable to update category.";
                    }

                    $stmt->close();
                }

            } else {
                $errors[] = "Unable to prepare category update.";
            }
        }
    }

    // ======================================
    // ACTIVATE / DEACTIVATE CATEGORY
    // ======================================

    elseif ($action === 'toggle' && empty($errors)) {

        $categoryId = filter_var(
            $_POST['category_id'] ?? '',
            FILTER_VALIDATE_INT
        );

        if (!$categoryId || $categoryId < 1) {

            $errors[] = "Invalid category.";

        } else {

            $stmt = $conn->prepare(
                "UPDATE categories
                 SET status = CASE
                    WHEN status = 'active' THEN 'inactive'
                    ELSE 'active'
                 END
                 WHERE category_id = ?"
            );

            if ($stmt) {

                $stmt->bind_param("i", $categoryId);

                if ($stmt->execute()) {

                    if ($stmt->affected_rows > 0) {
                        $_SESSION['category_success'] =
                            "Category status updated successfully!";
                    } else {
                        $_SESSION['category_success'] =
                            "Category was not changed.";
                    }

                    $stmt->close();

                    header("Location: index.php?page=categories");
                    exit;

                } else {

                    error_log("STORA category status error: " . $stmt->error);
                    $errors[] = "Unable to change category status.";

                    $stmt->close();
                }

            } else {
                $errors[] = "Unable to prepare category status update.";
            }
        }
    }
}

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    ($_POST['action'] ?? '') === 'update'
) {
    $postedId = filter_var(
        $_POST['category_id'] ?? '',
        FILTER_VALIDATE_INT
    );

    if ($postedId && $postedId > 0) {
        $stmt = $conn->prepare(
            "SELECT category_id, category_name, description, status
             FROM categories WHERE category_id = ? LIMIT 1"
        );

        if ($stmt) {
            $stmt->bind_param("i", $postedId);
            $stmt->execute();
            $editCategory = $stmt->get_result()->fetch_assoc();
            $stmt->close();
        }
    }
}

// ==========================================
// LOAD CATEGORY FOR EDITING
// ==========================================

if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $editId && $editId > 0) {

    $stmt = $conn->prepare(
        "SELECT category_id, category_name, description, status
         FROM categories
         WHERE category_id = ?
         LIMIT 1"
    );

    if ($stmt) {

        $stmt->bind_param("i", $editId);
        $stmt->execute();

        $result = $stmt->get_result();
        $editCategory = $result->fetch_assoc();

        $stmt->close();
    }

    if (!$editCategory) {
        $errors[] = "Category not found.";
    }
}

// ==========================================
// PRESERVE FORM VALUES AFTER VALIDATION
// ==========================================

$formName = '';
$formDescription = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formName = trim($_POST['category_name'] ?? '');
    $formDescription = trim($_POST['description'] ?? '');
}

// ==========================================
// CATEGORY SUMMARY
// ==========================================

$totalCategories = 0;
$activeCategories = 0;
$inactiveCategories = 0;

$summaryResult = $conn->query(
    "SELECT
        COUNT(*) AS total,
        SUM(status = 'active') AS active_count,
        SUM(status = 'inactive') AS inactive_count
     FROM categories"
);

if ($summaryResult) {
    $summary = $summaryResult->fetch_assoc();

    $totalCategories = (int)$summary['total'];
    $activeCategories = (int)$summary['active_count'];
    $inactiveCategories = (int)$summary['inactive_count'];
}

// ==========================================
// SEARCH AND LOAD CATEGORIES
// ==========================================

$search = trim($_GET['search'] ?? '');

$searchTerm = '%' . $search . '%';

$stmt = $conn->prepare(
    "SELECT
        c.category_id,
        c.category_name,
        c.description,
        c.status,
        c.created_at,
        COUNT(i.item_id) AS product_count
     FROM categories c
     LEFT JOIN inventory_items i
        ON c.category_id = i.category_id
     WHERE c.category_name LIKE ?
     GROUP BY
        c.category_id,
        c.category_name,
        c.description,
        c.status,
        c.created_at
     ORDER BY c.created_at DESC"
);

$categories = [];

if ($stmt) {

    $stmt->bind_param("s", $searchTerm);
    $stmt->execute();

    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $categories[] = $row;
    }

    $stmt->close();
}
?>

<!-- ==========================================
     PAGE HEADING
========================================== -->

<div class="inventory-page-heading">

    <div>
        <h1>Category Management</h1>
        <p>Create and manage your inventory categories.</p>
    </div>

</div>


<!-- ==========================================
     ALERT MESSAGES
========================================== -->

<?php if ($successMessage): ?>

    <div class="inventory-alert success">
        <i class="fa-solid fa-circle-check"></i>
        <?php echo htmlspecialchars($successMessage); ?>
    </div>

<?php endif; ?>


<?php if (!empty($errors)): ?>

    <div class="inventory-alert error">

        <strong>Please check the following:</strong>

        <ul>
            <?php foreach ($errors as $error): ?>
                <li><?php echo htmlspecialchars($error); ?></li>
            <?php endforeach; ?>
        </ul>

    </div>

<?php endif; ?>


<!-- ==========================================
     CATEGORY SUMMARY
========================================== -->

<div class="inventory-summary-grid">

    <div class="inventory-summary-card">
        <div class="inventory-summary-icon blue">
            <i class="fa-solid fa-layer-group"></i>
        </div>

        <div>
            <span>Total Categories</span>
            <h2><?php echo number_format($totalCategories); ?></h2>
        </div>
    </div>


    <div class="inventory-summary-card">
        <div class="inventory-summary-icon green">
            <i class="fa-solid fa-circle-check"></i>
        </div>

        <div>
            <span>Active Categories</span>
            <h2><?php echo number_format($activeCategories); ?></h2>
        </div>
    </div>


    <div class="inventory-summary-card">
        <div class="inventory-summary-icon orange">
            <i class="fa-solid fa-ban"></i>
        </div>

        <div>
            <span>Inactive Categories</span>
            <h2><?php echo number_format($inactiveCategories); ?></h2>
        </div>
    </div>

</div>


<!-- ==========================================
     ADD / EDIT CATEGORY FORM
========================================== -->

<div class="inventory-form-card category-form-card">

    <div class="inventory-form-card-heading">

        <div class="inventory-form-icon">
            <i class="fa-solid fa-folder-plus"></i>
        </div>

        <div>
            <h2>
                <?php echo $editCategory ? 'Edit Category' : 'Add New Category'; ?>
            </h2>

            <p>
                <?php echo $editCategory
                    ? 'Update the selected category information.'
                    : 'Enter the details to create a new category.'; ?>
            </p>
        </div>

    </div>


    <form
        method="POST"
        action="<?php echo $editCategory
            ? 'index.php?page=categories&edit=' . (int)$editCategory['category_id']
            : 'index.php?page=categories'; ?>"
        class="inventory-form"
    >

        <input
            type="hidden"
            name="csrf_token"
            value="<?php echo htmlspecialchars(generateCSRFToken()); ?>"
        >

        <input
            type="hidden"
            name="action"
            value="<?php echo $editCategory ? 'update' : 'add'; ?>"
        >

        <?php if ($editCategory): ?>

            <input
                type="hidden"
                name="category_id"
                value="<?php echo (int)$editCategory['category_id']; ?>"
            >

        <?php endif; ?>


        <div class="inventory-form-grid">

            <div class="inventory-field">

                <label for="category_name">
                    Category Name <span>*</span>
                </label>

                <input
                    type="text"
                    id="category_name"
                    name="category_name"
                    maxlength="100"
                    required
                    placeholder="e.g. Electronics"
                    value="<?php
                        echo htmlspecialchars(
                            $formName !== ''
                                ? $formName
                                : ($editCategory['category_name'] ?? '')
                        );
                    ?>"
                >

            </div>


            <div class="inventory-field">

                <label for="category_description">
                    Description
                </label>

                <input
                    type="text"
                    id="category_description"
                    name="description"
                    maxlength="2000"
                    placeholder="Short category description"
                    value="<?php
                        echo htmlspecialchars(
                            $formDescription !== ''
                                ? $formDescription
                                : ($editCategory['description'] ?? '')
                        );
                    ?>"
                >

            </div>

        </div>


        <div class="inventory-form-actions">

            <?php if ($editCategory): ?>

                <a
                    href="index.php?page=categories"
                    class="inventory-cancel-button"
                >
                    Cancel
                </a>

            <?php endif; ?>


            <button
                type="submit"
                class="inventory-submit-button"
            >

                <i class="fa-solid fa-floppy-disk"></i>

                <?php echo $editCategory
                    ? 'Update Category'
                    : 'Add Category'; ?>

            </button>

        </div>

    </form>

</div>


<!-- ==========================================
     CATEGORY LIST
========================================== -->

<div class="inventory-table-card category-list-card">

    <div class="inventory-table-heading">

        <div>
            <h2>All Categories</h2>
            <p>Manage existing inventory categories.</p>
        </div>

    </div>


    <!-- SEARCH -->

    <form
        method="GET"
        action="index.php"
        class="inventory-filter-form"
    >

        <input type="hidden" name="page" value="categories">

        <div class="inventory-search-field">

            <i class="fa-solid fa-magnifying-glass"></i>

            <input
                type="search"
                name="search"
                placeholder="Search categories..."
                value="<?php echo htmlspecialchars($search); ?>"
            >

        </div>

        <button type="submit" class="inventory-filter-button">
            <i class="fa-solid fa-search"></i>
            Search
        </button>

        <a
            href="index.php?page=categories"
            class="inventory-reset-button"
        >
            Reset
        </a>

    </form>


    <!-- CATEGORY TABLE -->

    <div class="inventory-table-wrapper">

        <table class="inventory-products-table">

            <thead>

                <tr>
                    <th>CATEGORY</th>
                    <th>DESCRIPTION</th>
                    <th>PRODUCTS</th>
                    <th>STATUS</th>
                    <th>CREATED</th>
                    <th>ACTIONS</th>
                </tr>

            </thead>


            <tbody>

                <?php if (!empty($categories)): ?>

                    <?php foreach ($categories as $category): ?>

                        <tr>

                            <td>

                                <div class="inventory-product-name">

                                    <div class="product-table-icon">
                                        <i class="fa-solid fa-folder"></i>
                                    </div>

                                    <strong>
                                        <?php echo htmlspecialchars($category['category_name']); ?>
                                    </strong>

                                </div>

                            </td>


                            <td>
                                <?php
                                echo htmlspecialchars(
                                    $category['description'] ?: 'No description'
                                );
                                ?>
                            </td>


                            <td>
                                <strong>
                                    <?php echo number_format((int)$category['product_count']); ?>
                                </strong>
                            </td>


                            <td>

                                <?php if ($category['status'] === 'active'): ?>

                                    <span class="product-status active">
                                        Active
                                    </span>

                                <?php else: ?>

                                    <span class="product-status inactive">
                                        Inactive
                                    </span>

                                <?php endif; ?>

                            </td>


                            <td>
                                <?php
                                echo htmlspecialchars(
                                    date('d M Y', strtotime($category['created_at']))
                                );
                                ?>
                            </td>


                            <td>

                                <div class="inventory-action-buttons">

                                    <!-- EDIT -->

                                    <a
                                        href="index.php?page=categories&edit=<?php echo (int)$category['category_id']; ?>"
                                        class="inventory-action edit"
                                        title="Edit Category"
                                    >
                                        <i class="fa-solid fa-pen"></i>
                                    </a>


                                    <!-- ACTIVATE / DEACTIVATE -->

                                    <form
                                        method="POST"
                                        action="index.php?page=categories"
                                        class="category-toggle-form"
                                        onsubmit="return confirm('Are you sure you want to change this category status?');"
                                    >

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?php echo htmlspecialchars(generateCSRFToken()); ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="toggle"
                                        >

                                        <input
                                            type="hidden"
                                            name="category_id"
                                            value="<?php echo (int)$category['category_id']; ?>"
                                        >

                                        <button
                                            type="submit"
                                            class="inventory-action <?php echo $category['status'] === 'active' ? 'deactivate' : 'activate'; ?>"
                                            title="<?php echo $category['status'] === 'active' ? 'Deactivate' : 'Activate'; ?>"
                                        >

                                            <i class="fa-solid <?php echo $category['status'] === 'active' ? 'fa-ban' : 'fa-check'; ?>"></i>

                                        </button>

                                    </form>

                                </div>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>

                        <td colspan="6" class="inventory-empty-state">

                            <i class="fa-solid fa-folder-open"></i>

                            <h3>No Categories Found</h3>

                            <p>
                                Add a new category or try another search.
                            </p>

                        </td>

                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>
