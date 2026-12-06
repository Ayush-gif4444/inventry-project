
<?php

// ==========================================
// ERROR REPORTING
// ==========================================

error_reporting(E_ALL);
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');

// ==========================================
// SESSION AND DATABASE CONNECTION
// ==========================================

session_start();

// Load config and security helpers (must come before any security function calls)
require_once __DIR__ . "/config/db.php";

enforceHTTPS();

// Redirect if already logged in
if (isset($_SESSION["user_id"])) {
    $role = strtolower(trim($_SESSION["role"] ?? ""));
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

$error = "";
$success = "";
$email = "";

// Generate CSRF token
$csrfToken = generateCSRFToken();

// ==========================================
// FORGOT PASSWORD PROCESS
// ==========================================

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Validate CSRF token
    if (!validateCSRFToken($_POST["csrf_token"] ?? "")) {
        die("Invalid CSRF token.");
    }

    $email = trim($_POST["email"] ?? "");

    if (empty($email)) {
        $error = "Please enter your email address.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    } else {

        // Check if user exists (don't reveal if email exists or not for security)
        $stmt = $conn->prepare("SELECT user_id, email, email_verified FROM users WHERE email = ? LIMIT 1");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();

            if (!$user["email_verified"]) {
                $error = "Please verify your email address before resetting your password.";
            } else {
                // Generate reset token
                $resetToken = generateToken();
                $resetTokenHash = password_hash($resetToken, PASSWORD_DEFAULT);
                $resetExpires = date('Y-m-d H:i:s', strtotime("+ 1 hour"));

                // Store reset token
                $update = $conn->prepare(
                    "UPDATE users SET password_reset_token = ?, password_reset_expires = ? WHERE user_id = ?"
                );
                $update->bind_param("ssi", $resetTokenHash, $resetExpires, $user["user_id"]);
                $update->execute();
                $update->close();

                // Send reset email
                $resetLink = (isHTTPS() ? "https://" : "http://") . $_SERVER['HTTP_HOST'] . "/inventry-project/reset-password.php?token=" . urlencode($resetToken) . "&uid=" . $user["user_id"];

                $emailBody = "
                <h2>Password Reset Request</h2>
                <p>Hi " . htmlspecialchars($user["email"]) . ",</p>
                <p>You requested a password reset for your STORA account.</p>
                <p>
                    <a href='" . $resetLink . "' style='background:#174c77;color:#fff;padding:12px 24px;text-decoration:none;border-radius:6px;display:inline-block;'>
                        Reset Password
                    </a>
                </p>
                <p>Or copy and paste this link into your browser:<br>" . $resetLink . "</p>
                <p>This link will expire in 1 hour.</p>
                <p>If you did not request this, please ignore this email.</p>
                ";

                sendEmail(
                    $email,
                    "STORA - Password Reset",
                    $emailBody,
                    true
                );

                $success = "If an account exists with this email address, a password reset link has been sent.";
            }
        } else {
            // Don't reveal if email exists - show same success message
            $success = "If an account exists with this email address, a password reset link has been sent.";
        }

        $stmt->close();
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>STORA | Forgot Password</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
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
        .forgot-container {
            width: 100%;
            max-width: 480px;
            background: #ffffff;
            border-radius: 18px;
            padding: 60px 45px;
            box-shadow: 0 15px 50px rgba(15, 35, 65, 0.10);
        }
        .forgot-header { text-align: center; margin-bottom: 40px; }
        .forgot-header .welcome {
            color: #2563a6;
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 1.5px;
            margin-bottom: 12px;
        }
        .forgot-header h2 {
            font-size: 29px;
            color: #172b45;
            font-weight: 700;
            margin-bottom: 10px;
        }
        .forgot-header p {
            font-size: 13px;
            color: #8491a3;
            line-height: 1.7;
        }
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
        .form-group { margin-bottom: 22px; }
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
            background: #ffffff;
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
        .btn-primary {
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
        }
        .btn-primary:hover { background: #103957; }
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
        .bottom-text {
            margin-top: 30px;
            text-align: center;
            font-size: 10px;
            color: #a0aaba;
            line-height: 1.8;
        }
    </style>
</head>

<body>

<div class="forgot-container">

    <div class="forgot-header">
        <div class="welcome">Welcome to STORA</div>
        <h2>Forgot Password</h2>
        <p>Enter your email address and we'll send you a link to reset your password.</p>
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

    <!-- FORM -->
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
                    placeholder="Enter your email"
                    value="<?php echo htmlspecialchars($email); ?>"
                    required
                    autocomplete="email"
                >
            </div>
        </div>

        <button type="submit" class="btn-primary">Send Reset Link</button>
    </form>

    <div class="login-link">
        <p>Remember your password?
            <a href="login.php">Sign in</a>
        </p>
    </div>

    <div class="bottom-text">
        STORA - University Inventory Management System
    </div>

</div>

</body>
</html>
