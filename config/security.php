
<?php

// ==========================================
// SECURITY HELPER FUNCTIONS
// ==========================================

if (!defined('SECURITY_LOADED')) {
    define('SECURITY_LOADED', true);

    // Configuration
    define('MAX_LOGIN_ATTEMPTS', 5);
    define('LOCKOUT_MINUTES', 15);
    define('SESSION_TIMEOUT_MINUTES', 30);
    define('REMEMBER_ME_DAYS', 30);
    define('PASSWORD_MIN_LENGTH', 8);
    define('EMAIL_VERIFY_REQUIRED', filter_var(getenv('EMAIL_VERIFY_REQUIRED') ?? 'true', FILTER_VALIDATE_BOOLEAN));

    // Generate secure random token
    function generateToken($length = 32) {
        return bin2hex(random_bytes($length));
    }

    // Get client IP address
    function getClientIP() {
        if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
            return $_SERVER['HTTP_CLIENT_IP'];
        } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            return explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0];
        } elseif (!empty($_SERVER['HTTP_X_REAL_IP'])) {
            return $_SERVER['HTTP_X_REAL_IP'];
        } else {
            return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        }
    }

    // Check if request is HTTPS
    function isHTTPS() {
        return !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'
            || $_SERVER['SERVER_PORT'] == 443;
    }

    // Redirect to HTTPS if not secure (production)
    function enforceHTTPS() {
        if (!isHTTPS() && $_SERVER['SERVER_NAME'] !== 'localhost') {
            header("Location: https://" . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI']);
            exit();
        }
    }

    // Password strength validation
    function validatePasswordStrength($password) {
        $errors = [];

        if (strlen($password) < PASSWORD_MIN_LENGTH) {
            $errors[] = "Password must be at least " . PASSWORD_MIN_LENGTH . " characters long.";
        }

        if (!preg_match('/[A-Z]/', $password)) {
            $errors[] = "Password must contain at least one uppercase letter.";
        }

        if (!preg_match('/[a-z]/', $password)) {
            $errors[] = "Password must contain at least one lowercase letter.";
        }

        if (!preg_match('/[0-9]/', $password)) {
            $errors[] = "Password must contain at least one number.";
        }

        if (!preg_match('/[^A-Za-z0-9]/', $password)) {
            $errors[] = "Password must contain at least one special character.";
        }

        return $errors;
    }

    // Check IP-based rate limiting (login attempts)
    function checkRateLimit($conn, $ip) {
        $now = new DateTime();

        // Clean old records (older than 24 hours)
        $conn->query("DELETE FROM login_attempts WHERE last_attempt < DATE_SUB(NOW(), INTERVAL 24 HOUR)");

        // Get current attempt record for this IP
        $stmt = $conn->prepare("SELECT attempts, locked_until FROM login_attempts WHERE ip_address = ?");
        $stmt->bind_param("s", $ip);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 0) {
            // First attempt from this IP
            $stmt->close();
            $insert = $conn->prepare("INSERT INTO login_attempts (ip_address, attempts, last_attempt) VALUES (?, 1, NOW())");
            $insert->bind_param("s", $ip);
            $insert->execute();
            $insert->close();
            return ['allowed' => true, 'remaining' => MAX_LOGIN_ATTEMPTS - 1];
        }

        $row = $result->fetch_assoc();
        $stmt->close();

        $lockedUntil = $row['locked_until'] ? new DateTime($row['locked_until']) : null;

        // Check if currently locked out
        if ($lockedUntil && $now < $lockedUntil) {
            $remainingMinutes = (int)$now->diff($lockedUntil)->format('%i');
            return [
                'allowed' => false,
                'locked' => true,
                'minutes_remaining' => max(1, LOCKOUT_MINUTES - $remainingMinutes)
            ];
        }

        // Check if lockout expired, reset attempts
        if ($lockedUntil && $now >= $lockedUntil) {
            $reset = $conn->prepare("UPDATE login_attempts SET attempts = 0, locked_until = NULL WHERE ip_address = ?");
            $reset->bind_param("s", $ip);
            $reset->execute();
            $reset->close();

            $insert = $conn->prepare("UPDATE login_attempts SET attempts = 1, last_attempt = NOW() WHERE ip_address = ?");
            $insert->bind_param("s", $ip);
            $insert->execute();
            $insert->close();

            return ['allowed' => true, 'remaining' => MAX_LOGIN_ATTEMPTS - 1];
        }

        // Not locked, increment attempts
        $newAttempts = (int)$row['attempts'] + 1;

        if ($newAttempts >= MAX_LOGIN_ATTEMPTS) {
            $lockUntil = new DateTime();
            $lockUntil->add(new DateInterval('PT' . LOCKOUT_MINUTES . 'M'));

            $update = $conn->prepare("UPDATE login_attempts SET attempts = ?, last_attempt = NOW(), locked_until = ? WHERE ip_address = ?");
            $update->bind_param("iss", $newAttempts, $lockUntil->format('Y-m-d H:i:s'), $ip);
            $update->execute();
            $update->close();

            return [
                'allowed' => false,
                'locked' => true,
                'minutes_remaining' => LOCKOUT_MINUTES
            ];
        }

        $update = $conn->prepare("UPDATE login_attempts SET attempts = ?, last_attempt = NOW() WHERE ip_address = ?");
        $update->bind_param("is", $newAttempts, $ip);
        $update->execute();
        $update->close();

        return [
            'allowed' => true,
            'remaining' => MAX_LOGIN_ATTEMPTS - $newAttempts
        ];
    }

    // Reset rate limit on successful login
    function resetRateLimit($conn, $ip) {
        $conn->query("DELETE FROM login_attempts WHERE ip_address = '$ip'");
    }

    // Check user account lockout
    function checkUserLockout($conn, $userId) {
        $stmt = $conn->prepare("SELECT lockout_until FROM users WHERE user_id = ?");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 0) {
            $stmt->close();
            return ['locked' => false];
        }

        $row = $result->fetch_assoc();
        $stmt->close();

        if ($row['lockout_until']) {
            $lockUntil = new DateTime($row['lockout_until']);
            $now = new DateTime();

            if ($now < $lockUntil) {
                $remainingMinutes = (int)$now->diff($lockUntil)->format('%i');
                return [
                    'locked' => true,
                    'minutes_remaining' => max(1, LOCKOUT_MINUTES - $remainingMinutes)
                ];
            } else {
                // Lockout expired, reset
                $reset = $conn->prepare("UPDATE users SET failed_login_attempts = 0, lockout_until = NULL WHERE user_id = ?");
                $reset->bind_param("i", $userId);
                $reset->execute();
                $reset->close();
                return ['locked' => false];
            }
        }

        return ['locked' => false];
    }

    // Increment user failed login attempts
    function incrementFailedAttempts($conn, $userId) {
        $stmt = $conn->prepare("SELECT failed_login_attempts FROM users WHERE user_id = ?");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $stmt->close();

        $newAttempts = (int)($row['failed_login_attempts'] ?? 0) + 1;

        if ($newAttempts >= MAX_LOGIN_ATTEMPTS) {
            $lockUntil = new DateTime();
            $lockUntil->add(new DateInterval('PT' . LOCKOUT_MINUTES . 'M'));

            $update = $conn->prepare(
                "UPDATE users SET failed_login_attempts = ?, lockout_until = ? WHERE user_id = ?"
            );
            $update->bind_param("isi", $newAttempts, $lockUntil->format('Y-m-d H:i:s'), $userId);
            $update->execute();
            $update->close();
        } else {
            $update = $conn->prepare(
                "UPDATE users SET failed_login_attempts = ? WHERE user_id = ?"
            );
            $update->bind_param("ii", $newAttempts, $userId);
            $update->execute();
            $update->close();
        }
    }

    // Reset user failed login attempts on successful login
    function resetUserFailedAttempts($conn, $userId) {
        $stmt = $conn->prepare("UPDATE users SET failed_login_attempts = 0, lockout_until = NULL WHERE user_id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $userId);
            $stmt->execute();
            $stmt->close();
        }
    }

    // Check session timeout
    function isSessionExpired() {
        if (!isset($_SESSION['last_activity'])) {
            return true;
        }

        $lastActivity = new DateTime($_SESSION['last_activity']);
        $now = new DateTime();
        $minutes = (int)$now->diff($lastActivity)->format('%i');

        return $minutes >= SESSION_TIMEOUT_MINUTES;
    }

    // Update session activity timestamp
    function updateSessionActivity() {
        $_SESSION['last_activity'] = date('Y-m-d H:i:s');
    }

    // CSRF token generation
    function generateCSRFToken() {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = generateToken();
        }
        return $_SESSION['csrf_token'];
    }

    // CSRF token validation
    function validateCSRFToken($token) {
        return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
    }

    // Send email (wrapper with error handling)
    function sendEmail($to, $subject, $body, $isHtml = true) {
        $headers = "MIME-Version: 1.0\r\n";
        $headers .= "Content-Type: text/" . ($isHtml ? "html" : "plain") . "; charset=UTF-8\r\n";
        $headers .= "From: STORA System <noreply@localhost>\r\n";

        return mail($to, $subject, $body, $headers);
    }

    // Sanitize input
    function sanitizeInput($input) {
        return trim(strip_tags($input));
    }
}
