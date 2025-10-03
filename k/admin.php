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

// ------------------- USER MANAGEMENT -------------------

// Add User
if (isset($_POST['addUser '])) {
    $email = $_POST['email'];
    $student_id = $_POST['student_id'];
    $password = $_POST['password'];
    $role = $_POST['role'];

    $stmt = $conn->prepare("INSERT INTO users (email, student_id, password, role) VALUES (?, ?, ?, ?)");
    if (!$stmt) {
        die("Prepare failed: " . $conn->error);
    }
    $stmt->bind_param("ssss", $email, $student_id, $password, $role);
    if (!$stmt->execute()) {
        die("Execute failed: " . $stmt->error);
    }
    $stmt->close();
}

// Edit User
if (isset($_POST['editUser '])) {
    $id = $_POST['id'];
    $email = $_POST['email'];
    $student_id = $_POST['student_id'];
    $password = $_POST['password'];
    $role = $_POST['role'];

    $stmt = $conn->prepare("UPDATE users SET email=?, student_id=?, password=?, role=? WHERE id=?");
    if (!$stmt) {
        die("Prepare failed: " . $conn->error);
    }
    $stmt->bind_param("ssssi", $email, $student_id, $password, $role, $id);
    if (!$stmt->execute()) {
        die("Execute failed: " . $stmt->error);
    }
    $stmt->close();
}

// Delete User
if (isset($_POST['deleteUser '])) {
    $id = $_POST['id'];
    $stmt = $conn->prepare("DELETE FROM users WHERE id=?");
    if (!$stmt) {
        die("Prepare failed: " . $conn->error);
    }
    $stmt->bind_param("i", $id);
    if (!$stmt->execute()) {
        die("Execute failed: " . $stmt->error);
    }
    $stmt->close();
}

// ------------------- FILING MANAGEMENT -------------------

// Accept / Reject filing
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'], $_POST['filing_id'], $_POST['type'])) {
    $action = $_POST['action'];
    $filing_id = intval($_POST['filing_id']);
    $type = $_POST['type'];
    $comment = $_POST['comment'] ?? '';

    if (in_array($action, ['accept', 'reject']) && in_array($type, ['main', 'sub'])) {
        $status = $action === 'accept' ? 'Accepted' : 'Rejected';
        if ($type === 'main') {
            $stmt = $conn->prepare("UPDATE main_org_candidates SET status=?, comment=? WHERE id=?");
        } else {
            $stmt = $conn->prepare("UPDATE sub_org_candidates SET status=?, comment=? WHERE id=?");
        }
        if (!$stmt) {
            die("Prepare failed: " . $conn->error);
        }
        $stmt->bind_param("ssi", $status, $comment, $filing_id);
        if (!$stmt->execute()) {
            die("Execute failed: " . $stmt->error);
        }
        $stmt->close();
        $message = "Filing #$filing_id has been $status.";
    }
}

// ------------------- FETCH FILINGS -------------------

$mainFilings = [];
$result = $conn->query("SELECT * FROM main_org_candidates ORDER BY filing_date DESC");
if (!$result) {
    die("Main filings query failed: " . $conn->error);
}
$mainFilings = $result->fetch_all(MYSQLI_ASSOC);
$result->free();

$subFilings = [];
$result = $conn->query("SELECT * FROM sub_org_candidates ORDER BY filing_date DESC");
if (!$result) {
    die("Sub filings query failed: " . $conn->error);
}
$subFilings = $result->fetch_all(MYSQLI_ASSOC);
$result->free();

// ------------------- VOTING SCHEDULE MANAGEMENT -------------------

// Handle voting schedule actions
if (isset($_POST['updateVotingSchedule'])) {
    $voting_status = $_POST['voting_status'];
    $start_date = $_POST['start_date'] ?? null;
    $end_date = $_POST['end_date'] ?? null;
    $description = $_POST['description'] ?? '';

    // Check if schedule exists
    $checkStmt = $conn->query("SELECT id FROM voting_schedule LIMIT 1");
    
    if ($checkStmt->num_rows > 0) {
        // Update existing schedule
        $stmt = $conn->prepare("UPDATE voting_schedule SET status=?, start_date=?, end_date=?, description=?, updated_at=NOW() WHERE id=(SELECT id FROM (SELECT id FROM voting_schedule LIMIT 1) as temp)");
        if (!$stmt) {
            die("Prepare failed: " . $conn->error);
        }
        $stmt->bind_param("ssss", $voting_status, $start_date, $end_date, $description);
    } else {
        // Insert new schedule
        $stmt = $conn->prepare("INSERT INTO voting_schedule (status, start_date, end_date, description, created_at, updated_at) VALUES (?, ?, ?, ?, NOW(), NOW())");
        if (!$stmt) {
            die("Prepare failed: " . $conn->error);
        }
        $stmt->bind_param("ssss", $voting_status, $start_date, $end_date, $description);
    }
    
    if (!$stmt->execute()) {
        die("Execute failed: " . $stmt->error);
    }
    $stmt->close();
    $message = "Voting schedule updated successfully!";
}

// Fetch current voting schedule
$votingSchedule = null;
$result = $conn->query("SELECT * FROM voting_schedule ORDER BY updated_at DESC LIMIT 1");
if ($result && $result->num_rows > 0) {
    $votingSchedule = $result->fetch_assoc();
}

// Function to check if voting is currently active
function isVotingActive($schedule) {
    if (!$schedule || $schedule['status'] !== 'open') {
        return false;
    }
    
    $now = new DateTime();
    $startDate = new DateTime($schedule['start_date']);
    $endDate = new DateTime($schedule['end_date']);
    
    return ($now >= $startDate && $now <= $endDate);
}

