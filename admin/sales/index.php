
<?php
// STORA - Sales / Orders Dashboard
// This version uses sample data.
// We will connect it to MySQL in the next stage.

$totalOrders = 24;
$totalSales = 250000;
$completedOrders = 20;
$pendingOrders = 4;

$orders = [
    [
        "id" => "SO-00124",
        "date" => "13 Dec, 2026",
        "customer" => "Aarati Thapa",
        "items" => "Laptop (1), Mouse (1)",
        "amount" => 35000,
        "status" => "Completed"
    ],
    [
        "id" => "SO-00123",
        "date" => "12 Dec, 2026",
        "customer" => "Sneha Shrestha",
        "items" => "Keyboard (1)",
        "amount" => 7500,
        "status" => "Pending"
    ],
    [
        "id" => "SO-00122",
        "date" => "10 Dec, 2026",
        "customer" => "Priya Karki",
        "items" => "Monitor (1)",
        "amount" => 45000,
        "status" => "Completed"
    ],
    [
        "id" => "SO-00121",
        "date" => "08 Dec, 2026",
        "customer" => "Riya Sharma",
        "items" => "Cable (2), Adapter (1)",
        "amount" => 12000,
        "status" => "Completed"
    ]
];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Sales / Orders | STORA</title>

    <link rel="stylesheet" href="../../assets/css/sales.css">
    <link rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
</head>

<body>

