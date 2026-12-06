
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

// Check session timeout
if (isset($_SESSION['user_id']) && isSessionExpired()) {
    $_SESSION = [];
    session_destroy();
    header("Location: login.php?expired=1");
    exit();
}

// Update session activity if logged in
if (isset($_SESSION['user_id'])) {
    updateSessionActivity();
}

$ip = getClientIP();

// ==========================================
// REMEMBER ME AUTO-LOGIN
// ==========================================

if (!isset($_SESSION["user_id"]) && isset($_COOKIE["remember_token"])) {
    $cookieData = explode(":", $_COOKIE["remember_token"], 2);
    if (count($cookieData) === 2) {
        $cookieUserId = (int)$cookieData[0];
        $cookieToken = $cookieData[1];

        $stmt = $conn->prepare(
            "SELECT u.user_id, u.full_name, u.email, u.status, u.email_verified,
                    u.remember_token, r.role_name, u.department_id
             FROM users u
             INNER JOIN roles r ON u.role_id = r.role_id
             WHERE u.user_id = ? AND u.remember_token IS NOT NULL
             LIMIT 1"
        );
        $stmt->bind_param("i", $cookieUserId);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();

            // Verify the remember token against stored hash
            if (password_verify($cookieToken, $user["remember_token"])) {
                session_regenerate_id(true);

                $_SESSION["user_id"] = $user["user_id"];
                $_SESSION["name"] = $user["full_name"];
                $_SESSION["email"] = $user["email"];
                $_SESSION["role"] = strtolower(trim($user["role_name"]));
                $_SESSION["department_id"] = $user["department_id"];
                $_SESSION["email_verified"] = (bool)$user["email_verified"];
                $_SESSION["last_activity"] = date('Y-m-d H:i:s');

                // Generate new remember token (rotate)
                $newToken = generateToken();
                $hashedToken = password_hash($newToken, PASSWORD_DEFAULT);

                $update = $conn->prepare("UPDATE users SET remember_token = ? WHERE user_id = ?");
                $update->bind_param("si", $hashedToken, $user["user_id"]);
                $update->execute();
                $update->close();

                // Set new cookie with userId:token
                setcookie(
                    "remember_token",
                    $user["user_id"] . ":" . $newToken,
                    time() + (REMEMBER_ME_DAYS * 24 * 60 * 60),
                    "/",
                    "",
                    true,
                    true
                );

                // Redirect based on role
                $role = strtolower(trim($user["role_name"]));
                if ($role === "admin") {
                    header("Location: index.php");
                    exit();
                } elseif ($role === "department_head") {
                    header("Location: DepartmentHead/dashboard.php");
                    exit();
                } else {
                    header("Location: Teacher/dashboard.php");
                    exit();
                }
            }
        }
        $stmt->close();
    }
}

