
<?php

require_once __DIR__ . "/auth.php";
require_once __DIR__ . "/../config/db.php";

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

// Partial mode: when included from index.php, render only inner content (no full HTML wrapper)
$isAdminPartial = defined('VIEW_ADMIN_USERS');

$message = "";
$error = "";

// Fetch available roles for dropdown
$roles = [];
$rolesStmt = $conn->query("SELECT role_name FROM roles ORDER BY role_name");
if ($rolesStmt) {
    while ($r = $rolesStmt->fetch_assoc()) {
        $roles[] = $r['role_name'];
    }
}

// ==========================================
// ADD USER
// ==========================================
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["action"]) && $_POST["action"] === "add") {

    if (!hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"] ?? "")) {
        die("Invalid request.");
    }

    $name     = trim($_POST["full_name"] ?? "");
    $email    = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";
    $role     = trim($_POST["role"] ?? "");

    if ($name === "" || $email === "" || $password === "" || $role === "") {
        $error = "Please fill in all fields.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    } elseif (strlen($password) < 8) {
        $error = "Password must be at least 8 characters long.";
    } elseif (!in_array($role, $roles, true)) {
        $error = "Invalid role selected.";
    } else {

        // Check if email already exists
        $checkStmt = $conn->prepare("SELECT user_id FROM users WHERE email = ? LIMIT 1");
        $checkStmt->bind_param("s", $email);
        $checkStmt->execute();
        $checkResult = $checkStmt->get_result();

        if ($checkResult->num_rows > 0) {
            $error = "An account with this email already exists.";
            $checkStmt->close();
        } else {
            $checkStmt->close();

            // Look up role_id
            $roleStmt = $conn->prepare("SELECT role_id FROM roles WHERE role_name = ? LIMIT 1");
            $roleStmt->bind_param("s", $role);
            $roleStmt->execute();
            $roleResult = $roleStmt->get_result();

            if ($roleResult->num_rows === 0) {
                $error = "Selected role not found.";
                $roleStmt->close();
            } else {
                $roleRow = $roleResult->fetch_assoc();
                $roleId = $roleRow['role_id'];
                $roleStmt->close();

                // Hash password and insert user
                $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

                $stmt = $conn->prepare(
                    "INSERT INTO users (full_name, email, password, role_id, status)
                     VALUES (?, ?, ?, ?, 'active')"
                );
                $stmt->bind_param("sssi", $name, $email, $hashedPassword, $roleId);

                if ($stmt->execute()) {
                    header("Location: index.php?page=users&status=added");
                    exit();
                } else {
                    $error = "Unable to add user.";
                }

                $stmt->close();
            }
        }
    }
}

// ==========================================
// DELETE USER
// ==========================================
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["action"]) && $_POST["action"] === "delete") {

    if (!hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"] ?? "")) {
        die("Invalid request.");
    }

    $id = filter_var($_POST["id"] ?? "", FILTER_VALIDATE_INT);

    if (!$id || $id === (int)$_SESSION["user_id"]) {
        $error = "Invalid request. You cannot delete your own account.";
    } else {
        $stmt = $conn->prepare("DELETE FROM users WHERE user_id=?");
        $stmt->bind_param("i", $id);

        if ($stmt->execute()) {
            header("Location: index.php?page=users&status=deleted");
            exit();
        } else {
            $error = "Unable to delete user.";
        }

        $stmt->close();
    }
}

// ==========================================
// CHANGE USER ROLE
// ==========================================
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["action"]) && $_POST["action"] === "change_role") {

    if (!hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"] ?? "")) {
        die("Invalid request.");
    }

    $id   = filter_var($_POST["id"] ?? "", FILTER_VALIDATE_INT);
    $role = trim($_POST["role"] ?? "");

    if (!$id || $id === (int)$_SESSION["user_id"]) {
        $error = "Invalid request. You cannot change your own role.";
    } elseif (!in_array($role, $roles, true)) {
        $error = "Invalid role selected.";
    } else {
        // Look up role_id
        $roleStmt = $conn->prepare("SELECT role_id FROM roles WHERE role_name = ? LIMIT 1");
        $roleStmt->bind_param("s", $role);
        $roleStmt->execute();
        $roleResult = $roleStmt->get_result();

        if ($roleResult->num_rows === 0) {
            $error = "Selected role not found.";
            $roleStmt->close();
        } else {
            $roleRow = $roleResult->fetch_assoc();
            $roleId = $roleRow['role_id'];
            $roleStmt->close();

            $stmt = $conn->prepare("UPDATE users SET role_id=? WHERE user_id=?");
            $stmt->bind_param("ii", $roleId, $id);

            if ($stmt->execute()) {
                header("Location: index.php?page=users&status=role_changed");
                exit();
            } else {
                $error = "Unable to change role.";
            }

            $stmt->close();
        }
    }
}

