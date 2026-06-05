<?php
// Run once in the browser to create/update the admin user (password "1234"). Delete this file afterward.
require_once 'includes/db.php';

$adminPassword = '1234';
$hash = password_hash($adminPassword, PASSWORD_BCRYPT, ['cost' => 12]);

$db = getDB();

$stmt = $db->prepare("
    INSERT INTO users (username, email, password, role)
    VALUES ('admin', 'admin@detailhub.co.za', :hash, 'admin')
    ON DUPLICATE KEY UPDATE password = :hash2
");
$stmt->execute([':hash' => $hash, ':hash2' => $hash]);

echo "<h2 style='font-family:monospace; padding:40px;'>
    ✅ Admin account created/updated.<br><br>
    Username: <strong>admin</strong><br>
    Password: <strong>1234</strong><br><br>
    <span style='color:red;'>⚠ DELETE this file (setup.php) now for security.</span><br><br>
    <a href='index.php'>→ Go to login</a>
</h2>";
?>