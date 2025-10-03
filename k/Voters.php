<!DOCTYPE html>
<?php
   session_start();
   if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'voter') {
       header('Location: home.php'); // Redirect if not logged in or wrong role
       exit;
   }
   
// Database connection (update with your credentials)
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "ivote_db";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// ------------------- VOTING SCHEDULE CHECK -------------------

// Function to check if voting is currently active
function canVote($conn) {
    $result = $conn->query("SELECT * FROM voting_schedule WHERE status='open' ORDER BY updated_at DESC LIMIT 1");
    
    if (!$result || $result->num_rows === 0) {
        return ['can_vote' => false, 'message' => 'Voting is currently closed by administrator.'];
    }
    
    $schedule = $result->fetch_assoc();
    $now = new DateTime();
    $startDate = new DateTime($schedule['start_date']);
    $endDate = new DateTime($schedule['end_date']);
    
    if ($now < $startDate) {
        return [
            'can_vote' => false, 
            'message' => 'Voting will start on ' . $startDate->format('F j, Y g:i A'),
            'schedule' => $schedule
        ];
    }
    
    if ($now > $endDate) {
        return [
            'can_vote' => false, 
            'message' => 'Voting period ended on ' . $endDate->format('F j, Y g:i A'),
            'schedule' => $schedule
        ];
    }
    
    return [
        'can_vote' => true, 
        'message' => 'Voting is currently active until ' . $endDate->format('F j, Y g:i A'),
        'schedule' => $schedule
    ];
}

// Check voting status
$votingStatus = canVote($conn);

// Helper function to upload file safely
function uploadFile($fileInputName, $uploadDir) {
    if (!isset($_FILES[$fileInputName]) || $_FILES[$fileInputName]['error'] !== UPLOAD_ERR_OK) {
        return null;
    }
    $fileTmpPath = $_FILES[$fileInputName]['tmp_name'];
    $fileName = basename($_FILES[$fileInputName]['name']);
    // Sanitize filename to avoid issues
    $fileName = preg_replace("/[^a-zA-Z0-9\.\-_]/", "_", $fileName);
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }
    $destPath = $uploadDir . DIRECTORY_SEPARATOR . $fileName;

    if (move_uploaded_file($fileTmpPath, $destPath)) {
        return $fileName;
    }
    return null;
}
$message = "";
$messageType = "";

// Handle Main Organization Filing
if (isset($_POST['submitFiling']))  {
    $main_org = $_POST['main_org'] ?? '';
    $first_name = $_POST['first_name'] ?? '';
    $middle_name = $_POST['middle_name'] ?? '';
    $last_name = $_POST['last_name'] ?? '';
    $position = $_POST['position'] ?? '';

    $uploadDir = "uploads/";
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0777, true);
    }

   $files = ['profile_pic', 'comelec_form_1', 'recommendation_letter', 'prospectus', 'clearance', 'coe'];
$uploadedFiles = [];

foreach ($files as $file) {
    if (isset($_FILES[$file]) && $_FILES[$file]['error'] === 0) {
        $fileTmp = $_FILES[$file]['tmp_name'];
        $fileName = basename($_FILES[$file]['name']);
        $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

        $allowed = ['jpg', 'jpeg', 'png', 'pdf'];
        if (!in_array($ext, $allowed)) {
            $message = "Invalid file type for $file. Allowed: JPG, PNG, PDF.";
            $messageType = "error";
            continue;
        }

        $fileName = time() . "_" . uniqid() . "_" . $fileName;
        $dest = $uploadDir . $fileName;

        if (move_uploaded_file($fileTmp, $dest)) {
            $uploadedFiles[$file] = $fileName; // ✅ only filename stored
        }
    } else {
        $uploadedFiles[$file] = null; // handle missing files gracefully
    }
}

   $stmt = $conn->prepare("INSERT INTO main_org_candidates
    (main_org, first_name, middle_name, last_name, position, profile_pic, comelec_form_1, recommendation_letter, prospectus, clearance, coe, status, filing_date) 
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Pending', NOW())");

$stmt->bind_param(
    "sssssssssss",
    $main_org,
    $first_name,
    $middle_name,
    $last_name,
    $position,
    $uploadedFiles['profile_pic'],
    $uploadedFiles['comelec_form_1'],
    $uploadedFiles['recommendation_letter'],
    $uploadedFiles['prospectus'],
    $uploadedFiles['clearance'],
    $uploadedFiles['coe']
);


    if ($stmt->execute()) {
        $message = "Main Organization filing submitted successfully!";
        $messageType = "success";
    } else {
        $message = "Error submitting filing: " . $stmt->error;
        $messageType = "error";
    }
    $stmt->close();
}