// Redirect if already logged in
if (isset($_SESSION["user_id"]) && isset($_SESSION["role"])) {

    // Check email verification
    if (EMAIL_VERIFY_REQUIRED && empty($_SESSION['email_verified'])) {
        header("Location: verify-email.php");
        exit();
    }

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
$rateLimitRemaining = MAX_LOGIN_ATTEMPTS;

// ==========================================
// LOGIN PROCESS
// ==========================================

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Validate CSRF token
    if (!validateCSRFToken($_POST["csrf_token"] ?? "")) {
        die("Invalid CSRF token.");
    }

    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";
    $remember = isset($_POST["remember"]) && $_POST["remember"] === "on";

    // Check IP-based rate limit BEFORE processing
    $rateLimit = checkRateLimit($conn, $ip);
    $rateLimitRemaining = $rateLimit['remaining'] ?? 0;

    if (!$rateLimit['allowed']) {
        $error = "Too many failed login attempts. Your IP is locked out for " . ($rateLimit['minutes_remaining'] ?? LOCKOUT_MINUTES) . " minutes.";
    } elseif (empty($email) || empty($password)) {
        $error = "Please enter both email and password.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    } else {

        // Check if user exists and account is not locked
        $sql = "SELECT
                    u.user_id,
                    u.full_name,
                    u.email,
                    u.password,
                    u.status,
                    u.email_verified,
                    u.failed_login_attempts,
                    u.lockout_until,
                    r.role_name
                FROM users u
                INNER JOIN roles r ON u.role_id = r.role_id
                WHERE u.email = ?
                LIMIT 1";

        $stmt = $conn->prepare($sql);

        if (!$stmt) {
            $error = "Unable to process your login. Please try again.";
        } else {

            $stmt->bind_param("s", $email);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($result->num_rows === 1) {

                $user = $result->fetch_assoc();

                // Check user lockout
                $lockout = checkUserLockout($conn, $user["user_id"]);

                if ($lockout['locked']) {
                    incrementFailedAttempts($conn, $user["user_id"]);
                    $error = "Account is locked due to multiple failed attempts. Try again in " . $lockout['minutes_remaining'] . " minutes.";
                    $stmt->close();

                } elseif ($user["status"] !== "active") {
                    $error = "Your account is inactive. Please contact the administrator.";
                    $stmt->close();

                } elseif (password_verify($password, $user["password"])) {

                    // SUCCESSFUL LOGIN
                    resetRateLimit($conn, $ip);
                    resetUserFailedAttempts($conn, $user["user_id"]);

                    // Regenerate session ID
                    session_regenerate_id(true);

                    // Store user information in session
                    $_SESSION["user_id"] = $user["user_id"];
                    $_SESSION["name"] = $user["full_name"];
                    $_SESSION["email"] = $user["email"];
                    $_SESSION["role"] = strtolower(trim($user["role_name"]));
                    $_SESSION["department_id"] = $user["department_id"];
                    $_SESSION["email_verified"] = (bool)$user["email_verified"];
                    $_SESSION["last_activity"] = date('Y-m-d H:i:s');

                    // Handle Remember Me
                    if ($remember) {
                        $rememberToken = generateToken();
                        $cookieToken = generateToken(16);

                        // Store hashed token in database
                        $hashedToken = password_hash($rememberToken, PASSWORD_DEFAULT);
                        $expires = date('Y-m-d H:i:s', strtotime("+ " . REMEMBER_ME_DAYS . " days"));

                        $update = $conn->prepare(
                            "UPDATE users SET remember_token = ? WHERE user_id = ?"
                        );
                        $update->bind_param("si", $hashedToken, $user["user_id"]);
                        $update->execute();
                        $update->close();

                        // Set remember me cookie
                        setcookie(
                            "remember_token",
                            $user["user_id"] . ":" . $rememberToken,
                            time() + (REMEMBER_ME_DAYS * 24 * 60 * 60),
                            "/",
                            "",
                            true, // Secure (HTTPS only)
                            true  // HttpOnly
                        );
                    }

                    // Check email verification
                    if (EMAIL_VERIFY_REQUIRED && !$user["email_verified"]) {
                        $stmt->close();
                        header("Location: verify-email.php");
                        exit();
                    }

                    // Redirect according to role
                    switch (strtolower(trim($user["role_name"]))) {

                        case "admin":
                            header("Location: index.php");
                            exit();

                        case "department_head":
                            header("Location: DepartmentHead/dashboard.php");
                            exit();

                        case "teacher":
                        case "staff":
                            header("Location: Teacher/dashboard.php");
                            exit();

                        default:
                            session_unset();
                            session_destroy();
                            $error = "Your account has an invalid role. Contact the administrator.";
                    }

                } else {
                    // INCORRECT PASSWORD
                    incrementFailedAttempts($conn, $user["user_id"]);
                    $error = "Incorrect email or password.";
                }

            } else {
                // EMAIL NOT FOUND
                // Still increment attempts on a dummy ID to prevent timing attacks
                $error = "Incorrect email or password.";
            }

            $stmt->close();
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

    <title>STORA | Login</title>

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

        .login-container {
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
        .login-left {
            background: linear-gradient(145deg, #102c4b, #174c77);
            padding: 55px 45px;
            color: white;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            position: relative;
            overflow: hidden;
        }

        .login-left::before {
            content: "";
            position: absolute;
            width: 300px;
            height: 300px;
            border-radius: 50%;
            background: rgba(255,255,255,0.05);
            top: -100px;
            right: -100px;
        }

        .login-left::after {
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
        .login-right {
            padding: 65px 55px;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }

        .login-heading {
            margin-bottom: 35px;
        }

        .login-heading .welcome {
            color: #2563a6;
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 1.5px;
            margin-bottom: 12px;
        }

        .login-heading h2 {
            font-size: 29px;
            color: #172b45;
            font-weight: 700;
            margin-bottom: 10px;
        }

        .login-heading p {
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

        /* RATE LIMIT WARNING */
        .rate-limit-warning {
            background: #fef3c7;
            border: 1px solid #fcd34d;
            color: #92400e;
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

        .input-container {
            height: 51px;
            border: 1px solid #dce3ed;
            border-radius: 9px;
            display: flex;
            align-items: center;
            padding: 0 15px;
            transition: 0.2s;
            background: #ffffff;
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

        .input-container input {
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
        }

        .toggle-password:hover {
            color: #2563a6;
        }

        /* FORM OPTIONS */
        .form-options {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin: 5px 0 25px;
        }

        .remember {
            display: flex;
            align-items: center;
            gap: 7px;
            font-size: 11px;
            color: #718096;
        }

        .remember input {
            accent-color: #2465a0;
        }



        /* LOGIN BUTTON */
        .login-button {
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
        }
        .login-link {
            margin-top: 25px;
            text-align: center;
            font-size: 12px;
            color: #718096;
        }
        .login-button:hover {
            background: #103957;
            transform: translateY(-1px);
        }

        .login-button i {
            margin-left: 8px;
        }

        .security-note {
            margin-top: 30px;
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 8px;
            color: #91a0b1;
            font-size: 11px;
        }

        .security-note i {
            color: #29966b;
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
            .login-container {
                max-width: 520px;
                grid-template-columns: 1fr;
            }

            .login-left {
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

            .login-right {
                padding: 45px 35px;
            }
        }

        @media (max-width: 480px) {
            body {
                padding: 12px;
            }

            .login-left {
                padding: 28px 23px;
            }

            .login-right {
                padding: 38px 23px;
            }

            .left-content h2 {
                font-size: 25px;
            }

            .login-heading h2 {
                font-size: 25px;
            }
        }
    </style>

</head>

<body>

<div class="login-container">

    <!-- LEFT PANEL -->
    <div class="login-left">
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
    <div class="login-right">

        <div class="login-heading">
            <div class="welcome">Welcome to STORA</div>
            <h2>Sign In to Your Account</h2>
            <p>
                Enter your university credentials to access your
                inventory management dashboard.
            </p>
        </div>

        <!-- SESSION EXPIRED NOTICE -->
        <?php if (isset($_GET['expired']) && $_GET['expired'] == 1): ?>
            <div class="error-message">
                <i class="fa-solid fa-clock"></i>
                <span>Your session has expired. Please log in again.</span>
            </div>
        <?php endif; ?>

        <!-- ERROR MESSAGE -->
        <?php if (!empty($error)): ?>
            <div class="error-message">
                <i class="fa-solid fa-circle-exclamation"></i>
                <span><?php echo htmlspecialchars($error); ?></span>
            </div>
        <?php endif; ?>

        <!-- RATE LIMIT WARNING -->
        <?php if ($rateLimitRemaining <= 2 && $rateLimitRemaining > 0): ?>
            <div class="rate-limit-warning">
                <i class="fa-solid fa-triangle-exclamation"></i>
                <span>Only <?php echo $rateLimitRemaining; ?> login attempt(s) remaining before lockout.</span>
            </div>
        <?php endif; ?>

        <!-- LOGIN FORM -->
        <form method="POST" action="">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">

            <div class="form-group">
                <label for="email">Email Address</label>
                <div class="input-container">
                    <i class="fa-regular fa-envelope"></i>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        placeholder="Enter your university email"
                        value="<?php echo htmlspecialchars($_POST["email"] ?? ""); ?>"
                        required
                        autocomplete="username"
                    >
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
                        placeholder="Enter your password"
                        required
                        autocomplete="current-password"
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
            </div>

            <div class="form-options">
                <label class="remember">
                    <input type="checkbox" name="remember" value="on">
                    Remember me
                </label>
                <a href="forgot-password.php" style="font-size: 11px; color: #2563a6; text-decoration: none;">Forgot password?</a>
            </div>

            <button type="submit" class="login-button">
                Sign In
                <i class="fa-solid fa-arrow-right"></i>
            </button>
        </form>

        <div class="login-link">
            <p>Don't have an account?
                <a href="signup.php">Create one</a>
            </p>
        </div>

        <div class="security-note">
            <i class="fa-solid fa-shield-halved"></i>
            Secure access for authorized university personnel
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
    const togglePassword = document.getElementById("togglePassword");
    const passwordInput = document.getElementById("password");
    const eyeIcon = document.getElementById("eyeIcon");

    togglePassword.addEventListener("click", function () {
        if (passwordInput.type === "password") {
            passwordInput.type = "text";
            eyeIcon.classList.remove("fa-eye");
            eyeIcon.classList.add("fa-eye-slash");
            togglePassword.setAttribute("aria-label", "Hide password");
        } else {
            passwordInput.type = "password";
            eyeIcon.classList.remove("fa-eye-slash");
            eyeIcon.classList.add("fa-eye");
            togglePassword.setAttribute("aria-label", "Show password");
        }
    });
</script>

</body>
</html>
