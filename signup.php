
<?php

// ==========================================
// ERROR REPORTING
// ==========================================

error_reporting(E_ALL);
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
ini_set('log_errors', '1');

// ==========================================
// SESSION AND DATABASE CONNECTION
// ==========================================

session_start();

// Load config and security helpers (must come before any security function calls)
require_once __DIR__ . "/config/db.php";

// Enforce HTTPS in production
enforceHTTPS();

// Redirect if already logged in
if (isset($_SESSION["user_id"]) && isset($_SESSION["role"])) {

    $role = strtolower(trim($_SESSION["role"]));

    if ($role === "admin") {
        header("Location: index.php");
        exit();

    } elseif ($role === "department_head") {
        header("Location: DepartmentHead/dashboard.php");
        exit();

    } elseif ($role === "teacher" || $role === "staff") {
        header("Location: Teacher/dashboard.php");
        exit();
    }
}

$error = "";
$success = "";
$name = "";
$email = "";
$role = "";
$departmentId = "";

// Fetch available roles for dropdown
$roles = [];
$rolesStmt = $conn->query("SELECT role_name FROM roles ORDER BY role_name");
if ($rolesStmt) {
    while ($r = $rolesStmt->fetch_assoc()) {
        $roles[] = $r['role_name'];
    }
}

// Fetch departments for dropdown
$departments = [];
$deptStmt = $conn->query("SELECT department_id, department_name FROM departments ORDER BY department_name");
if ($deptStmt) {
    while ($d = $deptStmt->fetch_assoc()) {
        $departments[] = $d;
    }
}

// ==========================================
// SIGNUP PROCESS
// ==========================================

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Validate CSRF token
    if (!validateCSRFToken($_POST["csrf_token"] ?? "")) {
        die("Invalid CSRF token.");
    }

    $name     = trim($_POST["full_name"] ?? "");
    $email    = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";
    $confirm  = $_POST["confirm_password"] ?? "";
    $role     = trim($_POST["role"] ?? "");
    $departmentId = filter_var($_POST["department_id"] ?? "", FILTER_VALIDATE_INT);

    // Validate inputs
    if ($name === "" || $email === "" || $password === "" || $confirm === "" || $role === "") {
        $error = "Please fill in all required fields.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    } else {
        // Password strength validation
        $passwordErrors = validatePasswordStrength($password);
        if (!empty($passwordErrors)) {
            $error = implode(" ", $passwordErrors);
        } elseif ($password !== $confirm) {
            $error = "Passwords do not match.";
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

                    // Hash the password
                    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

                    // Generate email verification token
                    $verifyToken = generateToken();
                    $verifyTokenHash = password_hash($verifyToken, PASSWORD_DEFAULT);

                    // Insert the new user (unverified by default)
                    $stmt = $conn->prepare(
                        "INSERT INTO users (full_name, email, password, role_id, department_id, status, email_verified, email_verification_token)
                         VALUES (?, ?, ?, ?, ?, 'active', 0, ?)"
                    );
                    $stmt->bind_param("sssisi", $name, $email, $hashedPassword, $roleId, $departmentId, $verifyTokenHash);

                    if ($stmt->execute()) {
                        $userId = $stmt->insert_id;
                        $stmt->close();

                        // Send verification email
                        $verifyLink = (isHTTPS() ? "https://" : "http://") . $_SERVER['HTTP_HOST'] . "/inventry-project/verify-email.php?token=" . urlencode($verifyToken) . "&uid=" . $userId;

                        $emailBody = "
                        <h2>Welcome to STORA!</h2>
                        <p>Hi " . htmlspecialchars($name) . ",</p>
                        <p>Thank you for creating an account. Please verify your email address by clicking the button below:</p>
                        <p>
                            <a href='" . $verifyLink . "' style='background:#174c77;color:#fff;padding:12px 24px;text-decoration:none;border-radius:6px;display:inline-block;'>
                                Verify Email Address
                            </a>
                        </p>
                        <p>Or copy and paste this link into your browser:<br>" . $verifyLink . "</p>
                        <p>This link will expire in 24 hours.</p>
                        <p>If you did not create this account, please ignore this email.</p>
                        ";

                        $mailSent = sendEmail(
                            $email,
                            "STORA - Verify Your Email Address",
                            $emailBody,
                            true
                        );

                        if ($mailSent) {
                            $success = "Account created successfully! A verification email has been sent to " . htmlspecialchars($email) . ". Please verify your email before logging in.";
                        } else {
                            $success = "Account created successfully! However, we could not send the verification email. Please contact support.";
                        }

                        // Clear form values after success
                        $name = $email = "";
                        $departmentId = "";

                    } else {
                        $error = "Unable to create account. Please try again.";
                    }
                }
            }
        }
    }
}