// ------------------- VOTER FILING INSERT (EXAMPLE) -------------------

// Helper function to safely upload files
function uploadFile($fileInputName, $targetDir) {
    if (!isset($_FILES[$fileInputName]) || $_FILES[$fileInputName]['error'] !== UPLOAD_ERR_OK) {
        return ''; // No file uploaded or error
    }
    $filename = basename($_FILES[$fileInputName]['name']);
    $targetPath = $targetDir . $filename;

    // Create directory if not exists
    if (!is_dir($targetDir)) {
        if (!mkdir($targetDir, 0755, true)) {
            die("Failed to create directory: $targetDir");
        }
    }

    if (!move_uploaded_file($_FILES[$fileInputName]['tmp_name'], $targetPath)) {
        die("Failed to upload file: $filename");
    }
    return $filename;
}

// Example for voter submitting main org filing
if (isset($_POST['submitMainFiling'])) {
    $last_name = $_POST['last_name'];
    $first_name = $_POST['first_name'];
    $middle_name = $_POST['middle_name'];
    $main_org = $_POST['main_org'];
    $position = $_POST['position'];

    // Handle file uploads safely
    $uploadsDir = "uploads/";
    $profile_pic = uploadFile('profile_pic', $uploadsDir . "profile_pics/");
    $form1 = uploadFile('comelec_form_1', $uploadsDir . "comelec_forms/");
    $recommendation = uploadFile('recommendation_letter', $uploadsDir . "recommendations/");
    $prospectus = uploadFile('prospectus', $uploadsDir . "prospectus/");
    $clearance = uploadFile('clearance', $uploadsDir . "clearances/");
    $coe = uploadFile('coe', $uploadsDir . "coe/");

    $stmt = $conn->prepare("INSERT INTO main_org_candidates 
        (last_name, first_name, middle_name, main_org, position, profile_pic, comelec_form_1, recommendation_letter, prospectus, clearance, coe, status, filing_date)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Pending', NOW())");
    if (!$stmt) {
        die("Prepare failed: " . $conn->error);
    }
    $stmt->bind_param("sssssssssss", $last_name, $first_name, $middle_name, $main_org, $position, $profile_pic, $form1, $recommendation, $prospectus, $clearance, $coe);
    if (!$stmt->execute()) {
        die("Execute failed: " . $stmt->error);
    }
    $stmt->close();
}

// Example for voter submitting sub org filing
if (isset($_POST['submitSubFiling'])) {
    $last_name = $_POST['last_name'];
    $first_name = $_POST['first_name'];
    $middle_name = $_POST['middle_name'];
    $sub_org = $_POST['sub_org'];
    $year = $_POST['year'];
    $block_address = $_POST['block_address'];

    $stmt = $conn->prepare("INSERT INTO sub_org_candidates 
        (last_name, first_name, middle_name, sub_org, year, block_address, status, filing_date)
        VALUES (?, ?, ?, ?, ?, ?, 'Pending', NOW())");
    if (!$stmt) {
        die("Prepare failed: " . $conn->error);
    }
    $stmt->bind_param("ssssss", $last_name, $first_name, $middle_name, $sub_org, $year, $block_address);
    if (!$stmt->execute()) {
        die("Execute failed: " . $stmt->error);
    }
    $stmt->close();
}
// ------------------- FETCH VOTERS WITH VOTE STATUS -------------------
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


<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title> CATSU iVote</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        /* Existing styles */
        .modal { display: none; position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.6);}
        .modal-content { background: #fff; margin: 10% auto; padding: 20px; width: 400px; border-radius: 10px;}
        .modal-content input, .modal-content select { width: 100%; padding: 8px; margin: 5px 0;}
        .close { float: right; cursor: pointer; font-size: 20px;}
        .btn, .action-btn { padding: 8px 16px; border: none; border-radius: 6px; cursor: pointer; font-weight: bold; transition: all 0.2s ease-in-out;}
        .btn { background-color: #4f46e5; color: #fff;}
        .btn:hover { background-color: #3730a3;}
        .action-btn.edit { background-color: #10b981; color: #fff;}
        .action-btn.edit:hover { background-color: #047857;}
        .action-btn.delete { background-color: #ef4444; color: #fff;}
        .action-btn.delete:hover { background-color: #b91c1c;}
        table button { margin-right: 5px;}
        #userManagementSection table, #filingSection table { font-size: 0.85rem; width: 100%; border-collapse: collapse; margin-bottom: 20px; background: white; box-shadow: 0 2px 8px rgba(0,0,0,0.1); border-radius: 8px; overflow: hidden;}
        #userManagementSection table th, #userManagementSection table td,
        #filingSection table th, #filingSection table td { padding: 8px 10px; border-bottom: 1px solid #e5e7eb; text-align: left;}
        #filingSection th { background-color: #4f46e5; color: white; font-weight: 600;}
        .status { font-weight: 700; padding: 5px 10px; border-radius: 12px; color: white; display: inline-block;}
        .status.Pending { background-color: #fbbf24;}
        .status.Accepted { background-color: #22c55e;}
        .status.Rejected { background-color: #ef4444;}
        .message { margin-bottom: 20px; padding: 12px 20px; background-color: #d1fae5; border: 1px solid #22c55e; color: #166534; border-radius: 8px; font-weight: 600;}
        button.accept { background-color: #22c55e; color: white;}
        button.accept:hover { background-color: #16a34a;}
        button.reject { background-color: #ef4444; color: white;}
        button.reject:hover { background-color: #dc2626;}
        a.file-link { color: #2563eb; text-decoration: none;}
        a.file-link:hover { text-decoration: underline;}
        
        /* Filing Preview Modal Styling */
        #previewModal .modal-content {
            max-width: 700px;
            width: 90%;
            background: #f9fafb;
            border-radius: 12px;
            padding: 25px;
            box-shadow: 0 10px 25px rgba(0,0,0,0.2);
            font-family: Arial, sans-serif;
        }

        #previewModal h3 {
            margin-bottom: 15px;
            font-size: 1.4rem;
            font-weight: bold;
            color: #111827;
            border-bottom: 2px solid #e5e7eb;
            padding-bottom: 8px;
        }

        #previewContent p {
            margin: 8px 0;
            font-size: 0.95rem;
            color: #374151;
        }

        #previewContent strong {
            color: #111827;
        }

        #previewContent ul {
            list-style: none;
            padding: 0;
            margin-top: 10px;
        }

        #previewContent ul li {
            margin: 6px 0;
        }

        #previewContent a {
            background: #e0e7ff;
            color: #3730a3;
            padding: 6px 10px;
            border-radius: 6px;
            font-size: 0.9rem;
            text-decoration: none;
            font-weight: 600;
            transition: 0.2s;
        }

        #previewContent a:hover {
            background: #3730a3;
            color: #fff;
        }

        /* Comment section styling */
        #previewModal textarea {
            width: 100%;
            min-height: 80px;
            padding: 10px;
            border: 1px solid #d1d5db;
            border-radius: 6px;
            resize: vertical;
            font-family: inherit;
            margin-top: 10px;
        }

        #previewModal label {
            font-weight: bold;
            color: #111827;
            display: block;
            margin-top: 15px;
        }

        /* Action buttons */
        #previewForm {
            display: flex;
            justify-content: flex-end;
            gap: 15px;
            margin-top: 20px;
        }

        #previewForm button {
            padding: 10px 20px;
            border-radius: 8px;
            border: none;
            font-weight: bold;
            cursor: pointer;
            font-size: 0.95rem;
            transition: transform 0.2s ease, background-color 0.2s ease;
        }

        #previewForm button.accept {
            background-color: #22c55e;
            color: #fff;
        }

        #previewForm button.accept:hover {
            background-color: #16a34a;
            transform: scale(1.05);
        }

        #previewForm button.reject {
            background-color: #ef4444;
            color: #fff;
        }

        #previewForm button.reject:hover {
            background-color: #dc2626;
            transform: scale(1.05);
        }

        /* Image Preview Modal */
        #imageModal .modal-content {
            max-width: 600px;
            width: 90%;
            text-align: center;
            background: #fff;
            padding: 15px;
            border-radius: 12px;
            position: relative;
        }

        #imageModal img {
            max-width: 100%;
            max-height: 400px;
            border-radius: 10px;
            object-fit: contain;
        }

        #imageModal .close {
            position: absolute;
            top: 8px;
            right: 12px;
            font-size: 22px;
            font-weight: bold;
            color: #333;
            cursor: pointer;
            transition: color 0.2s ease;
        }

        #imageModal .close:hover {
            color: red;
        }

        /* Voting Schedule Management Styles */
        .voting-status-card {
            background: #f8fafc;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 30px;
        }

        .voting-status-card h3 {
            color: #1e293b;
            margin-bottom: 15px;
            font-size: 1.2rem;
        }

        .status-info p {
            margin: 8px 0;
            font-size: 0.95rem;
            color: #475569;
        }

        .voting-status {
            padding: 4px 12px;
            border-radius: 20px;
            font-weight: bold;
            font-size: 0.9rem;
        }

        .voting-status.open {
            background-color: #22c55e;
            color: white;
        }

        .voting-status.closed {
            background-color: #ef4444;
            color: white;
        }

        .active-indicator {
            background-color: #10b981;
            color: white;
            padding: 3px 8px;
            border-radius: 12px;
            font-size: 0.85rem;
            font-weight: bold;
        }

        .inactive-indicator {
            background-color: #f59e0b;
            color: white;
            padding: 3px 8px;
            border-radius: 12px;
            font-size: 0.85rem;
            font-weight: bold;
        }

        .no-schedule {
            color: #6b7280;
            font-style: italic;
            text-align: center;
            padding: 20px;
        }

        .schedule-form-container {
            background: white;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            padding: 25px;
            margin-bottom: 30px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }

        .schedule-form-container h3 {
            color: #1f2937;
            margin-bottom: 20px;
            font-size: 1.2rem;
            border-bottom: 2px solid #e5e7eb;
            padding-bottom: 10px;
        }

        .form-row {
            display: flex;
            gap: 20px;
            margin-bottom: 20px;
        }

        .form-group {
            flex: 1;
        }

        .form-group.full-width {
            flex: none;
            width: 100%;
        }

        .form-group label {
            display: block;
            margin-bottom: 5px;
            color: #374151;
            font-weight: 600;
        }

        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 10px;
            border: 1px solid #d1d5db;
            border-radius: 6px;
            font-size: 0.95rem;
            transition: border-color 0.2s ease;
        }

        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: #4f46e5;
            box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.1);
        }

        .form-actions {
            display: flex;
            gap: 15px;
            justify-content: flex-start;
            margin-top: 25px;
        }

        .update-btn {
            background-color: #4f46e5;
            color: white;
            padding: 12px 24px;
            border: none;
            border-radius: 8px;
            font-weight: bold;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .update-btn:hover {
            background-color: #3730a3;
            transform: translateY(-1px);
        }

        .emergency-close {
            background-color: #dc2626;
            color: white;
        }

        .emergency-close:hover {
            background-color: #b91c1c;
        }

        .quick-actions {
            background: #fef3c7;
            border: 1px solid #fbbf24;
            border-radius: 12px;
            padding: 20px;
        }

        .quick-actions h3 {
            color: #92400e;
            margin-bottom: 15px;
            font-size: 1.1rem;
        }

        .action-buttons {
            display: flex;
            gap: 15px;
            flex-wrap: wrap;
        }

        .quick-open {
            background-color: #059669;
            color: white;
        }

        .quick-open:hover {
            background-color: #047857;
        }

        .quick-close {
            background-color: #dc2626;
            color: white;
        }

        .quick-close:hover {
            background-color: #b91c1c;
        }

        @media (max-width: 768px) {
            .form-row {
                flex-direction: column;
                gap: 15px;
            }
            
            .action-buttons {
                flex-direction: column;
            }
            
            .form-actions {
                flex-direction: column;
            }
        }
        /* Voters Section Specific Styles */
#votersSection .recentOrders {
    background: white;
    border-radius: 12px;
    padding: 20px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
}