<div class="dashboard">

    <!-- SIDEBAR -->
    <aside class="sidebar">

        <div class="logo">
            <i class="fa-solid fa-cubes"></i>
            STORA
        </div>

        <p class="menu-heading">MAIN MENU</p>

        <a href="../index.php" class="menu-item">
            <i class="fa-solid fa-house"></i> Dashboard
        </a>

        <a href="../inventory/index.php" class="menu-item">
            <i class="fa-solid fa-boxes-stacked"></i> Inventory
        </a>

        <a href="../purchase/index.php" class="menu-item">
            <i class="fa-solid fa-cart-shopping"></i> Purchase
        </a>

        <div class="menu-item active">
            <i class="fa-solid fa-cart-shopping"></i>
            Sales / Orders
        </div>

        <div class="submenu">
            <a href="index.php" class="selected">Sales Orders</a>
            <a href="new-order.php">New Order</a>
            <a href="order-list.php">Order List</a>
            <a href="order-details.php">Order Details</a>
            <a href="invoices.php">Invoices</a>
        </div>

        <a href="../returns/index.php" class="menu-item">
            <i class="fa-solid fa-rotate-left"></i>
            Returns & Refund
        </a>

        <a href="../reports/index.php" class="menu-item">
            <i class="fa-solid fa-chart-column"></i> Reports
        </a>

        <a href="../account/index.php" class="menu-item">
            <i class="fa-solid fa-user"></i> Account
        </a>

        <p class="menu-heading other">OTHER</p>

        <a href="../utilities/index.php" class="menu-item">
            <i class="fa-solid fa-gear"></i> Utilities
        </a>

    </aside>


    <!-- MAIN CONTENT -->
    <main class="main-content">

        <!-- TOP HEADER -->
        <header class="top-header">

            <div>
                <h2>Sales / Orders</h2>
                <p>Welcome back to your workspace</p>
            </div>

            <div class="header-right">
                <input type="search" placeholder="Search anything...">

                <button class="notification">
                    <i class="fa-regular fa-bell"></i>
                </button>

                <div class="profile">
                    <div class="avatar">A</div>
                    <div>
                        <strong>Anshika Bista</strong>
                        <small>Administrator</small>
                    </div>
                </div>
            </div>

        </header>


        <section class="content">

            <div class="welcome-row">
                <div>
                    <h1>Good day, Anshika Bista!</h1>
                    <p>Here's what's happening with your sales today.</p>
                </div>

                <div class="date-box">
                    <i class="fa-regular fa-calendar"></i>
                    <?php echo date("d M Y"); ?>
                </div>
            </div>


            <!-- STATISTICS CARDS -->
            <div class="stats-grid">

                <div class="stat-card">
                    <div class="stat-icon blue">
                        <i class="fa-solid fa-cart-shopping"></i>
                    </div>
                    <p>Total Orders</p>
                    <h2><?php echo $totalOrders; ?></h2>
                    <small>All registered orders</small>
                </div>

                <div class="stat-card">
                    <div class="stat-icon purple">
                        <i class="fa-solid fa-money-bill-wave"></i>
                    </div>
                    <p>Total Sales</p>
                    <h2>Rs. <?php echo number_format($totalSales); ?></h2>
                    <small>Total sales amount</small>
                </div>

                <div class="stat-card">
                    <div class="stat-icon green">
                        <i class="fa-solid fa-circle-check"></i>
                    </div>
                    <p>Completed Orders</p>
                    <h2><?php echo $completedOrders; ?></h2>
                    <small>Successfully completed</small>
                </div>

                <div class="stat-card">
                    <div class="stat-icon orange">
                        <i class="fa-solid fa-clock"></i>
                    </div>
                    <p>Pending Orders</p>
                    <h2><?php echo $pendingOrders; ?></h2>
                    <small>Orders awaiting completion</small>
                </div>

            </div>


            <!-- CHARTS -->
            <div class="charts-grid">

                <div class="panel sales-chart">
                    <div class="panel-heading">
                        <div>
                            <h3>Sales Overview</h3>
                            <p>Monthly sales trend</p>
                        </div>

                        <select>
                            <option>This Month</option>
                            <option>This Week</option>
                            <option>This Year</option>
                        </select>
                    </div>

                    <div class="chart-placeholder">
                        <div class="chart-bars">
                            <?php
                            $values = [45, 70, 50, 85, 95, 135, 100, 110];

                            foreach ($values as $value) {
                                echo '<div class="bar" style="height:'
                                    . $value . 'px"></div>';
                            }
                            ?>
                        </div>

                        <div class="chart-labels">
                            <span>1 Dec</span>
                            <span>3 Dec</span>
                            <span>5 Dec</span>
                            <span>7 Dec</span>
                            <span>9 Dec</span>
                            <span>11 Dec</span>
                            <span>13 Dec</span>
                        </div>
                    </div>
                </div>


                <div class="panel status-panel">
                    <h3>Order Status</h3>

                    <div class="status-content">

                        <div class="donut">
                            <div class="donut-inner">
                                <strong><?php echo $totalOrders; ?></strong>
                                <small>Total</small>
                            </div>
                        </div>

                        <div class="status-list">
                            <p><span class="dot green-dot"></span>
                                Completed <strong><?php echo $completedOrders; ?></strong>
                            </p>

                            <p><span class="dot orange-dot"></span>
                                Pending <strong><?php echo $pendingOrders; ?></strong>
                            </p>

                            <p><span class="dot blue-dot"></span>
                                Cancelled <strong>0</strong>
                            </p>
                        </div>

                    </div>
                </div>

            </div>


            <!-- RECENT ORDERS TABLE -->
            <div class="panel orders-panel">

                <div class="panel-heading">
                    <div>
                        <h3>
                            <i class="fa-solid fa-list"></i>
                            Recent Orders
                        </h3>
                        <p>Latest customer orders</p>
                    </div>

                    <a href="order-list.php" class="view-all">
                        View All <i class="fa-solid fa-arrow-right"></i>
                    </a>
                </div>


                <div class="table-container">

                    <table>
                        <thead>
                            <tr>
                                <th>Order ID</th>
                                <th>Order Date</th>
                                <th>Customer</th>
                                <th>Items</th>
                                <th>Total Amount</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php foreach ($orders as $order): ?>

                            <tr>
                                <td><?php echo htmlspecialchars($order["id"]); ?></td>

                                <td><?php echo htmlspecialchars($order["date"]); ?></td>

                                <td><?php echo htmlspecialchars($order["customer"]); ?></td>

                                <td><?php echo htmlspecialchars($order["items"]); ?></td>

                                <td>Rs. <?php echo number_format($order["amount"]); ?></td>

                                <td>
                                    <span class="status-badge <?php
                                        echo strtolower($order["status"]);
                                    ?>">
                                        <?php echo htmlspecialchars($order["status"]); ?>
                                    </span>
                                </td>

                                <td>
                                    <a class="view-btn"
                                       href="order-details.php?id=<?php
                                       echo urlencode($order["id"]); ?>">
                                        <i class="fa-regular fa-eye"></i> View
                                    </a>
                                </td>
                            </tr>

                        <?php endforeach; ?>

                        </tbody>
                    </table>

                </div>

            </div>

        </section>

    </main>

</div>

</body>
</html>