// Handle Sub Organization Filing
if (isset($_POST['submitFilingSub'])) {
    $sub_org = $_POST['sub_org'] ?? '';
    $first_name_sub = $_POST['first_name_sub'] ?? '';
    $middle_name_sub = $_POST['middle_name_sub'] ?? '';
    $last_name_sub = $_POST['last_name_sub'] ?? '';
    $year_sub = intval($_POST['year_sub'] ?? 0);
    $block_address_sub = $_POST['block_address_sub'] ?? '';

    $stmt = $conn->prepare("INSERT INTO sub_org_candidates
        (sub_org, last_name, first_name, middle_name, year, block_address, status, filing_date) 
        VALUES (?, ?, ?, ?, ?, ?, 'Pending', NOW())");
    $stmt->bind_param(
        "ssssis",
        $sub_org,
        $last_name_sub,
        $first_name_sub,
        $middle_name_sub,
        $year_sub,
        $block_address_sub
    );

    if ($stmt->execute()) {
        $message = "Sub Organization filing submitted successfully!";
        $messageType = "success";
    } else {
        $message = "Error submitting filing: " . $stmt->error;
        $messageType = "error";
    }
    $stmt->close();
}

// Handle Voting Submission
if (isset($_POST['submitVote']) && $votingStatus['can_vote']) {
    $main_candidate = $_POST['main_candidate'] ?? null;
    $sub_candidate = $_POST['sub_candidate'] ?? null;
    $voter_id = $_SESSION['user_id'] ?? 1; // Replace with actual session user ID
    
    // Check if voter has already voted
    $checkVote = $conn->prepare("SELECT id FROM votes WHERE voter_id = ?");
    $checkVote->bind_param("i", $voter_id);
    $checkVote->execute();
    $existingVote = $checkVote->get_result();
    
    if ($existingVote->num_rows > 0) {
        $message = "You have already voted!";
        $messageType = "error";
    } else {
        // Insert vote
        $stmt = $conn->prepare("INSERT INTO votes (voter_id, main_candidate_id, sub_candidate_id, vote_date) VALUES (?, ?, ?, NOW())");
        $stmt->bind_param("iii", $voter_id, $main_candidate, $sub_candidate);
        
        if ($stmt->execute()) {
            $message = "Your vote has been successfully submitted!";
            $messageType = "success";
        } else {
            $message = "Error submitting vote: " . $stmt->error;
            $messageType = "error";
        }
        $stmt->close();
    }
    $checkVote->close();
}
?>

<html lang="en">

<head>
    <meta charset="UTF-8" />
    <meta http-equiv="X-UA-Compatible" content="IE=edge" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>CATSU iVote</title>
    <link rel="stylesheet" href="assets/css/style.css" />
    <style>
        /* Modal styles */
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            overflow-y: auto;
            background: rgba(0, 0, 0, 0.6);
        }

        .modal-content {
            background: #fff;
            margin: 5% auto;
            padding: 20px;
            width: 80%;
            max-width: 900px;
            border-radius: 10px;
            position: relative;
        }

        .modal-content h1.title {
            text-align: center;
            margin-bottom: 20px;
        }

        .close {
            position: absolute;
            top: 10px;
            right: 20px;
            cursor: pointer;
            font-size: 28px;
            font-weight: bold;
        }

        .steps-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
        }

        .step-box {
            background: #f3f4f6;
            border-radius: 10px;
            padding: 15px;
            text-align: center;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.1);
        }

        .step-icon {
            font-size: 28px;
            margin-bottom: 10px;
            color: #4f46e5;
        }

        .step-number {
            font-weight: bold;
            margin-bottom: 5px;
        }

        .step-title {
            font-size: 1.1rem;
            margin-bottom: 5px;
        }

        .step-description {
            font-size: 0.9rem;
            color: #374151;
        }

        /* Checkbox container */
        .dont-show {
            margin-top: 15px;
            display: flex;
            align-items: center;
            font-size: 0.9rem;
        }

        .dont-show input {
            margin-right: 5px;
        }

        /* Filing Section */
        #filing-section {
            display: none;
            padding: 20px;
        }

        #filing-section label {
            display: block;
            margin-top: 10px;
            font-weight: bold;
        }

        #filing-section select,
        #filing-section input[type="text"],
        #filing-section textarea,
        #filing-section input[type="file"] {
            width: 100%;
            padding: 8px;
            margin-top: 5px;
            box-sizing: border-box;
        }

        #filing-form {
            margin-top: 20px;
        }

        #filing-form button.btn {
            margin-top: 10px;
            padding: 10px 20px;
            background-color: #4f46e5;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
        }

        #filing-form button.btn:hover {
            background-color: #4338ca;
        }

        /* Voting Status Alert */
        .voting-alert {
            background: linear-gradient(135deg, #fee2e2, #fecaca);
            border: 2px solid #f87171;
            border-radius: 12px;
            padding: 20px;
            margin: 20px 0;
            text-align: center;
            box-shadow: 0 4px 12px rgba(248, 113, 113, 0.3);
        }

        .voting-alert.active {
            background: linear-gradient(135deg, #d1fae5, #a7f3d0);
            border-color: #10b981;
            box-shadow: 0 4px 12px rgba(16, 185, 129, 0.3);
        }

        .voting-alert h3 {
            margin: 0 0 10px 0;
            font-size: 1.3rem;
            color: #dc2626;
        }

        .voting-alert.active h3 {
            color: #059669;
        }

        .voting-alert p {
            margin: 0;
            font-size: 1.1rem;
            font-weight: 500;
            color: #7f1d1d;
        }

        .voting-alert.active p {
            color: #047857;
        }

        .voting-disabled {
            opacity: 0.6;
            pointer-events: none;
            position: relative;
        }

        .voting-disabled::after {
            content: "VOTING CLOSED";
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            background: rgba(220, 38, 38, 0.9);
            color: white;
            padding: 10px 20px;
            border-radius: 8px;
            font-weight: bold;
            font-size: 1.2rem;
            z-index: 10;
        }

        /* Filing Section Container */
        .details#filing-section {
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
            max-width: 1000px;
            margin: 30px auto;
            padding: 30px 40px;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        /* Section Header */
        .details#filing-section .cardHeader h2 {
            font-size: 2rem;
            font-weight: 700;
            color: #4f46e5;
            margin-bottom: 25px;
            text-align: center;
        }

        /* Organization Selectors Container */
        .details#filing-section > .recentOrders > div:first-child {
            display: flex;
            gap: 40px;
            justify-content: center;
            margin-bottom: 30px;
        }

        .details#filing-section label {
            font-weight: 600;
            color: #374151;
            margin-bottom: 8px;
            display: block;
            font-size: 1rem;
        }

        /* Select inputs */
        .details#filing-section select {
            width: 100%;
            padding: 10px 12px;
            border: 1.8px solid #cbd5e1;
            border-radius: 8px;
            font-size: 1rem;
            transition: border-color 0.3s ease;
        }

        .details#filing-section select:focus {
            border-color: #4f46e5;
            outline: none;
        }

        /* Forms */
        #mainOrgForm form,
        #subOrgForm form {
            background: #f9fafb;
            padding: 25px 30px;
            border-radius: 12px;
            box-shadow: 0 2px 8px rgba(79, 70, 229, 0.15);
        }

        /* Form title */
        #mainOrgForm h3,
        #subOrgForm h3 {
            color: #4f46e5;
            font-weight: 700;
            margin-bottom: 20px;
            font-size: 1.5rem;
            text-align: center;
        }

        /* Form fields container */
        #mainOrgForm form > div,
        #subOrgForm form > div {
            display: flex;
            flex-wrap: wrap;
            gap: 20px;
            justify-content: space-between;
        }

        /* Individual form field wrapper */
        #mainOrgForm form > div > div,
        #subOrgForm form > div > div {
            flex: 1 1 45%;
            min-width: 220px;
            display: flex;
            flex-direction: column;
        }

        /* Labels */
        #mainOrgForm label,
        #subOrgForm label {
            font-weight: 600;
            margin-bottom: 6px;
            color: #374151;
        }

        /* Inputs, textareas, file inputs */
        #mainOrgForm input[type="text"],
        #mainOrgForm input[type="email"],
        #mainOrgForm input[type="tel"],
        #mainOrgForm input[type="number"],
        #mainOrgForm input[type="date"],
        #mainOrgForm select,
        #mainOrgForm textarea,
        #mainOrgForm input[type="file"],
        #subOrgForm input[type="text"],
        #subOrgForm input[type="number"],
        #subOrgForm textarea {
            padding: 10px 12px;
            border: 1.8px solid #cbd5e1;
            border-radius: 8px;
            font-size: 1rem;
            transition: border-color 0.3s ease;
            resize: vertical;
        }

        #mainOrgForm input[type="text"]:focus,
        #mainOrgForm input[type="email"]:focus,
        #mainOrgForm input[type="tel"]:focus,
        #mainOrgForm input[type="number"]:focus,
        #mainOrgForm input[type="date"]:focus,
        #mainOrgForm select:focus,
        #mainOrgForm textarea:focus,
        #mainOrgForm input[type="file"]:focus,
        #subOrgForm input[type="text"]:focus,
        #subOrgForm input[type="number"]:focus,
        #subOrgForm textarea:focus {
            border-color: #4f46e5;
            outline: none;
        }

        /* File inputs full width */
        #mainOrgForm input[type="file"],
        #subOrgForm input[type="file"] {
            padding: 6px 10px;
        }

        /* Submit buttons */
        #mainOrgForm button.btn,
        #subOrgForm button.btn {
            display: block;
            width: 100%;
            max-width: 300px;
            margin: 30px auto 0;
            padding: 14px 0;
            background-color: #4f46e5;
            color: white;
            font-weight: 700;
            font-size: 1.1rem;
            border: none;
            border-radius: 10px;
            cursor: pointer;
            transition: background-color 0.3s ease;
        }

        #mainOrgForm button.btn:hover,
        #subOrgForm button.btn:hover {
            background-color: #4338ca;
        }

        /* Voting Section Styles */
        .voting-section {
            background: #fff;
            border-radius: 12px;
            padding: 30px;
            margin: 20px 0;
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        }

        .voting-section h2 {
            text-align: center;
            color: #4f46e5;
            margin-bottom: 30px;
            font-size: 2rem;
        }

        .candidate-group {
            margin-bottom: 30px;
            padding: 20px;
            background: #f8fafc;
            border-radius: 10px;
            border: 1px solid #e2e8f0;
        }

        .candidate-group h3 {
            color: #1e293b;
            margin-bottom: 20px;
            font-size: 1.3rem;
            border-bottom: 2px solid #4f46e5;
            padding-bottom: 10px;
        }

        .candidate-option {
            display: flex;
            align-items: center;
            padding: 15px;
            margin: 10px 0;
            background: white;
            border: 2px solid #e2e8f0;
            border-radius: 8px;
            transition: all 0.3s ease;
            cursor: pointer;
        }

        .candidate-option:hover {
            border-color: #4f46e5;
            background: #f0f9ff;
        }

        .candidate-option input[type="radio"] {
            margin-right: 15px;
            transform: scale(1.2);
        }

        .candidate-option label {
            font-size: 1.1rem;
            font-weight: 500;
            color: #374151;
            cursor: pointer;
            flex: 1;
        }

        .vote-submit-btn {
            background: linear-gradient(135deg, #4f46e5, #7c3aed);
            color: white;
            padding: 15px 40px;
            font-size: 1.2rem;
            font-weight: bold;
            border: none;
            border-radius: 10px;
            cursor: pointer;
            display: block;
            margin: 30px auto;
            transition: all 0.3s ease;
        }

        .vote-submit-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(79, 70, 229, 0.3);
        }

        /* Message styles */
        .message {
            padding: 15px 20px;
            border-radius: 8px;
            margin: 20px 0;
            font-weight: 600;
            text-align: center;
        }

        .message.success {
            background: #d1fae5;
            color: #065f46;
            border: 1px solid #10b981;
        }

        .message.error {
            background: #fee2e2;
            color: #991b1b;
            border: 1px solid #ef4444;
        }

        /* Candidates Profile Section Styles */
        .candidates-profile-section {
            background: #fff;
            border-radius: 12px;
            padding: 30px;
            margin: 20px 0;
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        }

        .candidates-profile-section h2 {
            text-align: center;
            color: #4f46e5;
            margin-bottom: 10px;
            font-size: 2.2rem;
            font-weight: 700;
        }

        .organization-section {
            margin-bottom: 40px;
        }

        .org-title {
            color: #1e293b;
            font-size: 1.6rem;
            font-weight: 700;
            margin-bottom: 25px;
            padding-bottom: 10px;
            border-bottom: 3px solid #4f46e5;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .candidates-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 25px;
            margin-top: 20px;
        }

        .candidate-card {
            background: #f8fafc;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            padding: 20px;
            text-align: center;
            transition: all 0.3s ease;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }

        .candidate-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(79, 70, 229, 0.15);
            border-color: #4f46e5;
        }

        .candidate-image {
            width: 100px;
            height: 100px;
            margin: 0 auto 15px;
            border-radius: 50%;
            overflow: hidden;
            border: 4px solid #4f46e5;
            background: #f3f4f6;
        }

        .candidate-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .candidate-info {
            text-align: center;
        }

        .candidate-name {
            color: #1e293b;
            font-size: 1.3rem;
            font-weight: 700;
            margin: 0 0 8px 0;
        }

        .candidate-position {
            color: #4f46e5;
            font-size: 1.1rem;
            font-weight: 600;
            margin-bottom: 15px;
        }

        .candidate-details {
            display: flex;
            flex-direction: column;
            gap: 8px;
            align-items: center;
        }

        .org-badge {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 600;
            color: white;
            margin-bottom: 5px;
        }

        .org-badge.main-org {
            background: linear-gradient(135deg, #4f46e5, #7c3aed);
        }

        .org-badge.sub-org {
            background: linear-gradient(135deg, #059669, #10b981);
        }

        .college-info {
            color: #6b7280;
            font-size: 0.9rem;
            font-weight: 500;
            text-align: center;
            line-height: 1.3;
        }

        .year-info {
            color: #374151;
            font-size: 0.9rem;
            font-weight: 500;
            background: #e5e7eb;
            padding: 4px 10px;
            border-radius: 12px;
        }

        .no-candidates {
            text-align: center;
            padding: 40px 20px;
            color: #6b7280;
            font-style: italic;
        }

        .no-candidates p {
            margin: 0;
            font-size: 1.1rem;
        }

        /* Responsive Design for Candidates Profile */
        @media (max-width: 768px) {
            .candidates-grid {
                grid-template-columns: 1fr;
                gap: 20px;
            }
            
            .org-title {
                font-size: 1.4rem;
                flex-direction: column;
                gap: 5px;
                text-align: center;
            }
            
            .candidate-card {
                padding: 15px;
            }
            
            .candidate-image {
                width: 80px;
                height: 80px;
            }
            
            .candidate-name {
                font-size: 1.1rem;
            }
        }

        /* Responsive adjustments */
        @media (max-width: 768px) {
            .details#filing-section > .recentOrders > div:first-child {
                flex-direction: column;
                gap: 20px;
            }
            #mainOrgForm form > div,
            #subOrgForm form > div {
                flex-direction: column;
            }
            #mainOrgForm form > div > div,
            #subOrgForm form > div > div {
                flex: 1 1 100%;
            }
        }
    </style>