#votersSection h2 {
    color: #1f2937;
    margin-bottom: 15px;
}

#votersSection table tbody tr:hover {
    background-color: #f9fafb;
    transition: background-color 0.2s ease;
}

.vote-status {
    font-weight: 700;
    padding: 5px 10px;
    border-radius: 12px;
    color: white;
    display: inline-block;
    font-size: 0.85rem;
}

.vote-status.voted {
    background-color: #22c55e;
}

.vote-status.not-voted {
    background-color: #ef4444;
}

/* Message Styles (if not already present) */
.message {
    margin-bottom: 20px;
    padding: 12px 20px;
    border-radius: 8px;
    font-weight: 600;
}

.message {
    background-color: #d1fae5;
    border: 1px solid #22c55e;
    color: #166534;
}

.error-message {
    background-color: #fee2e2;
    border: 1px solid #ef4444;
    color: #991b1b;
}

/* Responsive for mobile */
@media (max-width: 768px) {
    #votersSection table {
        font-size: 0.75rem;
    }
    #votersSection table th,
    #votersSection table td {
        padding: 6px 4px;
    }
}

    </style>
</head>

<body>
    <div class="container">
        <div class="navigation">
            <ul>
                <li><a href="#"><span class="icon"><img src="catsu.png" alt="CATSU-ivote Logo" style="width:24px; height:24px;"></span><span class="title">CATSU-ivote</span></a></li>
                <li><a href="#" id="dashboardBtn"><span class="icon"><ion-icon name="home-outline"></ion-icon></span><span class="title">Dashboard</span></a></li>
                <li><a href="#" id="userMgmtBtn"><span class="icon"><ion-icon name="people-outline"></ion-icon></span><span class="title">Users Managements</span></a></li>
                <li><a href="#" id="filingBtn"><span class="icon"><ion-icon name="file-tray-full-outline"></ion-icon></span><span class="title">Filing Management</span></a></li>
                <li><a href="#" id="votersBtn"><span class="icon"><ion-icon name="person-outline"></ion-icon></span><span class="title">Voters</span></a></li>
                <li><a href="#" id="votingScheduleBtn"><span class="icon"><ion-icon name="calendar-outline"></ion-icon></span><span class="title">Schedule Voting Time</span></a></li>
                <li><a href="#"><span class="icon"><ion-icon name="document-text-outline"></ion-icon></span><span class="title">Reporting Module</span></a></li>
                <li><a href="home.php"><span class="icon"><ion-icon name="log-out-outline"></ion-icon></span><span class="title">Log Out</span></a></li>
            </ul>
        </div>

        <div class="main">
            <div class="topbar">
                <div class="toggle"><ion-icon name="menu-outline"></ion-icon></div>
                <div class="search"><label><input type="text" placeholder="Search here"><ion-icon name="search-outline"></ion-icon></label></div>
                <div class="user"><img src="catsu.png" alt="User Profile"></div>
            </div>

            <div id="dashboardSection">
    <div class="cardBox">
        <div class="card">
            <div>
                <div class="numbers"><?= number_format($totalVoters) ?></div>
                <div class="cardName">Total registered voters</div>
            </div>
            <div class="iconBx"><ion-icon name="people-outline"></ion-icon></div>
        </div>
        <div class="card">
            <div>
                <div class="numbers"><?= number_format($totalCandidates) ?></div>
                <div class="cardName">Total of candidates</div>
            </div>
            <div class="iconBx"><ion-icon name="people-outline"></ion-icon></div>
        </div>
        <div class="card">
            <div>
                <div class="numbers"><?= number_format($studentsVoted) ?></div>
                <div class="cardName">Students who voted</div>
            </div>
            <div class="iconBx"><ion-icon name="people-outline"></ion-icon></div>
        </div>
    </div>
