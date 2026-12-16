<?php
ob_start();
session_start();

// ==========================================
// CONFIGURATION AND SECURITY
// ==========================================

require_once __DIR__ . "/config/db.php";

// Enforce HTTPS in production
enforceHTTPS();

// Protect dashboard
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// Check session timeout
if (isSessionExpired()) {
    $_SESSION = [];
    session_destroy();

    header("Location: login.php?expired=1");
    exit();
}

// Update session activity
updateSessionActivity();

// Check email verification
if (EMAIL_VERIFY_REQUIRED && empty($_SESSION['email_verified'])) {
    header("Location: verify-email.php");
    exit();
}

// Administrator access only
if ($_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

$adminName = htmlspecialchars(
    $_SESSION['name'] ?? 'Administrator',
    ENT_QUOTES,
    'UTF-8'
);


// ==========================================
// AVAILABLE DASHBOARD PAGES
// ==========================================

$pages = [

    'dashboard' => [
        'title' => 'Dashboard',
        'subtitle' => 'Welcome back to your workspace'
    ],

    'add' => [
        'title' => 'Add Product',
        'subtitle' => 'Add a new item to your inventory'
    ],

    'view' => [
        'title' => 'View Inventory',
        'subtitle' => 'Manage your inventory items'
    ],

    'edit' => [
        'title' => 'Edit Product',
        'subtitle' => 'Update inventory information'
    ],

    'details' => [
        'title' => 'Product Details',
        'subtitle' => 'View complete product information'
    ],

    'categories' => [
        'title' => 'Categories',
        'subtitle' => 'Manage inventory categories'
    ],

    'purchase' => [
    'title' => 'Purchase Management',
    'subtitle' => 'Manage university purchases'
],

'sales' => [
    'title' => 'Sales & Orders',
    'subtitle' => 'Manage sales and orders'
],

'returns' => [
    'title' => 'Return & Refund',
    'subtitle' => 'Manage returned products and refunds'
]

];


// Get selected page
$page = $_GET['page'] ?? 'dashboard';

// Prevent invalid page requests
if (!array_key_exists($page, $pages)) {
    $page = 'dashboard';
}

$pageTitle = $pages[$page]['title'];
$pageSubtitle = $pages[$page]['subtitle'];


// Inventory submenu pages
$inventoryPages = [
    'add',
    'view',
    'edit',
    'details',
    'categories'
];

$purchasePages = [
    'purchase',
    'sales',
    'returns'
];

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>
        STORA | <?php echo htmlspecialchars($pageTitle); ?>
    </title>

    <link rel="stylesheet" href="assets/css/dashboard.css?v=3">

    <link rel="stylesheet" href="assets/css/inventory.css?v=2">
    <link rel="stylesheet" href="assets/css/purchase.css?v=1">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

</head>

<body>

<div class="dashboard-container">


    <!-- ======================================
         SIDEBAR
    ======================================= -->

    <aside class="sidebar" id="sidebar">

        <!-- LOGO -->

        <div class="logo">

            <i class="fa-solid fa-boxes-stacked"></i>

            <span>STORA</span>

        </div>


        <div class="sidebar-label">
            MAIN MENU
        </div>


        <!-- DASHBOARD -->

        <a href="index.php" class="menu-link <?php echo $page === 'dashboard' ? 'active' : ''; ?>">
            <span>
                <i class="fa-solid fa-house"></i>
                Dashboard
            </span>
        </a>


        <!-- ==================================
             INVENTORY MENU
        =================================== -->

        <button
            type="button"
            class="menu-link menu-toggle
            <?php echo in_array($page, $inventoryPages, true) ? 'open' : ''; ?>"
            data-menu="inventoryMenu"
        >

            <span>
                <i class="fa-solid fa-boxes-stacked"></i>
                Inventory
            </span>

            <i class="fa-solid fa-chevron-down arrow"></i>

        </button>


        <div
            class="submenu <?php echo in_array($page, $inventoryPages, true) ? 'show' : ''; ?>"
            id="inventoryMenu"
        >

            <a
                href="index.php?page=add"
                class="<?php echo $page === 'add' ? 'active' : ''; ?>"
            >
                Add Product
            </a>


            <a
                href="index.php?page=view"
                class="<?php echo $page === 'view' ? 'active' : ''; ?>"
            >
                View Inventory
            </a>


            <a
                href="index.php?page=categories"
                class="<?php echo $page === 'categories' ? 'active' : ''; ?>"
            >
                Categories
            </a>


            <a href="admin/manage_users.php">
                Users
            </a>

        </div>


        <!-- ==================================
             PURCHASE MENU
        =================================== -->
<button
    type="button"
    class="menu-link menu-toggle
    <?php echo in_array($page, $purchasePages, true) ? 'open' : ''; ?>"
    data-menu="purchaseMenu"
>
    <span>
        <i class="fa-solid fa-cart-shopping"></i>
        Purchase
    </span>

    <i class="fa-solid fa-chevron-down arrow"></i>
</button>

<div class="submenu <?php echo in_array($page, $purchasePages, true) ? 'show' : ''; ?>"
     id="purchaseMenu">

    <a href="index.php?page=purchase"
       class="<?php echo $page === 'purchase' ? 'active' : ''; ?>">
        Purchase Dashboard
    </a>

    <a href="index.php?page=sales"
       class="<?php echo $page === 'sales' ? 'active' : ''; ?>">
        Sales / Orders
    </a>

    <a href="index.php?page=returns"
       class="<?php echo $page === 'returns' ? 'active' : ''; ?>">
        Return & Refund
    </a>

</div>


        <!-- ==================================
             REPORTS MENU
        =================================== -->

        <button
            type="button"
            class="menu-link menu-toggle"
            data-menu="reportsMenu"
        >

            <span>
                <i class="fa-solid fa-chart-column"></i>
                Reports
            </span>

            <i class="fa-solid fa-chevron-down arrow"></i>

        </button>


        <div class="submenu" id="reportsMenu">

            <a href="#">Stock Overview</a>

            <a href="#">Add Stock</a>

            <a href="#">Remove Stock</a>

            <a href="#">Low Stock</a>

            <a href="#">Expired Stock</a>

        </div>


        <!-- ==================================
             ACCOUNT MENU
        =================================== -->

        <button
            type="button"
            class="menu-link menu-toggle"
            data-menu="accountMenu"
        >

            <span>
                <i class="fa-solid fa-user"></i>
                Account
            </span>

            <i class="fa-solid fa-chevron-down arrow"></i>

        </button>


        <div class="submenu" id="accountMenu">

            <a href="login.php">Login</a>

            <a href="#">Sign Up</a>

            <a href="admin/manage_users.php">Users</a>

        </div>


        <div class="sidebar-label other-label">
            OTHER
        </div>


        <!-- ==================================
             UTILITIES MENU
        =================================== -->

        <button
            type="button"
            class="menu-link menu-toggle"
            data-menu="utilitiesMenu"
        >

            <span>
                <i class="fa-solid fa-gear"></i>
                Utilities
            </span>

            <i class="fa-solid fa-chevron-down arrow"></i>

        </button>


        <div class="submenu" id="utilitiesMenu">

            <a href="#">404 Error</a>

            <a href="#">Documentation</a>

            <a href="#">Change Log</a>

        </div>


        <!-- SIDEBAR BOTTOM -->

        <div class="sidebar-bottom">

            <div class="sidebar-help">

                <i class="fa-solid fa-circle-question"></i>

                <div>

                    <strong>Need Help?</strong>

                    <small>Contact system support</small>

                </div>

            </div>

        </div>

    </aside>



    <!-- ======================================
         MAIN AREA
    ======================================= -->

    <main class="main-content">


        <!-- ==================================
             TOP HEADER
        =================================== -->

        <header class="topbar">


            <div class="topbar-left">

                <button class="mobile-menu" id="mobileMenu">

                    <i class="fa-solid fa-bars"></i>

                </button>


                <div>

                    <h2>
                        <?php echo htmlspecialchars($pageTitle); ?>
                    </h2>

                    <p>
                        <?php echo htmlspecialchars($pageSubtitle); ?>
                    </p>

                </div>

            </div>



            <!-- TOPBAR RIGHT -->

            <div class="topbar-right">


                <!-- SEARCH -->

                <div class="search-box">

                    <i class="fa-solid fa-magnifying-glass"></i>

                    <input
                        type="text"
                        placeholder="Search anything..."
                    >

                </div>



                <!-- NOTIFICATIONS -->

                <div class="dropdown-wrapper">

                    <button
                        class="icon-button"
                        id="notificationButton"
                        aria-label="Notifications"
                    >

                        <i class="fa-regular fa-bell"></i>

                        <span class="notification-dot"></span>

                    </button>


                    <div
                        class="dropdown-panel notification-panel"
                        id="notificationPanel"
                    >

                        <div class="dropdown-heading">

                            <strong>Notifications</strong>

                            <span>2 new</span>

                        </div>


                        <div class="notification-item">

                            <i class="fa-solid fa-triangle-exclamation warning-icon"></i>

                            <div>

                                <strong>Low stock alert</strong>

                                <p>Some products need restocking.</p>

                                <small>Recently</small>

                            </div>

                        </div>


                        <div class="notification-item">

                            <i class="fa-solid fa-box-open info-icon"></i>

                            <div>

                                <strong>Inventory update</strong>

                                <p>Your inventory dashboard is ready.</p>

                                <small>Recently</small>

                            </div>

                        </div>


                        <a href="#" class="dropdown-footer">
                            View all notifications
                        </a>

                    </div>

                </div>



                <!-- PROFILE -->

                <div class="dropdown-wrapper">


                    <button
                        class="profile-button"
                        id="profileButton"
                    >

                        <div class="profile-avatar">

                            <?php echo strtoupper(substr($adminName, 0, 1)); ?>

                        </div>


                        <div class="profile-info">

                            <strong>
                                <?php echo $adminName; ?>
                            </strong>

                            <small>Administrator</small>

                        </div>


                        <i class="fa-solid fa-chevron-down"></i>

                    </button>



                    <div
                        class="dropdown-panel profile-panel"
                        id="profilePanel"
                    >

                        <a href="#">
                            <i class="fa-regular fa-user"></i>
                            My Profile
                        </a>


                        <a href="#">
                            <i class="fa-solid fa-gear"></i>
                            Settings
                        </a>


                        <div class="dropdown-divider"></div>


                        <a href="logout.php" class="logout-link">

                            <i class="fa-solid fa-right-from-bracket"></i>

                            Logout

                        </a>

                    </div>

                </div>

            </div>

        </header>



        <!-- ======================================
             MAIN PAGE CONTENT
             ONLY THIS SECTION CHANGES
        ======================================= -->

        <section class="page-content">


            <?php if ($page === 'dashboard'): ?>


                <!-- ==================================
                     DASHBOARD CONTENT
                =================================== -->


                <div class="welcome-section">

                    <div>

                        <h1>
                            Good day, <?php echo $adminName; ?>!
                        </h1>

                        <p>
                            Here's what's happening with your inventory today.
                        </p>

                    </div>


                    <div class="date-display">

                        <i class="fa-regular fa-calendar"></i>

                        <?php echo date("d M Y"); ?>

                    </div>

                </div>



                <!-- SUMMARY CARDS -->

                <div class="stats-grid">


                    <!-- TOTAL PRODUCTS -->

                    <div class="stat-card">

                        <div class="stat-top">

                            <div class="stat-icon blue">

                                <i class="fa-solid fa-boxes-stacked"></i>

                            </div>

                            <span class="stat-label">
                                Inventory
                            </span>

                        </div>

                        <h2>0</h2>

                        <p>Total Products</p>

                        <a href="index.php?page=view">
                            View products
                            <i class="fa-solid fa-arrow-right"></i>
                        </a>

                    </div>



                    <!-- TOTAL CATEGORIES -->

                    <div class="stat-card">

                        <div class="stat-top">

                            <div class="stat-icon purple">

                                <i class="fa-solid fa-layer-group"></i>

                            </div>

                            <span class="stat-label">
                                Organization
                            </span>

                        </div>

                        <h2>0</h2>

                        <p>Total Categories</p>

                        <a href="index.php?page=categories">
                            View categories
                            <i class="fa-solid fa-arrow-right"></i>
                        </a>

                    </div>



                    <!-- LOW STOCK -->

                    <div class="stat-card">

                        <div class="stat-top">

                            <div class="stat-icon orange">

                                <i class="fa-solid fa-triangle-exclamation"></i>

                            </div>

                            <span class="stat-label">
                                Attention
                            </span>

                        </div>

                        <h2>0</h2>

                        <p>Low Stock Items</p>

                        <a href="#">
                            Check stock
                            <i class="fa-solid fa-arrow-right"></i>
                        </a>

                    </div>



                    <!-- TOTAL USERS -->

                    <div class="stat-card">

                        <div class="stat-top">

                            <div class="stat-icon green">

                                <i class="fa-solid fa-users"></i>

                            </div>

                            <span class="stat-label">
                                Accounts
                            </span>

                        </div>

                        <h2>0</h2>

                        <p>Total Users</p>

                        <a href="admin/manage_users.php">
                            Manage users
                            <i class="fa-solid fa-arrow-right"></i>
                        </a>

                    </div>


                </div>



                <!-- CHART AND ALERTS -->

                <div class="dashboard-grid">


                    <!-- STOCK OVERVIEW -->

                    <div class="panel stock-panel">

                        <div class="panel-heading">

                            <div>

                                <h3>Stock Overview</h3>

                                <p>Inventory activity overview</p>

                            </div>


                            <select>

                                <option>This Week</option>

                                <option>This Month</option>

                                <option>This Year</option>

                            </select>

                        </div>


                        <div class="chart-placeholder">

                            <i class="fa-solid fa-chart-line"></i>

                            <h3>Stock analytics will appear here</h3>

                            <p>
                                Connect your inventory data to display stock trends.
                            </p>

                        </div>

                    </div>



                    <!-- STOCK ALERTS -->

                    <div class="panel alerts-panel">

                        <div class="panel-heading">

                            <div>

                                <h3>Stock Alerts</h3>

                                <p>Items requiring attention</p>

                            </div>

                            <i class="fa-solid fa-ellipsis"></i>

                        </div>


                        <div class="empty-state">

                            <i class="fa-solid fa-circle-check"></i>

                            <h4>No stock alerts yet</h4>

                            <p>
                                Low-stock and expired products will appear here.
                            </p>

                        </div>

                    </div>


                </div>



                <!-- RECENT ACTIVITY -->

                <div class="panel activity-panel">


                    <div class="panel-heading">

                        <div>

                            <h3>Recent Activity</h3>

                            <p>Latest inventory operations</p>

                        </div>

                        <a href="#">View all</a>

                    </div>



                    <div class="table-container">

                        <table>

                            <thead>

                                <tr>

                                    <th>ACTIVITY</th>

                                    <th>USER</th>

                                    <th>DATE</th>

                                    <th>STATUS</th>

                                </tr>

                            </thead>


                            <tbody>

                                <tr>

                                    <td colspan="4" class="table-empty">

                                        No recent activities to display.

                                    </td>

                                </tr>

                            </tbody>

                        </table>

                    </div>

                </div>



            <?php elseif ($page === 'add'): ?>


                <!-- ADD PRODUCT PAGE -->

                <?php
                include __DIR__ . '/admin/inventory/add.php';
                ?>



            <?php elseif ($page === 'view'): ?>


                <!-- VIEW INVENTORY PAGE -->

                <?php
                include __DIR__ . '/admin/inventory/view.php';
                ?>



            <?php elseif ($page === 'edit'): ?>


                <!-- EDIT PRODUCT PAGE -->

                <?php
                include __DIR__ . '/admin/inventory/edit.php';
                ?>



            <?php elseif ($page === 'details'): ?>


                <!-- PRODUCT DETAILS PAGE -->

                <?php
                include __DIR__ . '/admin/inventory/details.php';
                ?>



            <?php elseif ($page === 'categories'): ?>


                <!-- CATEGORIES PAGE -->

                <?php
                include __DIR__ . '/admin/inventory/categories.php';
                ?>


            <?php elseif ($page === 'purchase'): ?>

                <!-- PURCHASE DASHBOARD -->
                <?php
                include __DIR__ . '/admin/Purchase/dashboard.php';
                ?>


            <?php elseif ($page === 'sales'): ?>

                <!-- SALES / ORDERS PAGE -->
                <?php
                include __DIR__ . '/admin/Purchase/sales.php';
                ?>


            <?php elseif ($page === 'returns'): ?>

                <!-- RETURN & REFUND PAGE -->
                <?php
                include __DIR__ . '/admin/Purchase/return.php';
                ?>


            <?php endif; ?>


        </section>



        <!-- ======================================
             FOOTER
        ======================================= -->

        <footer class="footer">

            <p>
                © <?php echo date("Y"); ?>
                <strong>STORA</strong>.
                All rights reserved.
            </p>


            <p>
                Inventory Management System
                <span>•</span>
                Version 1.0
            </p>

        </footer>


    </main>

</div>



<!-- JAVASCRIPT -->

<script src="assets/js/dashboard.js"></script>


</body>
</html>