</head>

<body>
    <!-- Navigation -->
    <div class="container">
        <div class="navigation">
            <ul>
                <li>
                    <a href="#">
                        <span class="icon">
                            <img src="catsu.png" alt="CATSU-iVote Logo" style="width:24px; height:24px;" />
                        </span>
                        <span class="title">CATSU-iVote</span>
                    </a>
                </li>
                <li>
                    <a href="#" id="dashboardBtn">
                        <span class="icon">
                            <ion-icon name="home-outline"></ion-icon>
                        </span>
                        <span class="title">Dashboard</span>
                    </a>
                </li>
                <li>
                    <a href="#" id="rulesBtn">
                        <span class="icon">
                            <ion-icon name="book-outline"></ion-icon>
                        </span>
                        <span class="title">Voting Rules</span>
                    </a>
                </li>
               <li>
                    <a href="#" id="candidatesBtn">
                        <span class="icon">
                            <ion-icon name="person-outline"></ion-icon>
                        </span>
                        <span class="title">Candidates Profile</span>
                    </a>
                </li>

                <li>
                    <a href="#" id="filingBtn">
                        <span class="icon">
                            <ion-icon name="chatbubble-sharp"></ion-icon>
                        </span>
                        <span class="title">Filing</span>
                    </a>
                </li>
                 <li>
                    <a href="#" id="votesBtn">
                        <span class="icon">
                            <ion-icon name="people-outline"></ion-icon>
                        </span>
                        <span class="title">Votes</span>
                    </a>
                </li>
                <li>
                    <a href="home.php">
                        <span class="icon">
                            <ion-icon name="log-out-outline"></ion-icon>
                        </span>
                        <span class="title">Log Out</span>
                    </a>
                </li>
            </ul>
        </div>

        <!-- Main -->
        <div class="main">
            <div class="topbar">
                <div class="toggle">
                    <ion-icon name="menu-outline"></ion-icon>
                </div>
                <div class="search">
                    <label>
                        <input type="text" placeholder="Search here" />
                        <ion-icon name="search-outline"></ion-icon>
                    </label>
                </div>
                <div class="user">
                    <img src="catsu.png" alt="User Profile" />
                </div>
            </div>

            <!-- Voting Status Alert -->
            <div class="voting-alert <?= $votingStatus['can_vote'] ? 'active' : '' ?>" id="votingAlert">
                <h3><?= $votingStatus['can_vote'] ? '🗳️ Voting is Active' : '⚠️ Voting is Closed' ?></h3>
                <p><?= htmlspecialchars($votingStatus['message']) ?></p>
            </div>

            <?php if (!empty($message)): ?>
                <div class="message <?= $messageType ?>">
                    <?= htmlspecialchars($message) ?>
                </div>
            <?php endif; ?>

            <div id="dashboardSection">
                <div class="cardBox">
                    <div class="card">
                        <div>
                            <div class="numbers">1,504</div>
                            <div class="cardName">Total registered voters</div>
                        </div>
                        <div class="iconBx">
                            <ion-icon name="people-outline"></ion-icon>
                        </div>
                    </div>

                    <div class="card">
                        <div>
                            <div class="numbers">80</div>
                            <div class="cardName">Total candidates</div>
                        </div>
                        <div class="iconBx">
                            <ion-icon name="people-outline"></ion-icon>
                        </div>
                    </div>

                    <div class="card">
                        <div>
                            <div class="numbers">284</div>
                            <div class="cardName">Students who voted</div>
                        </div>
                        <div class="iconBx">
                            <ion-icon name="people-outline"></ion-icon>
                        </div>
                    </div>

                    <div class="card">
                        <div>
                            <div class="numbers">10</div>
                            <div class="cardName">Total Organizations</div>
                        </div>
                        <div class="iconBx">
                            <ion-icon name="chatbubble-outline"></ion-icon>
                        </div>
                    </div>
                </div>
            </div>

       <!-- Filing Section -->
