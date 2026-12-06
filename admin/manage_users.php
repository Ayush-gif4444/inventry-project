
<?php

require_once "auth.php";
require_once "../config/db.php";

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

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
                    header("Location: manage_users.php?status=added");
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
            header("Location: manage_users.php?status=deleted");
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
                header("Location: manage_users.php?status=role_changed");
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

?>

<!DOCTYPE html>
<html>
<head>
    <title>Manage Users - STORA Admin</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            background: #f4f6f9;
            margin: 0;
            padding: 30px;
        }
        .container {
            max-width: 1200px;
            margin: auto;
        }
        h1 {
            color: #1e293b;
        }
        .card {
            background: white;
            padding: 22px;
            border-radius: 10px;
            margin-bottom: 25px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        .stats {
            font-size: 18px;
            font-weight: bold;
            color: #2563eb;
        }
        input, select {
            width: 100%;
            padding: 11px;
            margin: 8px 0 15px;
            box-sizing: border-box;
            border: 1px solid #ddd;
            border-radius: 5px;
        }
        button, .btn {
            padding: 10px 16px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
        }
        .primary {
            background: #2563eb;
            color: white;
        }
        .primary:hover {
            background: #1d4ed8;
        }
        .delete {
            background: #dc2626;
            color: white;
        }
        .delete:hover {
            background: #b91c1c;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            background: white;
        }
        th, td {
            padding: 14px;
            border-bottom: 1px solid #eee;
            text-align: left;
        }
        th {
            background: #1e293b;
            color: white;
        }
        .success {
            color: green;
            margin-bottom: 15px;
            font-weight: bold;
        }
        .error {
            color: red;
            margin-bottom: 15px;
            font-weight: bold;
        }
        .actions {
            display: flex;
            gap: 8px;
            align-items: center;
            flex-wrap: wrap;
        }
        .back-link {
            margin-top: 20px;
            display: inline-block;
            color: #2563eb;
            text-decoration: none;
            font-weight: bold;
        }
        .back-link:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body>

<div class="container">
    <h1>Manage Users</h1>
    <p>Welcome, <strong><?php echo e($_SESSION["user_id"]); ?></strong> (Administrator)</p>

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
