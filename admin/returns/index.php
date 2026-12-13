
<?php
// STORA - Returns & Refund Dashboard
// Sample data for the initial dashboard design.

$totalReturns = 18;
$pendingReturns = 5;
$approvedReturns = 10;
$rejectedReturns = 3;
$totalRefund = 45000;

$returns = [
    [
        "id" => "RET-0018",
        "date" => "13 Dec, 2026",
        "customer" => "Aarati Thapa",
        "product" => "Laptop",
        "reason" => "Damaged Product",
        "amount" => 35000,
        "status" => "Pending"
    ],
    [
        "id" => "RET-0017",
        "date" => "12 Dec, 2026",
        "customer" => "Sneha Shrestha",
        "product" => "Keyboard",
        "reason" => "Wrong Item",
        "amount" => 7500,
        "status" => "Approved"
    ],
    [
        "id" => "RET-0016",
        "date" => "10 Dec, 2026",
        "customer" => "Priya Karki",
        "product" => "Monitor",
        "reason" => "Defective Product",
        "amount" => 45000,
        "status" => "Approved"
    ],
    [
        "id" => "RET-0015",
        "date" => "08 Dec, 2026",
        "customer" => "Riya Sharma",
        "product" => "Mouse",
        "reason" => "Other",
        "amount" => 1200,
        "status" => "Rejected"
    ]
];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Returns & Refund | STORA</title>

    <link rel="stylesheet" href="../../assets/css/returns.css">

    <link rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
</head>

<body>

<div class="dashboard">

    <!-- SIDEBAR -->
    <aside class="sidebar">

        <div class="logo">
            <i class="fa-solid fa-cubes"></i> STORA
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

        <a href="../sales/index.php" class="menu-item">
            <i class="fa-solid fa-cart-shopping"></i> Sales / Orders
        </a>

        <div class="menu-item active">
            <i class="fa-solid fa-rotate-left"></i> Returns & Refund
        </div>

        <div class="submenu">
            <a href="index.php" class="selected">Returns Dashboard</a>
            <a href="new-return.php">New Return</a>
            <a href="return-list.php">Return List</a>
            <a href="refund-requests.php">Refund Requests</a>
            <a href="refund-history.php">Refund History</a>
        </div>

        <a href="../reports/index.php" class="menu-item">
            <i class="fa-solid fa-chart-column"></i> Reports
        </a>

        <a href="../account/index.php" class="menu-item">
            <i class="fa-solid fa-user"></i> Account
        </a>

        <p class="menu-heading">OTHER</p>

        <a href="../utilities/index.php" class="menu-item">
            <i class="fa-solid fa-gear"></i> Utilities
        </a>

    </aside>


    <!-- MAIN CONTENT -->
    <main class="main-content">

        <header class="top-header">

            <div>
                <h2>Returns & Refund</h2>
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
                    <p>Here's what's happening with your returns today.</p>
                </div>

                <div class="date-box">
                    <i class="fa-regular fa-calendar"></i>
                    <?php echo date("d M Y"); ?>
                </div>

            </div>


            <!-- STATISTICS -->
            <div class="stats-grid">

                <div class="stat-card">
                    <div class="stat-icon blue">
                        <i class="fa-solid fa-rotate-left"></i>
                    </div>
                    <p>Total Returns</p>
                    <h2><?php echo $totalReturns; ?></h2>
                    <small>All return requests</small>
                </div>

                <div class="stat-card">
                    <div class="stat-icon orange">
                        <i class="fa-solid fa-clock"></i>
                    </div>
                    <p>Pending Returns</p>
                    <h2><?php echo $pendingReturns; ?></h2>
                    <small>Waiting for approval</small>
                </div>

                <div class="stat-card">
                    <div class="stat-icon green">
                        <i class="fa-solid fa-circle-check"></i>
                    </div>
                    <p>Approved Returns</p>
                    <h2><?php echo $approvedReturns; ?></h2>
                    <small>Successfully approved</small>
                </div>

                <div class="stat-card">
                    <div class="stat-icon purple">
                        <i class="fa-solid fa-wallet"></i>
                    </div>
                    <p>Total Refund Amount</p>
                    <h2>Rs. <?php echo number_format($totalRefund); ?></h2>
                    <small>Sample refund amount</small>
                </div>

            </div>


            <!-- RETURN OVERVIEW -->
            <div class="overview-grid">

                <div class="panel overview-panel">

                    <h3>Return Overview</h3>
                    <p>Summary of return requests</p>

                    <div class="overview-content">

                        <div class="overview-number">
                            <h2><?php echo $totalReturns; ?></h2>
                            <p>Total Requests</p>
                        </div>

                        <div class="overview-number">
                            <h2 class="text-green">
                                <?php echo $approvedReturns; ?>
                            </h2>
                            <p>Approved</p>
                        </div>

                        <div class="overview-number">
                            <h2 class="text-orange">
                                <?php echo $pendingReturns; ?>
                            </h2>
                            <p>Pending</p>
                        </div>

                        <div class="overview-number">
                            <h2 class="text-red">
                                <?php echo $rejectedReturns; ?>
                            </h2>
                            <p>Rejected</p>
                        </div>

                    </div>

                </div>


                <div class="panel refund-panel">

                    <h3>Refund Summary</h3>
                    <p>Refund information</p>

                    <div class="refund-icon">
                        <i class="fa-solid fa-money-bill-transfer"></i>
                    </div>

                    <h2>Rs. <?php echo number_format($totalRefund); ?></h2>
                    <p>Total sample refund amount</p>

                    <a href="refund-requests.php">
                        View Refund Requests
                        <i class="fa-solid fa-arrow-right"></i>
                    </a>

                </div>

            </div>


            <!-- RECENT RETURNS -->
            <div class="panel returns-panel">

                <div class="panel-heading">

                    <div>
                        <h3>
                            <i class="fa-solid fa-list"></i>
                            Recent Return Requests
                        </h3>
                        <p>Latest customer return requests</p>
                    </div>

                    <a href="return-list.php" class="view-all">
                        View All
                        <i class="fa-solid fa-arrow-right"></i>
                    </a>

                </div>


                <div class="table-container">

                    <table>

                        <thead>
                            <tr>
                                <th>Return ID</th>
                                <th>Date</th>
                                <th>Customer</th>
                                <th>Product</th>
                                <th>Reason</th>
                                <th>Amount</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php foreach ($returns as $return): ?>

                            <tr>

                                <td>
                                    <?php echo htmlspecialchars($return["id"]); ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($return["date"]); ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($return["customer"]); ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($return["product"]); ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($return["reason"]); ?>
                                </td>

                                <td>
                                    Rs. <?php echo number_format($return["amount"]); ?>
                                </td>

                                <td>
                                    <span class="status-badge <?php
                                        echo strtolower($return["status"]);
                                    ?>">
                                        <?php echo htmlspecialchars($return["status"]); ?>
                                    </span>
                                </td>

                                <td>
                                    <a class="view-btn"
                                       href="return-list.php?id=<?php
                                       echo urlencode($return["id"]); ?>">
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