<div class="details" id="filing-section" style="padding: 20px;">
    <div class="recentOrders">
        <div class="cardHeader">
            <h2>Filing of Candidacy</h2>
        </div>

        <div style="display: flex; gap: 40px; margin-top: 20px;">
            <!-- Left side: Main Organization -->
            <div style="flex: 1;" id="mainOrgSelectWrapper">
                <label for="mainOrg"><strong>Main Organization</strong></label>
                <select id="mainOrg" name="main_org" onchange="handleMainOrgChange()">
                    <option value="">Select Main Org</option>
                    <option value="USC">USC (University Student Council)</option>
                    <option value="CSC">CSC (College Student Council)</option>
                </select>
            </div>

            <!-- Right side: Sub Organization -->
            <div style="flex: 1;" id="subOrgSelectWrapper">
                <label for="subOrg"><strong>Sub Organization</strong></label>
                <select id="subOrg" name="sub_org" onchange="handleSubOrgChange()">
                    <option value="">Select Sub Org</option>
                    <option value="ACCESS">ACCESS</option>
                    <option value="ASITS">ASITS</option>
                    <option value="BSEMC PromtPT">BSEMC PromtPT</option>
                    <option value="ISSO">ISSO</option>
                    <option value="LISAUX">LISAUX</option>
                    <option value="CICT-womens club">CICT-womens club</option>
                </select>
            </div>
        </div>

        <!-- Form for Main Organization -->
        <div id="mainOrgForm" style="display:none; margin-top: 30px;">
            <form method="POST" enctype="multipart/form-data" action="filing.php">
                <h3>Main Organization Candidate Details</h3>
                <div style="display: flex; flex-wrap: wrap; gap: 20px;">
                    <div style="flex: 1 1 200px;">
                        <label>Upload 1x1 Picture:</label>
                        <input type="file" name="profile_pic" accept="image/*" required />
                    </div>
                    <div style="flex: 1 1 200px;">
                        <label>Last Name:</label>
                        <input type="text" name="last_name" required />
                    </div>
                    <div style="flex: 1 1 200px;">
                        <label>First Name:</label>
                        <input type="text" name="first_name" required />
                    </div>
                    <div style="flex: 1 1 200px;">
                        <label>Middle Name:</label>
                        <input type="text" name="middle_name" />
                    </div>
                    <div style="flex: 1 1 200px;">
                        <label>Nickname:</label>
                        <input type="text" name="nickname" />
                    </div>
                    <div style="flex: 1 1 200px;">
                        <label>Age:</label>
                        <input type="text" name="age" id="age" readonly />
                    </div>
                    <div style="flex: 1 1 150px;">
                        <label>Gender:</label>
                        <select name="gender" required>
                            <option value="">Select Gender</option>
                            <option value="Male">Male</option>
                            <option value="Female">Female</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>
                    <div style="flex: 1 1 200px;">
                        <label>Date of Birth:</label>
                        <input type="date" name="dob" id="dob" required onchange="calculateAge()" />
                    </div>
                    <div style="flex: 1 1 200px;">
                        <label>College:</label>
                        <select name="college" required>
                            <option value="">Select College</option>
                            <option value="CICT">College of Information and Communications Technology (CICT)</option>
                            <option value="CBA">College of Business and Accountancy (CBA)</option>
                            <option value="CIT">College of Industrial Technology (CIT)</option>
                            <option value="CHS">College of Health Sciences (CHS)</option>
                            <option value="CEA">College of Engineering and Architecture (CEA)</option>
                            <option value="CHUMMS">College of Humanities and Social Sciences (CHUMMS)</option>
                            <option value="COS">College of Sciences (COS)</option>
                            <option value="CAF">College of Agriculture and Fisheries (CAF)</option>
                            <option value="COED">College of Education (COED)</option>
                        </select>
                    </div>
                    <div style="flex: 1 1 150px;">
                        <label>Year:</label>
                        <input type="number" name="year" min="1" max="5" required />
                    </div>
                    <div style="flex: 1 1 200px;">
                        <label>Program:</label>
                        <select name="program" required>
                            <option value="">Select Program</option>
                            <!-- College of Business and Accountancy -->
                            <optgroup label="College of Business and Accountancy (CBA)">
                                <option value="BSA">Bachelor of Science in Accountancy</option>
                                <option value="BSAIS">Bachelor of Science in Accounting Information System</option>
                                <option value="BSBA-FM">Bachelor of Science in Business Administration - Financial Management</option>
                                <option value="BSBA-HRM">Bachelor of Science in Business Administration - Human Resource Development Management</option>
                                <option value="BSBA-MGT">Bachelor of Science in Business Administration - Management</option>
                                <option value="BSBA-MM">Bachelor of Science in Business Administration - Marketing Management</option>
                                <option value="BSEntrep">Bachelor of Science in Entrepreneurship</option>
                                <option value="BSIA">Bachelor of Science in Internal Auditing</option>
                                <option value="BSOA">Bachelor of Science in Office Administration</option>
                            </optgroup>
                            <!-- College of Health Sciences -->
                            <optgroup label="College of Health Sciences (CHS)">
                                <option value="BSN">Bachelor of Science in Nursing</option>
                                <option value="BSND">Bachelor of Science in Nutrition and Dietetics</option>
                            </optgroup>
                            <!-- College of Humanities and Social Sciences -->
                            <optgroup label="College of Humanities and Social Sciences (CHUMMS)">
                                <option value="ABPolSci">Bachelor of Arts in Political Science</option>
                                <option value="ABEcon">Bachelor of Arts in Economics</option>
                                <option value="BPA">Bachelor of Public Administration</option>
                                <option value="ABEnglish">Bachelor of Arts in English Language</option>
                            </optgroup>
                            <!-- College of Education -->
                            <optgroup label="College of Education (COED)">
                                <option value="BEEd">Bachelor of Elementary Education</option>
                                <option value="BSEd-Eng">Bachelor of Secondary Education - English</option>
                                <option value="BSEd-Fil">Bachelor of Secondary Education - Filipino</option>
                                <option value="BSEd-Math">Bachelor of Secondary Education - Mathematics</option>
                                <option value="BSEd-Bio">Bachelor of Secondary Education - Biological Science</option>
                                <option value="BSEd-SS">Bachelor of Secondary Education - Social Studies</option>
                                <option value="BSEd-MAPE">Bachelor of Secondary Education - Music, Arts, PE</option>
                                <option value="BTVTEd-ET">Bachelor of Technical-Vocational Teacher Education - Electronics Technology</option>
                                <option value="BTVTEd-FSM">Bachelor of Technical-Vocational Teacher Education - Food and Service Management</option>
                                <option value="BCAEd">Bachelor of Culture and Arts Education</option>
                                <option value="BPEd">Bachelor of Physical Education</option>
                                <option value="ABEnglish-COED">Bachelor of Arts in English Language</option>
                            </optgroup>
                            <!-- College of Engineering and Architecture -->
                            <optgroup label="College of Engineering and Architecture (CEA)">
                                <option value="BSCE">Bachelor of Science in Civil Engineering</option>
                                <option value="BSCpE">Bachelor of Science in Computer Engineering</option>
                                <option value="BSECE">Bachelor of Science in Electronics & Communication Engineering</option>
                                <option value="BSArch">Bachelor of Science in Architecture (no graduates yet)</option>
                            </optgroup>
                            <!-- College of Sciences -->
                            <optgroup label="College of Sciences (COS)">
                                <option value="BSBio">Bachelor of Science in Biology</option>
                                <option value="BSEnviSci">Bachelor of Science in Environmental Science</option>
                                <option value="BSMath">Bachelor of Science in Mathematics</option>
                            </optgroup>
                            <!-- College of Information and Communications Technology -->
                            <optgroup label="College of Information and Communications Technology (CICT)">
                                <option value="BSIS">Bachelor of Science in Information Systems</option>
                                <option value="BSIT">Bachelor of Science in Information Technology</option>
                                <option value="BSCS">Bachelor of Science in Computer Science</option>
                                <option value="BSEMC-GD">Bachelor of Science in Entertainment and Multimedia Computing - Game Development</option>
                                <option value="BSEMC-DA">Bachelor of Science in Entertainment and Multimedia Computing - Digital Animation</option>
                                <option value="BLIS">Bachelor of Library and Information Science</option>
                            </optgroup>
                            <!-- College of Agriculture and Fisheries -->
                            <optgroup label="College of Agriculture and Fisheries (CAF)">
                                <option value="BSA-AN">Bachelor of Science in Agriculture - Animal Husbandry</option>
                                <option value="BSA-CS">Bachelor of Science in Agriculture - Crop Science</option>
                                <option value="BSAgribusiness">Bachelor of Science in AgriBusiness</option>
                                <option value="BSFisheries">Bachelor of Science in Fisheries</option>
                                <option value="CertAgriSci">Certificate in Agricultural Science</option>
                            </optgroup>
                            <!-- College of Industrial Technology -->
                            <optgroup label="College of Industrial Technology (CIT)">
                                <option value="BIT-Culinary">Bachelor of Industrial Technology - Culinary</option>
                                <option value="BIT-Mechatronics">Bachelor of Industrial Technology - Mechatronics</option>
                                <option value="BIT-Drafting">Bachelor of Industrial Technology - Architectural Drafting</option>
                                <option value="BIT-Welding">Bachelor of Industrial Technology - Welding and Fabrication</option>
                                <option value="BSIndTech-Auto">BS in Industrial Technology - Automotive</option>
                                <option value="BSIndTech-Drafting">BS in Industrial Technology - Drafting</option>
                                <option value="BSIndTech-Elec">BS in Industrial Technology - Electrical</option>
                                <option value="BSIndTech-Electro">BS in Industrial Technology - Electronics</option>
                                <option value="BSIndTech-FSM">BS in Industrial Technology - Food and Service Management</option>
                            </optgroup>
                            <option value="Other">Other</option>
                        </select>
                    </div>
                    <div style="flex: 1 1 200px;">
                        <label>Phone:</label>
                        <input type="tel" name="phone" required />
                    </div>
                    <div style="flex: 1 1 300px;">
                        <label>Email Address:</label>
                        <input type="email" name="email" required />
                    </div>
                    <div style="flex: 1 1 200px;">
                        <label>Position Candidating For:</label>
                        <select name="position" required>
                            <option value="">Select position</option>
                            <option value="President">President</option>
                            <option value="Vice President">Vice President</option>
                            <option value="Executive Secretary">Executive Secretary</option>
                            <option value="Finance Secretary">Finance Secretary</option>
                            <option value="Budget Secretary">Budget Secretary</option>
                            <option value="Auditor">Auditor</option>
                            <option value="Public Information Secretary">Public Information Secretary</option>
                            <option value="Property Custodian">Property Custodian</option>
                            <option value="Senators">Senators</option>
                            <option value="Legislators">Legislators</option>
                            <option value="Year Representative">Year Representative</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>
                    <div style="flex: 1 1 200px;">
                        <label>Partylist:</label>
                        <input type="text" name="partylist" />
                    </div>
                    <div style="flex: 1 1 300px;">
                        <label>Permanent Address:</label>
                        <textarea name="permanent_address" rows="2" required></textarea>
                    </div>
                    <div style="flex: 1 1 300px;">
                        <label>Temporary Address:</label>
                        <textarea name="temporary_address" rows="2" required></textarea>
                    </div>
                    <div style="flex: 1 1 200px;">
                        <label>Period of Residency:</label>
                        <input type="text" name="period_of_residency" required />
                    </div>
                    <div style="flex: 1 1 200px;">
                        <label>Semester and Year in Current College and University:</label>
                        <input type="text" name="semester_year" required />
                    </div>

                    <!-- File uploads -->
                    <div style="flex: 1 1 300px;">
                        <label>Upload Certificate of Candidacy:</label><br>
                        <a href="files/COMELEC-FORM-NO.-1.docx" target="_blank" style="color: blue; text-decoration: underline;">
                            📄 Download Certificate of Candidacy (PDF)
                        </a><br><br>
                        <input type="file" name="CertificateofCandidacy" accept=".jpg, .jpeg" required />
                    </div>
                    <div style="flex: 1 1 300px;">
                        <label>Upload COMELEC Form 1:</label><br>
                        <a href="files/COMELEC-FORM-NO.-1.docx" target="_blank" style="color: blue; text-decoration: underline;">
                            📄 Download COMELEC Form 1 (PDF)
                        </a><br><br>
                        <input type="file" name="comelec_form_1" accept=".jpg, .jpeg" required />
                    </div>
                    <div style="flex: 1 1 300px;">
                        <label>Upload Certificate of Recommendation:</label><br>
                        <a href="files/Certificate-of-Recommendation.docx" target="_blank" style="color: blue; text-decoration: underline;">
                            📄 Download Certificate of Recommendation (PDF)
                        </a><br><br>
                        <input type="file" name="CertificateOfRecommendation" accept=".jpg, .jpeg" required />
                    </div>
                    <div style="flex: 1 1 300px;">
                        <label>Upload Photocopy of Prospectus:</label>
                        <input type="file" name="prospectus" accept="image/*,application/pdf" required />
                    </div>
                    <div style="flex: 1 1 300px;">
                        <label>Upload Clearance:</label>
                        <input type="file" name="clearance" accept="image/*,application/pdf" required />
                    </div>
                    <div style="flex: 1 1 300px;">
                        <label>Upload Photocopy of COE:</label>
                        <input type="file" name="coe" accept="image/*,application/pdf" required />
                    </div>
                </div>
                <button type="submit" name="submitFiling" class="btn" style="margin-top: 20px;">Submit Filing</button>
            </form>
        </div>

        <!-- Form for Sub Organization -->
        <div id="subOrgForm" style="display:none; margin-top: 30px;">
            <form method="POST" enctype="multipart/form-data" action="filing.php">
                <h3>Sub Organization Candidate Details</h3>
                <div style="display: flex; flex-wrap: wrap; gap: 20px;">
                    <div style="flex: 1 1 200px;">
                        <label>Last Name:</label>
                        <input type="text" name="last_name_sub" required />
                    </div>
                    <div style="flex: 1 1 200px;">
                        <label>First Name:</label>
                        <input type="text" name="first_name_sub" required />
                    </div>
                    <div style="flex: 1 1 200px;">
                        <label>Middle Name:</label>
                        <input type="text" name="middle_name_sub" />
                    </div>
                    <div style="flex: 1 1 150px;">
                        <label>Year:</label>
                        <input type="number" name="year_sub" min="1" max="4" required />
                    </div>
                    <div style="flex: 1 1 300px;">
                        <label>Block Address:</label>
                        <textarea name="block_address_sub" rows="2" required></textarea>
                    </div>
                </div>
                <button type="submit" name="submitFilingSub" class="btn" style="margin-top: 20px;">Submit Filing</button>
            </form>
        </div>
    </div>