// ==========================================
// FETCH USERS
// ==========================================
$result = $conn->query(
    "SELECT
        u.user_id AS id,
        u.full_name,
        u.email,
        r.role_name AS role,
        u.created_at
     FROM users u
     INNER JOIN roles r ON u.role_id = r.role_id
     ORDER BY u.user_id DESC"
);

$total_users = $result ? $result->num_rows : 0;

$status = $_GET["status"] ?? "";

// ==========================================
// PARTIAL MODE (included from index.php?page=users)
// ==========================================
if ($isAdminPartial): ?>

<section class="page-content">
    <div class="welcome-section">
        <div>
            <h1>Manage Users</h1>
            <p>Add new users, change roles, and remove accounts.</p>
        </div>
        <div class="date-display">
            <i class="fa-regular fa-calendar"></i>
            <?php echo date("d M Y"); ?>
        </div>
    </div>

    <!-- Status messages -->
    <?php if ($status === "added"): ?>
        <div class="panel" style="background:#f0fdf4; border-color:#86efac; color:#166534;">
            <strong>User added successfully!</strong>
        </div>
    <?php endif; ?>

    <?php if ($status === "deleted"): ?>
        <div class="panel" style="background:#f0fdf4; border-color:#86efac; color:#166534;">
            <strong>User deleted successfully!</strong>
        </div>
    <?php endif; ?>

    <?php if ($status === "role_changed"): ?>
        <div class="panel" style="background:#f0fdf4; border-color:#86efac; color:#166534;">
            <strong>User role changed successfully!</strong>
        </div>
    <?php endif; ?>

    <?php if ($error !== ""): ?>
        <div class="panel" style="background:#fef2f2; border-color:#fecaca; color:#991b1b;">
            <strong><?php echo e($error); ?></strong>
        </div>
    <?php endif; ?>

    <!-- Summary stat -->
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-top">
                <div class="stat-icon green">
                    <i class="fa-solid fa-users"></i>
                </div>
                <span class="stat-label">Total Users</span>
            </div>
            <h2><?php echo (int)$total_users; ?></h2>
            <p>Registered Accounts</p>
            <a href="#">View all <i class="fa-solid fa-arrow-right"></i></a>
        </div>
    </div>

    <!-- Add User Form -->
    <div class="panel">
        <div class="panel-heading">
            <div>
                <h3>Add New User</h3>
                <p>Create a new account with role and password.</p>
            </div>
        </div>
        <form method="POST" style="margin-top:15px; display:grid; grid-template-columns:repeat(auto-fit, minmax(200px, 1fr)); gap:15px; align-items:end;">
            <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION["csrf_token"]); ?>">
            <input type="hidden" name="action" value="add">

            <div>
                <label style="display:block; font-size:11px; color:#64748b; margin-bottom:5px; font-weight:600;">Full Name</label>
                <input type="text" name="full_name" placeholder="Full Name" required style="width:100%; padding:10px; border:1px solid #e5e9f0; border-radius:7px; font-size:12px;">
            </div>

            <div>
                <label style="display:block; font-size:11px; color:#64748b; margin-bottom:5px; font-weight:600;">Email Address</label>
                <input type="email" name="email" placeholder="email@domain.com" required style="width:100%; padding:10px; border:1px solid #e5e9f0; border-radius:7px; font-size:12px;">
            </div>

            <div>
                <label style="display:block; font-size:11px; color:#64748b; margin-bottom:5px; font-weight:600;">Password (min 8 chars)</label>
                <input type="password" name="password" placeholder="Password" required style="width:100%; padding:10px; border:1px solid #e5e9f0; border-radius:7px; font-size:12px;">
            </div>

            <div>
                <label style="display:block; font-size:11px; color:#64748b; margin-bottom:5px; font-weight:600;">User Role</label>
                <select name="role" required style="width:100%; padding:10px; border:1px solid #e5e9f0; border-radius:7px; font-size:12px; background:white;">
                    <?php foreach ($roles as $r): ?>
                        <option value="<?php echo e($r); ?>">
                            <?php echo ucfirst(str_replace("_", " ", $r)); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div style="grid-column:1 / -1;">
                <button type="submit" style="background:#2563eb; color:white; border:none; padding:12px 20px; border-radius:7px; font-size:13px; font-weight:600; cursor:pointer; width:auto;">
                    Add User
                </button>
            </div>
        </form>
    </div>

    <!-- User List -->
    <div class="panel activity-panel" style="margin-top:25px;">
        <div class="panel-heading">
            <div>
                <h3>All Registered Users</h3>
                <p><?php echo (int)$total_users; ?> account(s) found.</p>
            </div>
        </div>
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Role</th>
                        <th>Created At</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($total_users > 0): ?>
                        <?php while ($row = $result->fetch_assoc()): ?>
                            <tr>
                                <td><?php echo (int)$row["id"]; ?></td>
                                <td><?php echo e($row["full_name"]); ?></td>
                                <td><?php echo e($row["email"]); ?></td>
                                <td><?php echo e(ucfirst(str_replace("_", " ", $row["role"]))); ?></td>
                                <td><?php echo e($row["created_at"]); ?></td>
                                <td>
                                    <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
                                        <!-- Change Role -->
                                        <form method="POST" style="display:inline; margin:0;" onsubmit="return confirm('Change this user\'s role?');">
                                            <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION["csrf_token"]); ?>">
                                            <input type="hidden" name="action" value="change_role">
                                            <input type="hidden" name="id" value="<?php echo (int)$row["id"]; ?>">
                                            <select name="role" style="padding:6px 8px; border:1px solid #e5e9f0; border-radius:5px; font-size:11px; background:white;">
                                                <?php foreach ($roles as $r): ?>
                                                    <option value="<?php echo e($r); ?>" <?php if ($row["role"] === $r) echo "selected"; ?>>
                                                        <?php echo ucfirst(str_replace("_", " ", $r)); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                            <button type="submit" style="background:#2563eb; color:white; border:none; padding:6px 12px; border-radius:5px; font-size:11px; cursor:pointer;">Change</button>
                                        </form>

                                        <!-- Delete -->
                                        <?php if ((int)$row["id"] !== (int)$_SESSION["user_id"]): ?>
                                            <form method="POST" style="display:inline; margin:0;" onsubmit="return confirm('Delete this user?');">
                                                <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION["csrf_token"]); ?>">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id" value="<?php echo (int)$row["id"]; ?>">
                                                <button type="submit" style="background:#dc2626; color:white; border:none; padding:6px 12px; border-radius:5px; font-size:11px; cursor:pointer;">Delete</button>
                                            </form>
                                        <?php else: ?>
                                            <span style="color:#9aa3b2; font-size:11px;">(you)</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" class="table-empty">No users found.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>

