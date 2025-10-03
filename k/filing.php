<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: home.php'); // Redirect if not logged in or wrong role
    exit;
}

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

$servername = "localhost";
$username = "root";
$password = "";
$dbname = "ivote_db";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$message = ''; // Initialize message variable (add this if not present)

// ------------------- USER MANAGEMENT -------------------
// (Your existing user management code remains unchanged)
// ...

// ------------------- FILING MANAGEMENT -------------------
// (Your existing filing management code remains unchanged)
// ...

// ------------------- FETCH FILINGS -------------------
// (Your existing filings fetch remains unchanged)
// ...

// ------------------- VOTING SCHEDULE MANAGEMENT -------------------
// (Your existing voting schedule code remains unchanged)
// ...

// ------------------- VOTER FILING INSERT (EXAMPLE) -------------------
// (Your existing filing insert code remains unchanged)
// ...

// ------------------- FETCH VOTERS WITH VOTE STATUS -------------------
// (Your existing voters fetch remains unchanged)
$voters = [];
$sql = "SELECT u.id, u.email, u.student_id, u.role, v.voted_at 
        FROM users u 
        LEFT JOIN votes v ON u.id = v.user_id 
        WHERE u.role = 'voter' 
        ORDER BY u.student_id ASC";
$result = $conn->query($sql);
if ($result) {
    $voters = $result->fetch_all(MYSQLI_ASSOC);
    $result->free();
} else {
    die("Voters query failed: " . $conn->error);
}

// ------------------- DASHBOARD STATISTICS -------------------
// New: Fetch dynamic dashboard data
$totalVoters = 0;
$votersResult = $conn->query("SELECT COUNT(*) as count FROM users WHERE role = 'voter'");
if ($votersResult) {
    $totalVoters = $votersResult->fetch_assoc()['count'];
    $votersResult->free();
}

$totalCandidates = 0;
$candidatesMainResult = $conn->query("SELECT COUNT(*) as count FROM main_org_candidates");
$candidatesSubResult = $conn->query("SELECT COUNT(*) as count FROM sub_org_candidates");
if ($candidatesMainResult && $candidatesSubResult) {
    $totalCandidates = $candidatesMainResult->fetch_assoc()['count'] + $candidatesSubResult->fetch_assoc()['count'];
    $candidatesMainResult->free();
    $candidatesSubResult->free();
}

$studentsVoted = 0;
$votesResult = $conn->query("SELECT COUNT(*) as count FROM votes");
if ($votesResult) {
    $studentsVoted = $votesResult->fetch_assoc()['count'];
    $votesResult->free();
}
?>
// ------------------- USER MANAGEMENT -------------------

// Add User
if (isset($_POST['addUser  '])) {  // Note: Fix the space in key if needed: isset($_POST['addUser '])
    $email = trim($_POST['email']);
    $student_id = trim($_POST['student_id']);
    $plainPassword = trim($_POST['password']);  // Get plain text
    $hashedPassword = password_hash($plainPassword, PASSWORD_DEFAULT);  // Hash it
    $role = $_POST['role'];

    // Check for duplicates (optional: prevent duplicate email/student_id)
    $checkStmt = $conn->prepare("SELECT id FROM users WHERE email = ? OR student_id = ?");
    $checkStmt->bind_param("ss", $email, $student_id);
    $checkStmt->execute();
    if ($checkStmt->get_result()->num_rows > 0) {
        $message = "Error: Email or Student ID already exists.";
    } else {
        $stmt = $conn->prepare("INSERT INTO users (email, student_id, password, role) VALUES (?, ?, ?, ?)");
        if (!$stmt) {
            die("Prepare failed: " . $conn->error);
        }
        $stmt->bind_param("ssss", $email, $student_id, $hashedPassword, $role);  // Use hashed password
        if ($stmt->execute()) {
            $message = "User  added successfully!";
        } else {
            $message = "Error: " . $stmt->error;
        }
        $stmt->close();
    }
    $checkStmt->close();
}

// Edit User
if (isset($_POST['editUser  '])) {  // Note: Fix the space in key if needed
    $id = intval($_POST['id']);
    $email = trim($_POST['email']);
    $student_id = trim($_POST['student_id']);
    $plainPassword = trim($_POST['password']);  // Get plain text
    $hashedPassword = password_hash($plainPassword, PASSWORD_DEFAULT);  // Hash it (always re-hash on edit)
    $role = $_POST['role'];

    // Check for duplicates (exclude current user)
    $checkStmt = $conn->prepare("SELECT id FROM users WHERE (email = ? OR student_id = ?) AND id != ?");
    $checkStmt->bind_param("ssi", $email, $student_id, $id);
    $checkStmt->execute();
    if ($checkStmt->get_result()->num_rows > 0) {
        $message = "Error: Email or Student ID already exists for another user.";
    } else {
        $stmt = $conn->prepare("UPDATE users SET email=?, student_id=?, password=?, role=? WHERE id=?");
        if (!$stmt) {
            die("Prepare failed: " . $conn->error);
        }
        $stmt->bind_param("ssssi", $email, $student_id, $hashedPassword, $role, $id);  // Use hashed password
        if ($stmt->execute()) {
            $message = "User  updated successfully!";
        } else {
            $message = "Error: " . $stmt->error;
        }
        $stmt->close();
    }
    $checkStmt->close();
}

// Delete User (unchanged)
if (isset($_POST['deleteUser  '])) {
    $id = intval($_POST['id']);
    $stmt = $conn->prepare("DELETE FROM users WHERE id=?");
    if (!$stmt) {
        die("Prepare failed: " . $conn->error);
    }
    $stmt->bind_param("i", $id);
    if ($stmt->execute()) {
        $message = "User  deleted successfully!";
    } else {
        $message = "Error: " . $stmt->error;
    }
    $stmt->close();
}
?>