</div>


            <!-- Users Management Section -->
            <div class="details" id="userManagementSection" style="display:none;">
                <div class="recentOrders">
                    <div class="cardHeader">
                        <h2>Users Management</h2>
                        <button class="btn" onclick="openModal('addModal')">Add User</button>
                    </div>
                    <table>
                        <thead><tr><td>ID</td><td>Email</td><td>Student ID</td><td>Password</td><td>Role</td><td>Action</td></tr></thead>
                        <tbody>
                            <?php
                            $sql = "SELECT * FROM users";
                            $result = $conn->query($sql);
                            if ($result->num_rows > 0) {
                                while ($row = $result->fetch_assoc()) {
                                    echo "<tr>
                                            <td>{$row['id']}</td>
                                            <td>{$row['email']}</td>
                                            <td>{$row['student_id']}</td>
                                            <td>{$row['password']}</td>
                                            <td>{$row['role']}</td>
                                            <td>
                                                <button class='action-btn edit' onclick=\"editUser({$row['id']}, '{$row['email']}', '{$row['student_id']}', '{$row['password']}', '{$row['role']}')\">Edit</button>
                                                <form method='POST' style='display:inline;' onsubmit=\"return confirm('Are you sure you want to delete this user?');\">
                                                    <input type='hidden' name='id' value='{$row['id']}'/>
                                                    <button class='action-btn delete' type='submit' name='deleteUser'>Delete</button>
                                                </form>
                                            </td>
                                          </tr>";
                                }
                            } else {
                                echo "<tr><td colspan='6'>No users found</td></tr>";
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Filing Management Section -->
            <div class="details" id="filingSection" style="display:none;">
                <div class="recentOrders">
                    <div class="cardHeader"><h2>Filing Management</h2></div>

                    <?php if (!empty($message)): ?>
                        <div class="message"><?= htmlspecialchars($message) ?></div>
                    <?php endif; ?>

                    <!-- Main Organization Filings -->
                    <h3>Main Organization Filings</h3>
                    <?php if (count($mainFilings) === 0): ?>
                        <p>No filings found.</p>
                    <?php else: ?>
                        <table>
                            <thead>
                                <tr>
                                    <th>ID</th><th>Name</th><th>Organization</th>
                                    <th>Position</th><th>Status</th><th>Preview</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($mainFilings as $filing): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($filing['id'] ?? '') ?></td>
                                        <td><?= htmlspecialchars(($filing['last_name'] ?? '') . ', ' . ($filing['first_name'] ?? '') . ' ' . ($filing['middle_name'] ?? '')) ?></td>
                                        <td><?= htmlspecialchars($filing['main_org'] ?? '') ?></td>
                                        <td><?= htmlspecialchars($filing['position'] ?? '') ?></td>
                                        <td><span class="status <?= htmlspecialchars($filing['status'] ?? '') ?>"><?= htmlspecialchars($filing['status'] ?? '') ?></span></td>
                                        <td>
                                            <button class="btn" 
                                                onclick="openPreviewModal(
                                                    '<?= $filing['id'] ?? '' ?>',
                                                    '<?= htmlspecialchars(($filing['last_name'] ?? '') . ', ' . ($filing['first_name'] ?? '') . ' ' . ($filing['middle_name'] ?? '')) ?>',
                                                    '<?= htmlspecialchars($filing['main_org'] ?? '') ?>',
                                                    '<?= htmlspecialchars($filing['position'] ?? '') ?>',
                                                    '<?= htmlspecialchars($filing['status'] ?? '') ?>',
                                                    '<?= addslashes($filing['profile_pic'] ?? '') ?>',
                                                    '<?= addslashes($filing['comelec_form_1'] ?? '') ?>',
                                                    '<?= addslashes($filing['recommendation_letter'] ?? '') ?>',
                                                    '<?= addslashes($filing['prospectus'] ?? '') ?>',
                                                    '<?= addslashes($filing['clearance'] ?? '') ?>',
                                                    '<?= addslashes($filing['coe'] ?? '') ?>',
                                                    'main',
                                                    '<?= addslashes($filing['comment'] ?? '') ?>'
                                                )">Preview</button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>

                    <!-- Sub Organization Filings -->
                    <h3>Sub Organization Filings</h3>
                    <?php if (count($subFilings) === 0): ?>
                        <p>No filings found.</p>
                    <?php else: ?>
                        <table>
                            <thead>
                                <tr>
                                    <th>ID</th><th>Name</th><th>Sub Organization</th>
                                    <th>Year</th><th>Status</th><th>Preview</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($subFilings as $filing): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($filing['id'] ?? '') ?></td>
                                        <td><?= htmlspecialchars(($filing['last_name'] ?? '') . ', ' . ($filing['first_name'] ?? '') . ' ' . ($filing['middle_name'] ?? '')) ?></td>
                                        <td><?= htmlspecialchars($filing['sub_org'] ?? '') ?></td>
                                        <td><?= htmlspecialchars($filing['year'] ?? '') ?></td>
                                        <td><span class="status <?= htmlspecialchars($filing['status'] ?? '') ?>"><?= htmlspecialchars($filing['status'] ?? '') ?></span></td>
                                        <td>
                                           <button class="btn" 
                                                onclick="openPreviewModal(
                                                    '<?= $filing['id'] ?? '' ?>',
                                                    '<?= htmlspecialchars(($filing['last_name'] ?? '') . ', ' . ($filing['first_name'] ?? '') . ' ' . ($filing['middle_name'] ?? '')) ?>',
                                                    '<?= htmlspecialchars($filing['sub_org'] ?? '') ?>',
                                                    '<?= htmlspecialchars($filing['year'] ?? '') ?>',
                                                    '<?= htmlspecialchars($filing['status'] ?? '') ?>',
                                                    '', '', '', '', '', '',
                                                    'sub',
                                                    '<?= htmlspecialchars($filing['block_address'] ?? '') ?>',
                                                    '<?= addslashes($filing['comment'] ?? '') ?>'
                                                )">Preview</button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>

                </div>
            </div>
            <!-- Voters Section -->