<?php else: ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Users - STORA Admin</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        * { margin:0; padding:0; box-sizing:border-box; font-family:"Segoe UI",Arial,sans-serif; }
        body { background:#f4f7fc; color:#172033; padding:30px; }
        .container { max-width:1200px; margin:auto; }
        h1 { color:#1e293b; margin-bottom:10px; }
        .card { background:white; padding:22px; border-radius:10px; margin-bottom:25px; box-shadow:0 2px 4px rgba(0,0,0,0.1); }
        .stats { font-size:18px; font-weight:bold; color:#2563eb; }
        input, select { width:100%; padding:11px; margin:8px 0 15px; box-sizing:border-box; border:1px solid #ddd; border-radius:5px; }
        button, .btn { padding:10px 16px; border:none; border-radius:5px; cursor:pointer; text-decoration:none; display:inline-block; }
        .primary { background:#2563eb; color:white; }
        .primary:hover { background:#1d4ed8; }
        .delete { background:#dc2626; color:white; }
        .delete:hover { background:#b91c1c; }
        table { width:100%; border-collapse:collapse; background:white; }
        th, td { padding:14px; border-bottom:1px solid #eee; text-align:left; }
        th { background:#1e293b; color:white; }
        .success { color:green; margin-bottom:15px; font-weight:bold; }
        .error { color:red; margin-bottom:15px; font-weight:bold; }
        .actions { display:flex; gap:8px; align-items:center; flex-wrap:wrap; }
        .back-link { margin-top:20px; display:inline-block; color:#2563eb; text-decoration:none; font-weight:bold; }
        .back-link:hover { text-decoration:underline; }
    </style>
</head>
<body>

<div class="container">
    <h1>Manage Users</h1>
    <p>Welcome, <strong><?php echo e($_SESSION["name"] ?? $_SESSION["user_id"]); ?></strong> (Administrator)</p>

    <div class="card">
        <h2>Total Registered Users</h2>
        <div class="stats"><?php echo $total_users; ?> Users</div>
    </div>

    <?php if ($status === "added"): ?>
        <p class="success">User added successfully!</p>
    <?php endif; ?>

    <?php if ($status === "deleted"): ?>
        <p class="success">User deleted successfully!</p>
    <?php endif; ?>

    <?php if ($status === "role_changed"): ?>
        <p class="success">User role changed successfully!</p>
    <?php endif; ?>

    <?php if ($error !== ""): ?>
        <p class="error"><?php echo e($error); ?></p>
    <?php endif; ?>

    <!-- ADD USER FORM -->
    <div class="card">
        <h2>Add New User</h2>
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION["csrf_token"]); ?>">
            <input type="hidden" name="action" value="add">

            <label>Full Name</label>
            <input type="text" name="full_name" placeholder="Full Name" required>

            <label>Email Address</label>
            <input type="email" name="email" placeholder="email@domain.com" required>

            <label>Password (min 8 characters)</label>
            <input type="password" name="password" placeholder="Password" required>

            <label>User Role</label>
            <select name="role" required>
                <?php foreach ($roles as $r): ?>
                    <option value="<?php echo e($r); ?>">
                        <?php echo ucfirst(str_replace("_", " ", $r)); ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <button type="submit" class="primary">Add User</button>
        </form>
    </div>

    <!-- USER LIST -->
    <div class="card">
        <h2>All Registered Users</h2>

        <table>
            <tr>
                <th>ID</th>
                <th>Name</th>
                <th>Email</th>
                <th>Role</th>
                <th>Created At</th>
                <th>Actions</th>
            </tr>

            <?php if ($total_users > 0): ?>
                <?php while ($row = $result->fetch_assoc()): ?>
                    <tr>
                        <td><?php echo (int)$row["id"]; ?></td>
                        <td><?php echo e($row["full_name"]); ?></td>
                        <td><?php echo e($row["email"]); ?></td>
                        <td><?php echo e(ucfirst(str_replace("_", " ", $row["role"]))); ?></td>
                        <td><?php echo e($row["created_at"]); ?></td>
                        <td>
                            <div class="actions">
                                <!-- Change Role -->
                                <form method="POST" style="display:inline;" onsubmit="return confirm('Change this user\'s role?');">
                                    <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION["csrf_token"]); ?>">
                                    <input type="hidden" name="action" value="change_role">
                                    <input type="hidden" name="id" value="<?php echo (int)$row["id"]; ?>">
                                    <select name="role" style="padding:6px 8px; border:1px solid #ddd; border-radius:4px; font-size:12px;">
                                        <?php foreach ($roles as $r): ?>
                                            <option value="<?php echo e($r); ?>" <?php if ($row["role"] === $r) echo "selected"; ?>>
                                                <?php echo ucfirst(str_replace("_", " ", $r)); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="submit" class="primary" style="padding:6px 10px; font-size:12px;">Change</button>
                                </form>

                                <!-- Delete -->
                                <?php if ((int)$row["id"] !== (int)$_SESSION["user_id"]): ?>
                                    <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this user?');">
                                        <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION["csrf_token"]); ?>">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?php echo (int)$row["id"]; ?>">
                                        <button type="submit" class="delete">Delete</button>
                                    </form>
                                <?php else: ?>
                                    <span style="color:#999;">(you)</span>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endwhile; ?>
            <?php else: ?>
                <tr>
                    <td colspan="6">No users found.</td>
                </tr>
            <?php endif; ?>
        </table>
    </div>

    <a href="../index.php" class="back-link">Back to Dashboard</a>
</div>

</body>
</html>
<?php endif; ?>
