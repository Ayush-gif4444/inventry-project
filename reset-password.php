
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
$token = $_GET["token"] ?? "";
$userId = filter_var($_GET["uid"] ?? "", FILTER_VALIDATE_INT);

// Generate CSRF token
$csrfToken = generateCSRFToken();

// Validate token and user
$resetValid = false;
$resetExpires = "";

if (empty($token) || !$userId) {
    $error = "Invalid password reset link.";
} else {

    $stmt = $conn->prepare(
        "SELECT user_id, email, password_reset_token, password_reset_expires FROM users WHERE user_id = ? LIMIT 1"
    );
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 1) {
        $user = $result->fetch_assoc();
        $resetExpires = $user["password_reset_expires"];

        if ($user["password_reset_token"] && password_verify($token, $user["password_reset_token"])) {
            // Check if token is expired
            if ($resetExpires && new DateTime($resetExpires) > new DateTime()) {
                $resetValid = true;
            } else {
                $error = "This password reset link has expired. Please request a new one.";
            }
        } else {
            $error = "Invalid password reset link.";
        }
    } else {
        $error = "Invalid password reset link.";
    }

    $stmt->close();
}

// ==========================================
// RESET PASSWORD PROCESS
// ==========================================

if ($_SERVER["REQUEST_METHOD"] === "POST" && $resetValid) {

    // Validate CSRF token
    if (!validateCSRFToken($_POST["csrf_token"] ?? "")) {
        die("Invalid CSRF token.");
    }

    $password = $_POST["password"] ?? "";
    $confirm = $_POST["confirm_password"] ?? "";

    if (empty($password) || empty($confirm)) {
        $error = "Please fill in both password fields.";
    } else {
        $passwordErrors = validatePasswordStrength($password);
        if (!empty($passwordErrors)) {
            $error = implode(" ", $passwordErrors);
        } elseif ($password !== $confirm) {
            $error = "Passwords do not match.";
        } else {

            // Hash new password
            $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

            // Update password and clear reset token
            $update = $conn->prepare(
                "UPDATE users SET password = ?, password_reset_token = NULL, password_reset_expires = NULL WHERE user_id = ?"
            );
            $update->bind_param("si", $hashedPassword, $userId);
            $update->execute();
            $update->close();

            $success = "Your password has been reset successfully! You can now log in.";
            $resetValid = false; // Hide form after success
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>STORA | Reset Password</title>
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
        .reset-container {
            width: 100%;
            max-width: 480px;
            background: #ffffff;
            border-radius: 18px;
            padding: 60px 45px;
            box-shadow: 0 15px 50px rgba(15, 35, 65, 0.10);
        }
        .reset-header { text-align: center; margin-bottom: 40px; }
        .reset-header .welcome {
            color: #2563a6;
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 1.5px;
            margin-bottom: 12px;
        }
        .reset-header h2 {
            font-size: 29px;
            color: #172b45;
            font-weight: 700;
            margin-bottom: 10px;
        }
        .reset-header p {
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
            position: relative;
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
        .toggle-password:hover { color: #2563a6; }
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

<div class="reset-container">

    <div class="reset-header">
        <div class="welcome">Welcome to STORA</div>
        <h2>Reset Password</h2>
        <p>Create a new password for your account.</p>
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
        <a href="login.php" style="display:inline-block;margin-top:15px;padding:12px 24px;background:#174c77;color:#fff;text-decoration:none;border-radius:9px;font-weight:600;">Go to Login</a>
    <?php endif; ?>

    <!-- FORM -->
    <?php if ($resetValid && empty($success)): ?>
    <form method="POST" action="">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">

        <div class="form-group">
            <label for="password">New Password</label>
            <div class="input-container">
                <i class="fa-solid fa-lock"></i>
                <input
                    type="password"
                    id="password"
                    name="password"
                    placeholder="New password"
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
                    placeholder="Confirm new password"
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

        <button type="submit" class="btn-primary">Reset Password</button>
    </form>
    <?php endif; ?>

    <div class="login-link">
        <p>Remember your password?
            <a href="login.php">Sign in</a>
        </p>
        <p>Need a new reset link?
            <a href="forgot-password.php">Request again</a>
        </p>
    </div>

    <div class="bottom-text">
        STORA - University Inventory Management System
    </div>

</div>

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