</div>

<script>
    const mainOrgSelect = document.getElementById('mainOrg');
    const subOrgSelect = document.getElementById('subOrg');
    const mainOrgForm = document.getElementById('mainOrgForm');
    const subOrgForm = document.getElementById('subOrgForm');
    const mainOrgSelectWrapper = document.getElementById('mainOrgSelectWrapper');
    const subOrgSelectWrapper = document.getElementById('subOrgSelectWrapper');

    function handleMainOrgChange() {
        if (mainOrgSelect.value !== '') {
            mainOrgForm.style.display = 'block';
            subOrgForm.style.display = 'none';
            subOrgSelectWrapper.style.display = 'none';
            subOrgSelect.value = '';
        } else {
            mainOrgForm.style.display = 'none';
            subOrgSelectWrapper.style.display = 'block';
        }
    }

    function handleSubOrgChange() {
        if (subOrgSelect.value !== '') {
            subOrgForm.style.display = 'block';
            mainOrgForm.style.display = 'none';
            mainOrgSelectWrapper.style.display = 'none';
            mainOrgSelect.value = '';
        } else {
            subOrgForm.style.display = 'none';
            mainOrgSelectWrapper.style.display = 'block';
        }
    }

    // Calculate Age
    function calculateAge() {
        let dob = document.getElementById("dob").value;
        if (dob) {
            let today = new Date();
            let birthDate = new Date(dob);
            let age = today.getFullYear() - birthDate.getFullYear();
            let monthDiff = today.getMonth() - birthDate.getMonth();

            if (monthDiff < 0 || (monthDiff === 0 && today.getDate() < birthDate.getDate())) {
                age--;
            }
            document.getElementById("age").value = age;
        } else {
            document.getElementById("age").value = "";
        }
    }
