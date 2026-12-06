<?php

require_once "../config/db.php";

$sql = "SELECT
            u.user_id AS id,
            u.full_name,
            u.email,
            r.role_name AS role,
            u.created_at
        FROM users u
        INNER JOIN roles r ON u.role_id = r.role_id";

$result = $conn->query($sql);

?>

<h1>Registered Users</h1>

<table border="1" cellpadding="10">

<tr>
    <th>ID</th>
    <th>Name</th>
    <th>Email</th>
    <th>Role</th>
    <th>Created At</th>
</tr>

<?php while ($row = $result->fetch_assoc()) { ?>

<tr>
    <td><?= htmlspecialchars($row['id']) ?></td>
    <td><?= htmlspecialchars($row['full_name']) ?></td>
    <td><?= htmlspecialchars($row['email']) ?></td>
    <td><?= htmlspecialchars($row['role']) ?></td>
    <td><?= htmlspecialchars($row['created_at']) ?></td>
</tr>

<?php } ?>

</table>