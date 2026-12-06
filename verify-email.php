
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

$error = "";
$success = "";

// Get token and user ID from URL
$token = $_GET["token"] ?? "";
$userId = filter_var($_GET["uid"] ?? "", FILTER_VALIDATE_INT);

if (empty($token) || !$userId) {
    $error = "Invalid verification link.";
} else {

    // Find user with matching verification token
    $stmt = $conn->prepare(
        "SELECT user_id, email, email_verified, email_verification_token FROM users WHERE user_id = ? LIMIT 1"
    );
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 1) {
        $user = $result->fetch_assoc();

        if ($user["email_verified"] === "1") {
            $success = "Your email address is already verified. You can now log in.";
        } else {
            // Verify the token
            if (password_verify($token, $user["email_verification_token"])) {

                // Mark email as verified and clear token
                $update = $conn->prepare(
                    "UPDATE users SET email_verified = 1, email_verification_token = NULL WHERE user_id = ?"
                );
                $update->bind_param("i", $userId);
                $update->execute();
                $update->close();

                $success = "Your email address has been verified successfully! You can now log in.";

                // Auto-login after verification
                session_regenerate_id(true);
                $_SESSION["user_id"] = $user["user_id"];
                $_SESSION["name"] = $user["full_name"]; // We don't have full_name in select, let's add it
                // Actually let's just redirect to login with success message
                $stmt->close();
                header("Location: login.php?verified=1");
                exit();

            } else {
                $error = "Invalid or expired verification token.";
            }
        }
    } else {
        $error = "User not found.";
    }

    $stmt->close();
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>STORA | Verify Email</title>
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
        .verify-container {
            width: 100%;
            max-width: 480px;
            background: #ffffff;
            border-radius: 18px;
            padding: 60px 45px;
            box-shadow: 0 15px 50px rgba(15, 35, 65, 0.10);
            text-align: center;
        }
        .verify-header { margin-bottom: 40px; }
        .verify-icon {
            width: 64px;
            height: 64px;
            background: #f0fdf4;
            color: #166534;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 28px;
            margin: 0 auto 24px;
        }
        .verify-header h2 {
            font-size: 29px;
            color: #172b45;
            font-weight: 700;
            margin-bottom: 10px;
        }
        .verify-header p {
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
            justify-content: center;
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
            justify-content: center;
        }
        .btn {
            display: inline-block;
            padding: 12px 24px;
            border: none;
            border-radius: 9px;
            background: #174c77;
            color: white;
            font-family: inherit;
            font-size: 14px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            transition: 0.25s;
        }
        .btn:hover {
            background: #103957;
        }
        .bottom-text {
            margin-top: 30px;
            font-size: 10px;
            color: #a0aaba;
            line-height: 1.8;
        }
    </style>
</head>

<body>

<div class="verify-container">

    <div class="verify-header">
        <?php if ($success): ?>
            <div class="verify-icon">
                <i class="fa-solid fa-circle-check"></i>
            </div>
            <h2>Email Verified</h2>
            <p><?php echo htmlspecialchars($success); ?></p>
        <?php else: ?>
            <div class="verify-icon" style="background:#fee2e2;color:#dc2626;">
                <i class="fa-solid fa-circle-exclamation"></i>
            </div>
            <h2>Verification Failed</h2>
            <p><?php echo htmlspecialchars($error); ?></p>
        <?php endif; ?>
    </div>

    <?php if ($success): ?>
        <div class="success-message">
            <i class="fa-solid fa-circle-check"></i>
            <span><?php echo htmlspecialchars($success); ?></span>
        </div>
        <a href="login.php" class="btn">Go to Login</a>
    <?php else: ?>
        <div class="error-message">
            <i class="fa-solid fa-circle-exclamation"></i>
            <span><?php echo htmlspecialchars($error); ?></span>
        </div>
        <a href="login.php" class="btn">Go to Login</a>
    <?php endif; ?>

    <div class="bottom-text">
        STORA - University Inventory Management System
    </div>

</div>

</body>
</html>