</script>

            <!-- Candidates Section -->
            <div id="candidatesSection" style="display:none; padding:20px;">
                <div class="candidates-profile-section">
                    <h2>Candidates Profile</h2>
                    <p style="text-align: center; margin-bottom: 30px; color: #6b7280;">Meet the accepted candidates running for various positions</p>
                    
                    <?php
                    // Fetch accepted main org candidates
                    $mainCandidates = $conn->query("SELECT * FROM main_org_candidates WHERE status='Accepted' ORDER BY main_org, position, last_name");
                    if ($mainCandidates && $mainCandidates->num_rows > 0) {
                        echo "<div class='organization-section'>";
                        echo "<h3 class='org-title'>🏛️ Main Organization Candidates</h3>";
                        echo "<div class='candidates-grid'>";
                        
                        while($row = $mainCandidates->fetch_assoc()) {
                            // Handle profile picture path - check if it's a full path or just filename
                            $profilePic = '';
                            $profilePic = '';
                                if (!empty($row['profile_pic'])) {
                                    $profilePic = 'uploads/' . htmlspecialchars($row['profile_pic']);
                                // If it's a full uploads/ path, use it directly
                                if (strpos($picPath, 'uploads/') === 0) {
                                    $profilePic = htmlspecialchars($picPath);
                                } else {
                                    // If it's just a filename, assume it's in uploads/profile_pics/
                                    $profilePic = 'uploads/profile_pics/' . htmlspecialchars($picPath);
                                }
                            }
                            
                            echo "<div class='candidate-card'>";
                            echo "<div class='candidate-image'>";
                            if ($profilePic) {
                                echo "<img src='".$profilePic."' alt='Profile Picture' onerror=\"this.src='data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iMTAwIiBoZWlnaHQ9IjEwMCIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj48cmVjdCB3aWR0aD0iMTAwIiBoZWlnaHQ9IjEwMCIgZmlsbD0iI2YzZjRmNiIvPjx0ZXh0IHg9IjUwJSIgeT0iNTAlIiBmb250LXNpemU9IjEyIiBmaWxsPSIjOWNhM2FmIiB0ZXh0LWFuY2hvcj0ibWlkZGxlIiBkeT0iLjNlbSI+Tm8gSW1hZ2U8L3RleHQ+PC9zdmc+';\">";
                            } else {
                                echo "<img src='data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iMTAwIiBoZWlnaHQ9IjEwMCIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj48cmVjdCB3aWR0aD0iMTAwIiBoZWlnaHQ9IjEwMCIgZmlsbD0iI2YzZjRmNiIvPjx0ZXh0IHg9IjUwJSIgeT0iNTAlIiBmb250LXNpemU9IjEyIiBmaWxsPSIjOWNhM2FmIiB0ZXh0LWFuY2hvcj0ibWlkZGxlIiBkeT0iLjNlbSI+Tm8gSW1hZ2U8L3RleHQ+PC9zdmc+' alt='No Image'>";
                            }
                            echo "</div>";
                            echo "<div class='candidate-info'>";
                            echo "<h4 class='candidate-name'>".htmlspecialchars(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? ''))."</h4>";
                            echo "<div class='candidate-position'>".htmlspecialchars($row['position'] ?? 'Position not specified')."</div>";
                            echo "<div class='candidate-details'>";
                            echo "<span class='org-badge main-org'>".htmlspecialchars($row['main_org'] ?? 'Main Organization')."</span>";
                            echo "</div>";
                            echo "</div>";
                            echo "</div>";
                        }
                        echo "</div>";
                        echo "</div>";
                    } else {
                        echo "<div class='organization-section'>";
                        echo "<h3 class='org-title'>🏛️ Main Organization Candidates</h3>";
                        echo "<div class='no-candidates'>";
                        echo "<p>No main organization candidates have been accepted yet.</p>";
                        echo "</div>";
                        echo "</div>";
                    }
                    
                    // Fetch accepted sub org candidates
                    $subCandidates = $conn->query("SELECT * FROM sub_org_candidates WHERE status='Accepted' ORDER BY sub_org, last_name");
                    if ($subCandidates && $subCandidates->num_rows > 0) {
                        echo "<div class='organization-section'>";
                        echo "<h3 class='org-title'>🎯 Sub Organization Candidates</h3>";
                        echo "<div class='candidates-grid'>";
                        
                        while($row = $subCandidates->fetch_assoc()) {
                            echo "<div class='candidate-card'>";
                            echo "<div class='candidate-image'>";
                            echo "<img src='data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iMTAwIiBoZWlnaHQ9IjEwMCIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj48cmVjdCB3aWR0aD0iMTAwIiBoZWlnaHQ9IjEwMCIgZmlsbD0iI2YzZjRmNiIvPjx0ZXh0IHg9IjUwJSIgeT0iNTAlIiBmb250LXNpemU9IjEyIiBmaWxsPSIjOWNhM2FmIiB0ZXh0LWFuY2hvcj0ibWlkZGxlIiBkeT0iLjNlbSI+Tm8gSW1hZ2U8L3RleHQ+PC9zdmc+' alt='Profile Picture'>";
                            echo "</div>";
                            echo "<div class='candidate-info'>";
                            echo "<h4 class='candidate-name'>".htmlspecialchars(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? ''))."</h4>";
                            echo "<div class='candidate-position'>Representative</div>";
                            echo "<div class='candidate-details'>";
                            echo "<span class='org-badge sub-org'>".htmlspecialchars($row['sub_org'] ?? 'Sub Organization')."</span>";
                            if (!empty($row['year'])) {
                                echo "<div class='year-info'>Year ".htmlspecialchars($row['year'])."</div>";
                            }
                            echo "</div>";
                            echo "</div>";
                            echo "</div>";
                        }
                        echo "</div>";
                        echo "</div>";
                    } else {
                        echo "<div class='organization-section'>";
                        echo "<h3 class='org-title'>🎯 Sub Organization Candidates</h3>";
                        echo "<div class='no-candidates'>";
                        echo "<p>No sub organization candidates have been accepted yet.</p>";
                        echo "</div>";
                        echo "</div>";
                    }
                    ?>
                </div>
            </div>

            <!-- Voting Section -->
            <div id="votesSection" style="display:none; padding:20px;" class="<?= !$votingStatus['can_vote'] ? 'voting-disabled' : '' ?>">
                <div class="voting-section">
                    <h2>Cast Your Vote</h2>
                    
                    <?php if ($votingStatus['can_vote']): ?>
                        <form method="POST" action="">
                            <?php
                            // Fetch Main Org candidates for voting
                            $mainCandidatesVote = $conn->query("SELECT * FROM main_org_candidates WHERE status='Accepted'");
                            if ($mainCandidatesVote && $mainCandidatesVote->num_rows > 0) {
                                echo "<div class='candidate-group'>";
                                echo "<h3>Main Organization</h3>";
                                while($row = $mainCandidatesVote->fetch_assoc()) {
                                    echo "<div class='candidate-option'>";
                                    echo "<input type='radio' name='main_candidate' value='".$row['id']."' id='main".$row['id']."'>";
                                    echo "<label for='main".$row['id']."'>";
                                    echo htmlspecialchars(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? '')) . " - " . htmlspecialchars($row['position'] ?? 'Position not specified');
                                    echo "<br><small>Organization: ".htmlspecialchars($row['main_org'] ?? 'Main Organization')."</small>";
                                    echo "</label>";
                                    echo "</div>";
                                }
                                echo "</div>";
                            } else {
                                echo "<div class='candidate-group'><p>No candidates filed for Main Organization.</p></div>";
                            }

                            // Fetch Sub Org candidates for voting
                            $subCandidatesVote = $conn->query("SELECT * FROM sub_org_candidates WHERE status='Accepted'");
                            if ($subCandidatesVote && $subCandidatesVote->num_rows > 0) {
                                echo "<div class='candidate-group'>";
                                echo "<h3>Sub Organization</h3>";
                                while($row = $subCandidatesVote->fetch_assoc()) {
                                    echo "<div class='candidate-option'>";
                                    echo "<input type='radio' name='sub_candidate' value='".$row['id']."' id='sub".$row['id']."'>";
                                    echo "<label for='sub".$row['id']."'>";
                                    echo htmlspecialchars(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? ''));
                                    echo "<br><small>Organization: ".htmlspecialchars($row['sub_org'] ?? 'Sub Organization') . " - Year " . ($row['year'] ?? 'N/A') . "</small>";
                                    echo "</label>";
                                    echo "</div>";
                                }
                                echo "</div>";
                            } else {
                                echo "<div class='candidate-group'><p>No candidates filed for Sub Organization.</p></div>";
                            }

                            if (($mainCandidatesVote && $mainCandidatesVote->num_rows > 0) || ($subCandidatesVote && $subCandidatesVote->num_rows > 0)) {
                                echo "<button type='submit' name='submitVote' class='vote-submit-btn'>Submit Vote</button>";
                            }
                            ?>
                        </form>
                    <?php else: ?>
                        <div style="text-align: center; padding: 50px;">
                            <h3>Voting is Currently Closed</h3>
                            <p><?= htmlspecialchars($votingStatus['message']) ?></p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Voting Rules Modal -->
    <div class="modal" id="rulesModal">
        <div class="modal-content">
            <span class="close" onclick="closeModal('rulesModal')">&times;</span>
            <main id="voters-section">
                <h1 class="title">How to Cast Your Vote</h1>

                <div class="steps-grid">
                    <div class="step-box">
                        <div class="step-icon"><i class="fas fa-user-check"></i></div>
                        <div class="step-number">Step 1</div>
                        <div class="step-title">Register and Login</div>
                        <div class="step-description">
                            Ensure you have registered and securely logged into the CATSU-iVote system using your credentials.
                        </div>
                    </div>

                    <div class="step-box">
                        <div class="step-icon"><i class="fas fa-vote-yea"></i></div>
                        <div class="step-number">Step 2</div>
                        <div class="step-title">Select Your Candidate</div>
                        <div class="step-description">
                            Browse through the list of candidates and choose your preferred representatives for each position.
                        </div>
                    </div>

                    <div class="step-box">
                        <div class="step-icon"><i class="fas fa-paper-plane"></i></div>
                        <div class="step-number">Step 3</div>
                        <div class="step-title">Submit Your Vote</div>
                        <div class="step-description">
                            Review your selections carefully and confirm submission to cast your official vote.
                        </div>
                    </div>
                </div>

                <div class="steps-grid">
                    <div class="step-box">
                        <div class="step-icon"><i class="fas fa-shield-alt"></i></div>
                        <div class="step-number">Step 4</div>
                        <div class="step-title">Secure Confirmation</div>
                        <div class="step-description">
                            Receive confirmation that your vote has been securely recorded in the system.
                        </div>
                    </div>

                    <div class="step-box">
                        <div class="step-icon"><i class="fas fa-chart-line"></i></div>
                        <div class="step-number">Step 5</div>
                        <div class="step-title">Track Progress</div>
                        <div class="step-description">
                            Monitor voting turnout updates and ensure transparency of the election.
                        </div>
                    </div>

                    <div class="step-box">
                        <div class="step-icon"><i class="fas fa-check-circle"></i></div>
                        <div class="step-number">Step 6</div>
                        <div class="step-title">Finalize Process</div>
                        <div class="step-description">
                            Ensure all procedures are followed and the voting process is officially completed.
                        </div>
                    </div>
                </div>

                <div class="dont-show">
                    <input type="checkbox" id="dontShowAgain" />
                    <label for="dontShowAgain">Don't show again</label>
                </div>
            </main>
        </div>
    </div>

    <script>
        const mainOrgSelect = document.getElementById('mainOrg');
        const subOrgSelect = document.getElementById('subOrg');
        const mainOrgForm = document.getElementById('mainOrgForm');
        const subOrgForm = document.getElementById('subOrgForm');
        const mainOrgSelectWrapper = document.getElementById('mainOrgSelectWrapper');
        const subOrgSelectWrapper = document.getElementById('subOrgSelectWrapper');

        function handleMainOrgChange() {
            if (mainOrgSelect.value !== '') {
                mainOrgForm.style.display = 'block';
                subOrgForm.style.display = 'none';
                subOrgSelectWrapper.style.display = 'none';
                subOrgSelect.value = '';
            } else {
                mainOrgForm.style.display = 'none';
                subOrgSelectWrapper.style.display = 'block';
            }
        }

        function handleSubOrgChange() {
            if (subOrgSelect.value !== '') {
                subOrgForm.style.display = 'block';
                mainOrgForm.style.display = 'none';
                mainOrgSelectWrapper.style.display = 'none';
                mainOrgSelect.value = '';
            } else {
                subOrgForm.style.display = 'none';
                mainOrgSelectWrapper.style.display = 'block';
            }
        }
    </script>

    <script>
        // Elements
        const rulesModal = document.getElementById("rulesModal");
        const dontShowCheckbox = document.getElementById("dontShowAgain");

        const rulesBtn = document.getElementById("rulesBtn");
        const filingBtn = document.getElementById("filingBtn");
        const dashboardBtn = document.getElementById("dashboardBtn");
        const candidatesBtn = document.getElementById("candidatesBtn");
        const votesBtn = document.getElementById("votesBtn");

        const filingSection = document.getElementById("filing-section");
        const dashboardSection = document.getElementById("dashboardSection");
        const candidatesSection = document.getElementById("candidatesSection");
        const votesSection = document.getElementById("votesSection");

        // Show modal on login if not disabled
        window.onload = function () {
            if (!localStorage.getItem("hideRules")) {
                rulesModal.style.display = "block";
            }
            showSection(dashboardSection);
            
            // Auto-refresh voting status every 30 seconds
            setInterval(checkVotingStatus, 30000);
        };

        // Check voting status via AJAX (you can implement this)
        function checkVotingStatus() {
            // This would make an AJAX call to check current voting status
            // and update the alert banner accordingly
        }

        // Close modal function
        function closeModal(id) {
            if (dontShowCheckbox.checked) {
                localStorage.setItem("hideRules", true);
            }
            document.getElementById(id).style.display = "none";
        }

        // Close modal on outside click
        window.onclick = function (event) {
            if (event.target === rulesModal) {
                closeModal("rulesModal");
            }
        };

        // Generic function to show a section and hide others
        function showSection(sectionToShow) {
            const sections = [dashboardSection, filingSection, candidatesSection, votesSection];
            sections.forEach(section => {
                section.style.display = (section === sectionToShow) ? "block" : "none";
            });
            rulesModal.style.display = "none";
        }

        // Button click handlers
        rulesBtn.addEventListener("click", function(e) {
            e.preventDefault();
            rulesModal.style.display = "block";
            showSection(null);
        });

        filingBtn.addEventListener("click", function(e) {
            e.preventDefault();
            showSection(filingSection);
        });

        dashboardBtn.addEventListener("click", function(e) {
            e.preventDefault();
            showSection(dashboardSection);
        });

        candidatesBtn.addEventListener("click", function(e) {
            e.preventDefault();
            showSection(candidatesSection);
        });

        votesBtn.addEventListener("click", function(e) {
            e.preventDefault();
            showSection(votesSection);
        });

        // Form validation for voting
        document.addEventListener('DOMContentLoaded', function() {
            const voteForm = document.querySelector('form[method="POST"]');
            if (voteForm && voteForm.querySelector('button[name="submitVote"]')) {
                voteForm.addEventListener('submit', function(e) {
                    const mainCandidate = document.querySelector('input[name="main_candidate"]:checked');
                    const subCandidate = document.querySelector('input[name="sub_candidate"]:checked');
                    
                    if (!mainCandidate && !subCandidate) {
                        e.preventDefault();
                        alert('Please select at least one candidate before submitting your vote.');
                        return false;
                    }
                    
                    if (!confirm('Are you sure you want to submit your vote? This action cannot be undone.')) {
                        e.preventDefault();
                        return false;
                    }
                });
            }
        });
    </script>

    <!-- Scripts -->
    <script src="assets/js/main.js"></script>
    <script type="module" src="https://unpkg.com/ionicons@5.5.2/dist/ionicons/ionicons.esm.js"></script>
    <script nomodule src="https://unpkg.com/ionicons@5.5.2/dist/ionicons/ionicons.js"></script>
    <script src="https://kit.fontawesome.com/a076d05399.js" crossorigin="anonymous"></script>
</body>
</html>