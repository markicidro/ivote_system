<?php
session_start(); // Start session early for OTP storage

$servername = "localhost";
$username = "root"; // depende kung ano gamit mo
$password = "";     // default sa XAMPP ay walang password
$dbname = "ivote_db";

// Connect sa DB
$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    die(json_encode(["status" => "error", "message" => "Connection failed: " . $conn->connect_error]));
}

$email = trim($_POST['email'] ?? '');
$studentid = trim($_POST['studentid'] ?? '');
$password = $_POST['password'] ?? '';

// Validate inputs
if (empty($email) || empty($studentid) || empty($password)) {
    echo json_encode(["status" => "error", "message" => "All fields are required"]);
    exit;
}

// Query to find user by email OR student_id (no role input needed), with LIMIT 1
$sql = "SELECT id, email, student_id, password, role FROM users WHERE (email = ? OR student_id = ?) LIMIT 1";
$stmt = $conn->prepare($sql);
if (!$stmt) {
    echo json_encode(["status" => "error", "message" => "Prepare failed: " . $conn->error]);
    exit;
}
$stmt->bind_param("ss", $email, $studentid);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 1) {
    $user = $result->fetch_assoc();
    
    // DEBUG: Uncomment below to log fetched user (remove in production)
    // error_log("Fetched user: Email=" . $user['email'] . ", StudentID=" . $user['student_id'] . ", DB Password (first 10 chars)=" . substr($user['password'], 0, 10));
    
    // Verify password
    // Option 1: Plain text comparison (for your current DB setup - TEMPORARY!)
    if ($password === $user['password']) {
        // Success - generate OTP and store in session
        $otp = rand(100000, 999999);
        $_SESSION['otp'] = $otp;
        $_SESSION['email'] = $email;
        $_SESSION['user_id'] = $user['id']; // Optional: Store user ID for later use
        $_SESSION['role'] = $user['role'];  // Store role in session for dashboard access
        
        // Return success with OTP and role (for frontend redirection)
        echo json_encode([
            "status" => "success", 
            "otp" => $otp, 
            "role" => $user['role']  // e.g., 'voter', 'admin', 'candidate'
        ]);
    } 
    // Option 2: Hashed password verification (uncomment when DB is hashed)
    // else if (password_verify($password, $user['password'])) {
    //     // Same success code as above...
    // }
    else {
        // Password mismatch
        echo json_encode(["status" => "error", "message" => "Invalid password"]); // More specific for debugging
    }
} else {
    // No user found (or multiple, but LIMIT 1 prevents that)
    echo json_encode(["status" => "error", "message" => "User  not found. Check email or student ID."]); // More specific
}

$stmt->close();
$conn->close();
?>
