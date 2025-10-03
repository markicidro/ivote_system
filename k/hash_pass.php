<?php
// hash_existing_passwords.php - Run this ONCE via browser (e.g., http://localhost/yourfolder/hash_existing_passwords.php)
// WARNING: This updates ALL users' passwords to hashed versions. Backup your DB first!

$servername = "localhost";
$username = "root";
$password = "";
$dbname = "ivote_db";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Fetch all users with plain-text passwords
$result = $conn->query("SELECT id, password FROM users WHERE password NOT REGEXP '^\$2[ayb]\$.*'"); // Only plain-text (not already hashed)
if (!$result) {
    die("Query failed: " . $conn->error);
}

$updated = 0;
$skipped = 0;

while ($row = $result->fetch_assoc()) {
    // Hash the plain-text password
    $hashedPassword = password_hash($row['password'], PASSWORD_DEFAULT);
    
    // Update the user
    $stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
    if (!$stmt) {
        die("Prepare failed: " . $conn->error);
    }
    $stmt->bind_param("si", $hashedPassword, $row['id']);
    if ($stmt->execute()) {
        $updated++;
    } else {
        $skipped++;
    }
    $stmt->close();
}

echo "<h2>Password Hashing Complete</h2>";
echo "<p><strong>Updated:</strong> $updated users (plain-text passwords hashed).</p>";
echo "<p><strong>Skipped:</strong> $skipped users (already hashed or errors).</p>";
echo "<p><strong>Next Steps:</strong> Delete this file after running. Update your login and user management code to use hashing (see below).</p>";

// Close connection
$conn->close();
?>
