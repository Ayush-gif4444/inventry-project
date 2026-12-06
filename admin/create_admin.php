<?php

require_once "../config/db.php";

$name = "System Administrator";
$email = "admin@unistock.com";
$password = password_hash("Admin@123", PASSWORD_DEFAULT);

// Look up the admin role_id
$roleQuery = $conn->prepare("SELECT role_id FROM roles WHERE role_name = 'admin' LIMIT 1");
$roleQuery->execute();
$roleResult = $roleQuery->get_result();

if ($roleResult->num_rows === 0) {
    die("Admin role not found in database.");
}

$role = $roleResult->fetch_assoc();
$roleId = $role['role_id'];

$stmt = $conn->prepare(
    "INSERT INTO users (full_name, email, password, role_id, status)
     VALUES (?, ?, ?, ?, 'active')"
);

$stmt->bind_param("sssi", $name, $email, $password, $roleId);

if ($stmt->execute()) {
    echo "Admin account created successfully!";
} else {
    echo "Error: " . $stmt->error;
}

$stmt->close();
$conn->close();

?>