<div class="details" id="votersSection" style="display:none;">
    <div class="recentOrders">
        <div class="cardHeader">
            <h2>Voters Management</h2>
            <!-- Optional: Add a button for actions like "Refresh" or "Export" -->
            <button class="btn" onclick="location.reload()">Refresh</button>
        </div>
        
        <?php if (!empty($message)): ?>
            <div class="message <?= strpos($message, 'Error') !== false ? 'error-message' : '' ?>">
                <?= htmlspecialchars($message) ?>
            </div>
        <?php endif; ?>

        <?php if (count($voters) === 0): ?>
            <p style="text-align: center; color: #6b7280; font-style: italic; padding: 20px;">No voters found.</p>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Student ID</th>
                        <th>Email</th>
                        <th>Vote Status</th>
                        <th>Actions</th> <!-- Optional: For future actions like reset vote -->
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($voters as $voter): ?>
                        <?php 
                            $voteStatus = !empty($voter['voted_at']) ? 'Voted' : 'Not Voted';
                            $statusClass = !empty($voter['voted_at']) ? 'voted' : 'not-voted';
                            $votedAt = !empty($voter['voted_at']) ? date('M j, Y g:i A', strtotime($voter['voted_at'])) : 'N/A';
                        ?>
                        <tr>
                            <td><?= htmlspecialchars($voter['id']) ?></td>
                            <td><?= htmlspecialchars($voter['student_id']) ?></td>
                            <td><?= htmlspecialchars($voter['email']) ?></td>
                            <td>
                                <span class="vote-status <?= $statusClass ?>">
                                    <?= $voteStatus ?>
                                </span>
                                <?php if ($voteStatus === 'Voted'): ?>
                                    <br><small style="color: #6b7280;">Voted on: <?= $votedAt ?></small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <!-- Optional: Add edit/delete buttons similar to users section -->
                                <?php if ($voteStatus === 'Voted'): ?>
                                    <button class="action-btn" style="background-color: #f59e0b; color: white; padding: 4px 8px; font-size: 0.8rem;" 
                                            onclick="alert('Reset vote functionality can be added here.')">
                                        Reset Vote
                                    </button>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            
            <!-- Optional: Summary Stats -->
            <div style="margin-top: 20px; padding: 15px; background: #f8fafc; border-radius: 8px; border-left: 4px solid #4f46e5;">
                <strong>Total Voters:</strong> <?= count($voters) ?><br>
                <strong>Voted:</strong> <?= count(array_filter($voters, function($v) { return !empty($v['voted_at']); })) ?><br>
                <strong>Not Voted:</strong> <?= count($voters) - count(array_filter($voters, function($v) { return !empty($v['voted_at']); })) ?>
            </div>
        <?php endif; ?>
    </div>