// Generate CSRF token for the form
$csrfToken = generateCSRFToken();

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>STORA | Create Account</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            min-height: 100vh;
            background: #f3f6fb;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 25px;
            color: #1e293b;
        }

        .signup-container {
            width: 100%;
            max-width: 1050px;
            min-height: 620px;
            background: #ffffff;
            border-radius: 18px;
            display: grid;
            grid-template-columns: 1fr 1fr;
            overflow: hidden;
            box-shadow: 0 15px 50px rgba(15, 35, 65, 0.10);
        }

        /* LEFT SIDE */
        .signup-left {
            background: linear-gradient(145deg, #102c4b, #174c77);
            padding: 55px 45px;
            color: white;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            position: relative;
            overflow: hidden;
        }

        .signup-left::before {
            content: "";
            position: absolute;
            width: 300px;
            height: 300px;
            border-radius: 50%;
            background: rgba(255,255,255,0.05);
            top: -100px;
            right: -100px;
        }

        .signup-left::after {
            content: "";
            position: absolute;
            width: 250px;
            height: 250px;
            border-radius: 50%;
            background: rgba(255,255,255,0.04);
            bottom: -100px;
            left: -100px;
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 13px;
            position: relative;
            z-index: 1;
        }

        .brand-icon {
            width: 46px;
            height: 46px;
            background: rgba(255,255,255,0.15);
            border: 1px solid rgba(255,255,255,0.2);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 23px;
        }

        .brand h1 {
            font-size: 27px;
            font-weight: 800;
            letter-spacing: 2px;
        }

        .brand span {
            display: block;
            font-size: 10px;
            letter-spacing: 1.5px;
            color: #cbdced;
            margin-top: 3px;
            font-weight: 500;
        }

        .left-content {
            position: relative;
            z-index: 1;
            margin-top: 55px;
        }

        .left-content .tag {
            display: inline-block;
            background: rgba(255,255,255,0.12);
            padding: 9px 15px;
            border-radius: 30px;
            font-size: 11px;
            letter-spacing: 1px;
            margin-bottom: 22px;
        }

        .left-content h2 {
            font-size: 37px;
            line-height: 1.3;
            margin-bottom: 18px;
            font-weight: 700;
        }

        .left-content p {
            color: #d0deec;
            font-size: 14px;
            line-height: 1.9;
            max-width: 380px;
        }

        .features {
            margin-top: 35px;
            display: flex;
            flex-direction: column;
            gap: 18px;
        }

        .feature {
            display: flex;
            align-items: center;
            gap: 13px;
            font-size: 13px;
            color: #e2edf7;
        }

        .feature i {
            width: 34px;
            height: 34px;
            border-radius: 9px;
            background: rgba(255,255,255,0.12);
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .left-footer {
            position: relative;
            z-index: 1;
            font-size: 11px;
            color: #b7cadb;
            margin-top: 50px;
        }

        /* RIGHT SIDE */
        .signup-right {
            padding: 65px 55px;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }

        .signup-heading {
            margin-bottom: 35px;
        }

        .signup-heading .welcome {
            color: #2563a6;
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 1.5px;
            margin-bottom: 12px;
        }

        .signup-heading h2 {
            font-size: 29px;
            color: #172b45;
            font-weight: 700;
            margin-bottom: 10px;
        }

        .signup-heading p {
            font-size: 13px;
            color: #8491a3;
            line-height: 1.7;
        }

        /* ERROR MESSAGE */
        .error-message {
            background: #fff1f0;
            border: 1px solid #fecaca;
            color: #b42318;
            padding: 13px 15px;
            border-radius: 9px;
            font-size: 12px;
            margin-bottom: 22px;
            display: flex;
            gap: 10px;
            align-items: center;
        }

        /* SUCCESS MESSAGE */
        .success-message {
            background: #f0fdf4;
            border: 1px solid #bbf7d0;
            color: #166534;
            padding: 13px 15px;
            border-radius: 9px;
            font-size: 12px;
            margin-bottom: 22px;
            display: flex;
            gap: 10px;
            align-items: center;
        }

        /* FORM */
        .form-group {
            margin-bottom: 22px;
        }

        .form-group label {
            display: block;
            font-size: 12px;
            font-weight: 600;
            color: #34445a;
            margin-bottom: 10px;
        }

        .form-group small {
            font-size: 11px;
            color: #8491a3;
            display: block;
            margin-top: 4px;
        }

        .input-container {
            height: 51px;
            border: 1px solid #dce3ed;
            border-radius: 9px;
            display: flex;
            align-items: center;
            padding: 0 15px;
            transition: 0.2s;
            background: #ffffff;
            position: relative;
        }

        .input-container:focus-within {
            border-color: #2872b9;
            box-shadow: 0 0 0 3px rgba(40,114,185,0.10);
        }

        .input-container > i {
            color: #8997a8;
            font-size: 15px;
            margin-right: 12px;
        }

        .input-container input,
        .input-container select {
            width: 100%;
            border: none;
            outline: none;
            font-family: inherit;
            font-size: 13px;
            color: #26364a;
            background: transparent;
        }

        .input-container input::placeholder {
            color: #a8b2c0;
        }

        .toggle-password {
            border: none;
            background: transparent;
            cursor: pointer;
            color: #8997a8;
            font-size: 15px;
            padding: 5px;
            position: absolute;
            right: 12px;
        }

        .toggle-password:hover {
            color: #2563a6;
        }

        /* SIGNUP BUTTON */
        .signup-button {
            width: 100%;
            height: 51px;
            border: none;
            border-radius: 9px;
            background: #174c77;
            color: white;
            font-family: inherit;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: 0.25s;
            box-shadow: 0 5px 15px rgba(23,76,119,0.18);
            margin-top: 10px;
        }

        .signup-button:hover {
            background: #103957;
            transform: translateY(-1px);
        }

        .signup-button i {
            margin-left: 8px;
        }

        /* LOGIN LINK */
        .login-link {
            margin-top: 25px;
            text-align: center;
            font-size: 12px;
            color: #718096;
        }

        .login-link a {
            color: #2563a6;
            text-decoration: none;
            font-weight: 600;
        }

        .login-link a:hover {
            text-decoration: underline;
        }

        .bottom-text {
            text-align: center;
            font-size: 10px;
            color: #a0aaba;
            margin-top: 35px;
            line-height: 1.8;
        }

        /* RESPONSIVE DESIGN */
        @media (max-width: 850px) {
            .signup-container {
                max-width: 520px;
                grid-template-columns: 1fr;
            }

            .signup-left {
                padding: 35px;
                min-height: 320px;
            }

            .left-content {
                margin-top: 40px;
            }

            .left-content h2 {
                font-size: 28px;
            }

            .features {
                display: none;
            }

            .left-footer {
                margin-top: 35px;
            }

            .signup-right {
                padding: 45px 35px;
            }
        }

        @media (max-width: 480px) {
            body {
                padding: 12px;
            }

            .signup-left {
                padding: 28px 23px;
            }

            .signup-right {
                padding: 38px 23px;
            }

            .left-content h2 {
                font-size: 25px;
            }

            .signup-heading h2 {
                font-size: 25px;
            }
        }
    </style>

</head>

<body>

<div class="signup-container">

    <!-- LEFT PANEL -->
    <div class="signup-left">
        <div class="brand">
            <div class="brand-icon">
                <i class="fa-solid fa-boxes-stacked"></i>
            </div>
            <div>
                <h1>STORA</h1>
                <span>UNIVERSITY INVENTORY SYSTEM</span>
            </div>
        </div>

        <div class="left-content">
            <div class="tag">
                <i class="fa-solid fa-building-columns"></i>
                UNIVERSITY RESOURCE MANAGEMENT
            </div>
            <h2>
                Smarter Inventory.
                <br>
                Better Management.
            </h2>
            <p>
                A centralized platform to manage university resources,
                monitor inventory, coordinate departments, and simplify
                resource distribution.
            </p>
            <div class="features">
                <div class="feature">
                    <i class="fa-solid fa-boxes-stacked"></i>
                    <span>Centralized Inventory Management</span>
                </div>
                <div class="feature">
                    <i class="fa-solid fa-building"></i>
                    <span>Department-wise Resource Tracking</span>
                </div>
                <div class="feature">
                    <i class="fa-solid fa-chart-line"></i>
                    <span>Efficient Stock Monitoring and Reporting</span>
                </div>
            </div>
        </div>
        <div class="left-footer">
            © <?php echo date("Y"); ?> STORA. All rights reserved.
        </div>
    </div>

    <!-- RIGHT PANEL -->
    <div class="signup-right">

        <div class="signup-heading">
            <div class="welcome">Welcome to STORA</div>
            <h2>Create Your Account</h2>
            <p>
                Enter your university details to create a new
                inventory management account.
            </p>
        </div>

        <!-- ERROR MESSAGE -->
        <?php if (!empty($error)): ?>
            <div class="error-message">
                <i class="fa-solid fa-circle-exclamation"></i>
                <span><?php echo htmlspecialchars($error); ?></span>
            </div>
        <?php endif; ?>

        <!-- SUCCESS MESSAGE -->
        <?php if (!empty($success)): ?>
            <div class="success-message">
                <i class="fa-solid fa-circle-check"></i>
                <span><?php echo htmlspecialchars($success); ?></span>
            </div>
        <?php endif; ?>

        <!-- SIGNUP FORM -->
        <form method="POST" action="">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">

            <div class="form-group">
                <label for="full_name">Full Name</label>
                <div class="input-container">
                    <i class="fa-regular fa-user"></i>
                    <input
                        type="text"
                        id="full_name"
                        name="full_name"
                        placeholder="Enter your full name"
                        value="<?php echo htmlspecialchars($name); ?>"
                        required
                        autocomplete="name"
                    >
                </div>
            </div>

            <div class="form-group">
                <label for="email">Email Address</label>
                <div class="input-container">
                    <i class="fa-regular fa-envelope"></i>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        placeholder="Enter your university email"
                        value="<?php echo htmlspecialchars($email); ?>"
                        required
                        autocomplete="email"
                    >
                </div>
                <small>A verification email will be sent to this address.</small>
            </div>

            <div class="form-group">
                <label for="department_id">Department</label>
                <div class="input-container">
                    <i class="fa-solid fa-building"></i>
                    <select id="department_id" name="department_id">
                        <option value="">Select Department</option>
                        <?php foreach ($departments as $dept): ?>
                            <option value="<?php echo $dept['department_id']; ?>"
                                <?php if ($departmentId == $dept['department_id']) echo "selected"; ?>>
                                <?php echo htmlspecialchars($dept['department_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label for="role">User Role</label>
                <div class="input-container">
                    <i class="fa-solid fa-user-tag"></i>
                    <select id="role" name="role" required>
                        <?php foreach ($roles as $r): ?>
                            <option value="<?php echo htmlspecialchars($r); ?>"
                                <?php if ($role === $r) echo "selected"; ?>>
                                <?php echo ucfirst(str_replace("_", " ", $r)); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <div class="input-container">
                    <i class="fa-solid fa-lock"></i>
                    <input
                        type="password"
                        id="password"
                        name="password"
                        placeholder="Create a password"
                        required
                        autocomplete="new-password"
                    >
                    <button
                        type="button"
                        class="toggle-password"
                        id="togglePassword"
                        aria-label="Show password"
                    >
                        <i class="fa-regular fa-eye" id="eyeIcon"></i>
                    </button>
                </div>
                <small>8+ chars, uppercase, lowercase, number, special character</small>
            </div>

            <div class="form-group">
                <label for="confirm_password">Confirm Password</label>
                <div class="input-container">
                    <i class="fa-solid fa-lock"></i>
                    <input
                        type="password"
                        id="confirm_password"
                        name="confirm_password"
                        placeholder="Confirm your password"
                        required
                        autocomplete="new-password"
                    >
                    <button
                        type="button"
                        class="toggle-password"
                        id="toggleConfirmPassword"
                        aria-label="Show password"
                    >
                        <i class="fa-regular fa-eye" id="eyeIconConfirm"></i>
                    </button>
                </div>
            </div>

            <button type="submit" class="signup-button">
                Create Account
                <i class="fa-solid fa-arrow-right"></i>
            </button>
        </form>

        <div class="login-link">
            <p>Already have an account?
                <a href="login.php">Sign in</a>
            </p>
        </div>

        <div class="bottom-text">
            STORA - University Inventory Management System
            <br>
            Manage resources. Track inventory. Stay organized.
        </div>

    </div>
</div>

<!-- SHOW / HIDE PASSWORD -->
<script>
    function setupToggle(buttonId, eyeId, inputId) {
        const button = document.getElementById(buttonId);
        const eye = document.getElementById(eyeId);
        const input = document.getElementById(inputId);

        button.addEventListener("click", function () {
            if (input.type === "password") {
                input.type = "text";
                eye.classList.remove("fa-eye");
                eye.classList.add("fa-eye-slash");
                button.setAttribute("aria-label", "Hide password");
            } else {
                input.type = "password";
                eye.classList.remove("fa-eye-slash");
                eye.classList.add("fa-eye");
                button.setAttribute("aria-label", "Show password");
            }
        });
    }

    setupToggle("togglePassword", "eyeIcon", "password");
    setupToggle("toggleConfirmPassword", "eyeIconConfirm", "confirm_password");
</script>

</body>
</html>