</div>

            <!-- Voting Schedule Management Section -->
            <div class="details" id="votingScheduleSection" style="display:none;">
                <div class="recentOrders">
                    <div class="cardHeader"><h2>Voting Schedule Management</h2></div>

                    <?php if (!empty($message)): ?>
                        <div class="message"><?= htmlspecialchars($message) ?></div>
                    <?php endif; ?>

                    <!-- Current Voting Status -->
                    <div class="voting-status-card">
                        <h3>Current Voting Status</h3>
                        <?php if ($votingSchedule): ?>
                            <div class="status-info">
                                <p><strong>Status:</strong> 
                                    <span class="voting-status <?= $votingSchedule['status'] ?>">
                                        <?= strtoupper($votingSchedule['status']) ?>
                                    </span>
                                </p>
                                <?php if ($votingSchedule['status'] === 'open'): ?>
                                    <p><strong>Active Period:</strong> 
                                        <?php 
                                            $isActive = isVotingActive($votingSchedule);
                                            echo $isActive ? '<span class="active-indicator">CURRENTLY ACTIVE</span>' : '<span class="inactive-indicator">NOT IN ACTIVE PERIOD</span>';
                                        ?>
                                    </p>
                                <?php endif; ?>
                                <p><strong>Start Date:</strong> <?= $votingSchedule['start_date'] ? date('M j, Y g:i A', strtotime($votingSchedule['start_date'])) : 'Not set' ?></p>
                                <p><strong>End Date:</strong> <?= $votingSchedule['end_date'] ? date('M j, Y g:i A', strtotime($votingSchedule['end_date'])) : 'Not set' ?></p>
                                <p><strong>Description:</strong> <?= htmlspecialchars($votingSchedule['description']) ?: 'No description' ?></p>
                                <p><strong>Last Updated:</strong> <?= date('M j, Y g:i A', strtotime($votingSchedule['updated_at'])) ?></p>
                            </div>
                        <?php else: ?>
                            <p class="no-schedule">No voting schedule has been set yet.</p>
                        <?php endif; ?>
                    </div>

                    <!-- Update Voting Schedule Form -->
                    <div class="schedule-form-container">
                        <h3>Update Voting Schedule</h3>
                        <form method="POST" class="schedule-form">
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="voting_status"><strong>Voting Status:</strong></label>
                                    <select name="voting_status" id="voting_status" required>
                                        <option value="closed" <?= (!$votingSchedule || $votingSchedule['status'] === 'closed') ? 'selected' : '' ?>>Closed</option>
                                        <option value="open" <?= ($votingSchedule && $votingSchedule['status'] === 'open') ? 'selected' : '' ?>>Open</option>
                                    </select>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label for="start_date"><strong>Start Date & Time:</strong></label>
                                    <input type="datetime-local" name="start_date" id="start_date" 
                                           value="<?= $votingSchedule ? date('Y-m-d\TH:i', strtotime($votingSchedule['start_date'])) : '' ?>" required>
                                </div>
                                <div class="form-group">
                                    <label for="end_date"><strong>End Date & Time:</strong></label>
                                    <input type="datetime-local" name="end_date" id="end_date" 
                                           value="<?= $votingSchedule ? date('Y-m-d\TH:i', strtotime($votingSchedule['end_date'])) : '' ?>" required>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group full-width">
                                    <label for="description"><strong>Description/Notes:</strong></label>
                                    <textarea name="description" id="description" rows="3" placeholder="Optional description or notes about this voting period"><?= $votingSchedule ? htmlspecialchars($votingSchedule['description']) : '' ?></textarea>
                                </div>
                            </div>

                            <div class="form-actions">
                                <button type="submit" name="updateVotingSchedule" class="btn update-btn">Update Voting Schedule</button>
                                <?php if ($votingSchedule && $votingSchedule['status'] === 'open'): ?>
                                    <button type="button" class="btn emergency-close" onclick="emergencyClose()">Emergency Close</button>
                                <?php endif; ?>
                            </div>
                        </form>
                    </div>

                    <!-- Quick Actions -->
                    <div class="quick-actions">
                        <h3>Quick Actions</h3>
                        <div class="action-buttons">
                            <form method="POST" style="display:inline;">
                                <input type="hidden" name="voting_status" value="open">
                                <input type="hidden" name="start_date" value="<?= date('Y-m-d\TH:i') ?>">
                                <input type="hidden" name="end_date" value="<?= date('Y-m-d\TH:i', strtotime('+4 hours')) ?>">
                                <input type="hidden" name="description" value="Quick open for 4 hours">
                                <button type="submit" name="updateVotingSchedule" class="btn quick-open">Open Voting Now (4 hours)</button>
                            </form>
                            
                            <form method="POST" style="display:inline;">
                                <input type="hidden" name="voting_status" value="closed">
                                <input type="hidden" name="start_date" value="<?= date('Y-m-d\TH:i') ?>">
                                <input type="hidden" name="end_date" value="<?= date('Y-m-d\TH:i') ?>">
                                <input type="hidden" name="description" value="Voting closed by admin">
                                <button type="submit" name="updateVotingSchedule" class="btn quick-close">Close Voting Now</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>



    <!-- Add User Modal -->
    <div id="addModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal('addModal')">&times;</span>
            <h3>Add User</h3>
            <form method="POST">
                <input type="email" name="email" placeholder="Email" required/>
                <input type="text" name="student_id" placeholder="Student ID" required/>
                <input type="text" name="password" placeholder="Password" required/>
                <select name="role" required>
                    <option value="voter">Voter</option>
                    <option value="admin">Admin</option>
                    <option value="candidate">Candidate</option>
                </select>
                <button class="btn" type="submit" name="addUser">Save</button>
            </form>
        </div>
    </div>

    <!-- Edit User Modal -->
    <div id="editModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal('editModal')">&times;</span>
            <h3>Edit User</h3>
            <form method="POST">
                <input type="hidden" name="id" id="edit_id"/>
                <input type="email" name="email" id="edit_email" required/>
                <input type="text" name="student_id" id="edit_student_id" required/>
                <input type="text" name="password" id="edit_password" required/>
                <select name="role" id="edit_role" required>
                    <option value="voter">Voter</option>
                    <option value="admin">Admin</option>
                    <option value="candidate">Candidate</option>
                </select>
                <button class="btn" type="submit" name="editUser">Update</button>
            </form>
        </div>
    </div>

    <!-- Filing Preview Modal -->
    <div id="previewModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal('previewModal')">&times;</span>
            <h3>Candidate Filing Preview</h3>
            <div id="previewContent"></div>
            
            <form method="post" id="previewForm">
                <input type="hidden" name="filing_id" id="preview_filing_id">
                <input type="hidden" name="type" id="preview_type">
                <input type="hidden" name="action" id="preview_action">
                
                <label for="comment"><strong>Admin Comment:</strong></label>
                <textarea name="comment" id="comment" rows="4" placeholder="Enter comment or reason here..."></textarea>

                <div style="display: flex; justify-content: flex-end; gap: 15px; margin-top: 20px;">
                    <button type="submit" class="accept" onclick="setAction('accept')">Accept</button>
                    <button type="submit" class="reject" onclick="setAction('reject')">Reject</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Image Preview Modal -->
    <div id="imageModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal('imageModal')">&times;</span>
            <img id="previewImage" src="" alt="Preview">
        </div>
    </div>

    <script src="assets/js/main.js"></script>
    <script type="module" src="https://unpkg.com/ionicons@5.5.2/dist/ionicons/ionicons.esm.js"></script>
    <script nomodule src="https://unpkg.com/ionicons@5.5.2/dist/ionicons/ionicons.js"></script>

    <script>
        const dashboardSection = document.getElementById("dashboardSection");
        const userManagementSection = document.getElementById("userManagementSection");
        const filingSection = document.getElementById("filingSection");
        const votingScheduleSection = document.getElementById("votingScheduleSection");
        const votersSection = document.getElementById("votersSection");

        document.getElementById("dashboardBtn").addEventListener("click", function(e){
            e.preventDefault();
            showSection("dashboard");
        });

        document.getElementById("userMgmtBtn").addEventListener("click", function(e){
            e.preventDefault();
            showSection("userManagement");
        });

        document.getElementById("filingBtn").addEventListener("click", function(e){
            e.preventDefault();
            showSection("filing");
        });
        document.getElementById("votersBtn").addEventListener("click", function(e) {
            e.preventDefault();
            showSection("voters");
        });
        document.getElementById("votingScheduleBtn").addEventListener("click", function(e){
            e.preventDefault();
            showSection("votingSchedule");
        });

        function showSection(section) {
            // Hide all sections
            dashboardSection.style.display = "none";
            userManagementSection.style.display = "none";
            filingSection.style.display = "none";
            votingScheduleSection.style.display = "none";
            votersSection.style.display = "none";
            
            // Show selected section
            switch(section) {
                case "dashboard":
                    dashboardSection.style.display = "block";
                    break;
                case "userManagement":
                    userManagementSection.style.display = "block";
                    break;
                case "filing":
                    filingSection.style.display = "block";
                    break;
                case "votingSchedule":
                    votingScheduleSection.style.display = "block";
                    break;
                case "voters":
                    votersSection.style.display = "block";
                    break;
            }
        }

        function emergencyClose() {
            if (confirm("Are you sure you want to immediately close voting? This action will stop all ongoing voting.")) {
                // Create a form to submit emergency close
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="voting_status" value="closed">
                    <input type="hidden" name="start_date" value="<?= date('Y-m-d\TH:i') ?>">
                    <input type="hidden" name="end_date" value="<?= date('Y-m-d\TH:i') ?>">
                    <input type="hidden" name="description" value="Emergency closure by admin">
                    <input type="hidden" name="updateVotingSchedule" value="1">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }

        // Validate date inputs
        document.getElementById('start_date').addEventListener('change', function() {
            const startDate = new Date(this.value);
            const endDateInput = document.getElementById('end_date');
            const endDate = new Date(endDateInput.value);
            
            if (endDate <= startDate) {
                // Set end date to 1 hour after start date
                const newEndDate = new Date(startDate.getTime() + (60 * 60 * 1000));
                endDateInput.value = newEndDate.toISOString().slice(0, 16);
            }
        });

        document.getElementById('end_date').addEventListener('change', function() {
            const endDate = new Date(this.value);
            const startDate = new Date(document.getElementById('start_date').value);
            
            if (endDate <= startDate) {
                alert('End date must be after start date');
                // Reset to 1 hour after start date
                const newEndDate = new Date(startDate.getTime() + (60 * 60 * 1000));
                this.value = newEndDate.toISOString().slice(0, 16);
            }
        });

        function openModal(id) { 
            document.getElementById(id).style.display = "block"; 
        }
        
        function closeModal(id) { 
            document.getElementById(id).style.display = "none"; 
        }

        function editUser(id, email, student_id, password, role){
            document.getElementById('edit_id').value = id;
            document.getElementById('edit_email').value = email;
            document.getElementById('edit_student_id').value = student_id;
            document.getElementById('edit_password').value = password;
            document.getElementById('edit_role').value = role;
            openModal('editModal');
        }

        function openPreviewModal(id, name, org, position, status, profile = '', form1 = '', rec = '', prospectus = '', clearance = '', coe = '', type = 'main', block = '', comment = '') {
            let content = `
                <p><strong>Name:</strong> ${name}</p>
                <p><strong>Organization:</strong> ${org}</p>
                <p><strong>Position/Year:</strong> ${position}</p>
                ${block ? `<p><strong>Block Address:</strong> ${block}</p>` : ""}
                <p><strong>Status:</strong> ${status}</p>
            `;

            if (type === "main") {
                content += `
                    <p><strong>Files:</strong></p>
                    <ul>
                        <li><a href="#" onclick="openImageModal('uploads/profile_pics/${profile}');return false;">Profile Picture</a></li>
                        <li><a href="#" onclick="openImageModal('uploads/comelec_forms/${form1}');return false;">COMELEC Form 1</a></li>
                        <li><a href="#" onclick="openImageModal('uploads/recommendations/${rec}');return false;">Recommendation Letter</a></li>
                        <li><a href="#" onclick="openImageModal('uploads/prospectus/${prospectus}');return false;">Photocopy of Prospectus</a></li>
                        <li><a href="#" onclick="openImageModal('uploads/clearances/${clearance}');return false;">Clearance</a></li>
                        <li><a href="#" onclick="openImageModal('uploads/coe/${coe}');return false;">Photocopy of COE</a></li>
                    </ul>
                `;
            }

            if(comment) {
                content += `<p><strong>Previous Comment:</strong></p><p style="white-space: pre-wrap; background:#f3f4f6; padding:10px; border-radius:6px;">${comment}</p>`;
            }

            document.getElementById("previewContent").innerHTML = content;
            document.getElementById("preview_filing_id").value = id;
            document.getElementById("preview_type").value = type;
            document.getElementById("comment").value = comment; // fill textarea with existing comment
            openModal("previewModal");
        }

        function openImageModal(src) {
            const imageModal = document.getElementById("imageModal");
            const previewImage = document.getElementById("previewImage");
            previewImage.src = src;
            previewImage.onerror = function() {
                this.src = 'data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iMjAwIiBoZWlnaHQ9IjIwMCIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj48cmVjdCB3aWR0aD0iMjAwIiBoZWlnaHQ9IjIwMCIgZmlsbD0iI2Y3ZjdmNyIvPjx0ZXh0IHg9IjUwJSIgeT0iNTAlIiBmb250LXNpemU9IjE2IiBmaWxsPSIjOTk5IiB0ZXh0LWFuY2hvcj0ibWlkZGxlIiBkeT0iLjNlbSI+RmlsZSBub3QgZm91bmQ8L3RleHQ+PC9zdmc+';
                this.alt = 'File not found';
            };
            imageModal.style.display = "block";
        }

        function setAction(act) {
            document.getElementById("preview_action").value = act;
        }

        // Close modals when clicking outside
        window.onclick = function(event) {
            const modals = document.getElementsByClassName('modal');
            for (let i = 0; i < modals.length; i++) {
                if (event.target == modals[i]) {
                    modals[i].style.display = "none";
                }
            }
        }
    </script>
</body>
</html>