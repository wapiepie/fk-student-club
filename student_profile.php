<?php
require_once __DIR__ . '/config.php';
session_start();

// Enable error reporting to help see hidden bugs if necessary
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

if(!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== "Student"){ 
    header("Location: login.php"); 
    exit(); 
}

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

if($conn->connect_error){
    die("Connection failed: " . $conn->connect_error);
}

// Ensure PHP throws catchable exceptions for database errors instead of crashing the site
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$user_id = $_SESSION['user_id'];
$success_msg = "";
$error_msg = "";

// ==========================================================================
// HANDLE PROFILE UPDATES AND CLUB JOINING
// ==========================================================================
if($_SERVER['REQUEST_METHOD'] === 'POST'){
    try {
        $name = trim($_POST['user_name']);
        $program = trim($_POST['user_program']);
        $email = trim($_POST['user_email']);
        $phone = trim($_POST['user_phone']);

        // 1. HANDLE PROFILE PHOTO UPLOAD AND USER TABLE UPDATE
        if(isset($_FILES['profile_photo']) && $_FILES['profile_photo']['error'] === UPLOAD_ERR_OK){

            $file_tmp = $_FILES['profile_photo']['tmp_name'];
            $file_name = time() . '_' . basename($_FILES['profile_photo']['name']);
            $target_dir = 'uploads/';

            if(!is_dir($target_dir)){
                mkdir($target_dir, 0755, true);
            }

            $target_file = $target_dir . $file_name;

            if(move_uploaded_file($file_tmp, $target_file)){
                $stmt = $conn->prepare("
                    UPDATE user 
                    SET user_name = ?, 
                        user_program = ?, 
                        user_email = ?, 
                        user_phone = ?, 
                        profile_photo = ? 
                    WHERE user_id = ?
                ");
                $stmt->bind_param("ssssss", $name, $program, $email, $phone, $target_file, $user_id);
            } else {
                $stmt = $conn->prepare("
                    UPDATE user 
                    SET user_name = ?, 
                        user_program = ?, 
                        user_email = ?, 
                        user_phone = ? 
                    WHERE user_id = ?
                ");
                $stmt->bind_param("sssss", $name, $program, $email, $phone, $user_id);
            }

        } else {
            $stmt = $conn->prepare("
                UPDATE user 
                SET user_name = ?, 
                    user_program = ?, 
                    user_email = ?, 
                    user_phone = ? 
                WHERE user_id = ?
            ");
            $stmt->bind_param("sssss", $name, $program, $email, $phone, $user_id);
        }

        $stmt->execute();
        $stmt->close();
        $success_msg = "Profile updated successfully!";

        // 2. HANDLE CLUB REGISTRATION / UPDATE MEMBERSHIP
        if(isset($_POST['club_id'])){

            $join_club_id = trim($_POST['club_id']);

            // Check whether this student already has a membership record
            $check_member = $conn->prepare("
                SELECT club_id 
                FROM membership 
                WHERE stud_id = ?
            ");
            $check_member->bind_param("s", $user_id);
            $check_member->execute();
            $check_result = $check_member->get_result();

            if($check_result->num_rows > 0){

                $existing_membership = $check_result->fetch_assoc();
                $existing_club_id = $existing_membership['club_id'];

                // Only update if student chooses a different club
                if($existing_club_id != $join_club_id){

                    if ($join_club_id === "") {
                        // Remove current membership row if they selected "No Club Joined"
                        $stmt_join = $conn->prepare("DELETE FROM membership WHERE stud_id = ?");
                        $stmt_join->bind_param("s", $user_id);
                    } else {
                        $stmt_join = $conn->prepare("
                            UPDATE membership 
                            SET club_id = ?, 
                                committee_role = 'Member',
                                member_status = 'Active',
                                member_approval = 'Pending'
                            WHERE stud_id = ?
                        ");
                        $stmt_join->bind_param("ss", $join_club_id, $user_id);
                    }

                    if($stmt_join->execute()){
                        $success_msg = "Profile and Club Registration updated successfully!";
                    }
                    $stmt_join->close();
                }

            } else {

                // If student has no membership yet and picked a valid club, insert new membership record
                if ($join_club_id !== "") {
                    // Fix: Generate a random string layout since 'member_id' is a VARCHAR(10) Primary Key
                    $generated_member_id = "MB" . rand(100000, 999999);

                    $stmt_join = $conn->prepare("
                        INSERT INTO membership 
                        (member_id, stud_id, club_id, committee_role, member_status, member_approval) 
                        VALUES (?, ?, ?, 'Member', 'Active', 'Pending')
                    ");
                    $stmt_join->bind_param("sss", $generated_member_id, $user_id, $join_club_id);

                    if($stmt_join->execute()){
                        $success_msg = "Profile updated and Club Registration submitted successfully!";
                    }
                    $stmt_join->close();
                }
            }

            $check_member->close();
        }
    } catch (Exception $e) {
        // Catch system error outputs clear of success alerts
        $success_msg = "";
        $error_msg = "System Error: " . $e->getMessage();
    }
}

// ==========================================================================
// FETCH FRESH DATA FOR DISPLAY
// ==========================================================================

// Fetch user info
$stmt_user = $conn->prepare("
    SELECT user_name, user_email, user_phone, user_program, profile_photo 
    FROM user 
    WHERE user_id = ?
");
$stmt_user->bind_param("s", $user_id);
$stmt_user->execute();
$user_res = $stmt_user->get_result();
$user = $user_res->fetch_assoc();
$stmt_user->close();

if(!$user){
    die("User not found.");
}

$profile_photo = !empty($user['profile_photo']) ? $user['profile_photo'] : 'IMAGES/default.png';

// Fetch membership info: club + role
$stmt_membership = $conn->prepare("
    SELECT 
        m.club_id,
        c.club_name,
        m.committee_role,
        m.member_status,
        m.member_approval
    FROM membership m
    JOIN club c ON m.club_id = c.club_id
    WHERE m.stud_id = ?
");
$stmt_membership->bind_param("s", $user_id);
$stmt_membership->execute();
$membership_res = $stmt_membership->get_result();
$membership = $membership_res->fetch_assoc();
$stmt_membership->close();

if(!$membership){
    $membership = [
        'club_id' => '',
        'club_name' => 'No clubs joined',
        'committee_role' => 'None',
        'member_status' => 'None',
        'member_approval' => 'None'
    ];
}

// Fetch all available clubs for the dropdown
$all_clubs = [];

$res_clubs = $conn->query("
    SELECT club_id, club_name 
    FROM club 
    ORDER BY club_name ASC
");

if($res_clubs){
    while($row = $res_clubs->fetch_assoc()){
        $all_clubs[] = $row;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Profile</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link 
        href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" 
        rel="stylesheet"
    >

    <link rel="stylesheet" href="CSS/student_profile.css">

    <style>
        .club-dropdown {
            display: none; 
            width: 50%;
            padding: 8px 12px;
            border-radius: 8px;
            border: 1px solid #ccc;
            font-family: inherit;
            font-size: 14px;
            color: #4a5a6a;
            float: right;
            outline: none;
        }
    </style>
</head>

<body>

<div class="sidebar" style="background: linear-gradient(180deg, #FFC72C 0%, #E6B000 100%);">    
    <img src="IMAGES/logo-umpsa.png" alt="Logo" class="logo" onerror="this.src='IMAGES/logoump.jpg';">

    <div class="sidebar-title">
        FK Student Club & Event Management System
    </div>

    <ul>
        <li>
            <a href="student_dashboard.php">🏠 Dashboard Overview</a>
        </li>
        <li>
            <a href="student_profile.php" style="color: #3a7a5e; font-weight: 600;">👤Personal Profile</a>
        </li>
        <li>
            <a href="student_attendance.php">📷 Live QR Check-in</a>
        </li>
    </ul>
</div>

<div class="topbar">
    <div class="dropdown">
        <div class="profile-wrapper">
            <img 
                src="<?= htmlspecialchars($profile_photo) ?>" 
                alt="Profile Photo" 
                style="width:38px;height:38px;border-radius:50%;object-fit:cover;"
                class="profile-circle-img" 
                onerror="this.src='IMAGES/default.png';"
            >
            <span class="dropdown-icon">▼</span>
        </div>

        <div class="dropdown-content-top">
            <a href="logout.php">Logout</a>
        </div>
    </div>
</div>

<div class="content">
    <div class="profile-data">

        <h3>Student Profile</h3>

        <?php if(!empty($success_msg)): ?>
            <p class="alert alert-success" style="color: green; font-weight: 500; padding: 10px; background: #e8f5e9; border-radius: 8px;">
                ✅ <?= htmlspecialchars($success_msg) ?>
            </p>
        <?php endif; ?>

        <?php if(!empty($error_msg)): ?>
            <p class="alert alert-danger" style="color: red; font-weight: 500; padding: 10px; background: #ffebee; border-radius: 8px;">
                ❌ <?= htmlspecialchars($error_msg) ?>
            </p>
        <?php endif; ?>

        <form method="POST" action="" enctype="multipart/form-data">
            <div class="field photo-section">
                <label>Profile Photo:</label>

                <div class="profile-photo-box">
                    <img 
                        src="<?= htmlspecialchars($profile_photo) ?>" 
                        alt="Profile Photo" 
                        onerror="this.src='IMAGES/default.png';"
                    >
                    <span class="edit-icon photo-edit">✏️</span>
                    <input class="photo-input" type="file" name="profile_photo" accept="image/*">
                </div>
            </div>

            <div class="field">
                <label>Name:</label>
                <span class="field-value"><?= htmlspecialchars($user['user_name']) ?></span>
                <span class="edit-icon">✏️</span>
                <input 
                    class="edit-input" 
                    type="text" 
                    name="user_name" 
                    value="<?= htmlspecialchars($user['user_name']) ?>" 
                    required
                >
            </div>

            <div class="field">
                <label>Program:</label>
                <span class="field-value"><?= htmlspecialchars($user['user_program']) ?></span>
                <span class="edit-icon">✏️</span>

                <select class="edit-input" name="user_program" required style="display: none;">
                    <option value="">-- Select Program --</option>
                    <option value="BCY" <?= ($user['user_program'] == 'BCY') ? 'selected' : '' ?>>BCY</option>
                    <option value="BCS" <?= ($user['user_program'] == 'BCS') ? 'selected' : '' ?>>BCS</option>
                    <option value="BCM" <?= ($user['user_program'] == 'BCM') ? 'selected' : '' ?>>BCM</option>
                    <option value="BCN" <?= ($user['user_program'] == 'BCN') ? 'selected' : '' ?>>BCN</option>
                    <option value="POSTGRADUATE" <?= ($user['user_program'] == 'POSTGRADUATE') ? 'selected' : '' ?>>POSTGRADUATE</option>
                </select>
            </div>
            
            <div class="field">
                <label>Email:</label>
                <span class="field-value"><?= htmlspecialchars($user['user_email']) ?></span>
                <span class="edit-icon">✏️</span>
                <input 
                    class="edit-input" 
                    type="email" 
                    name="user_email" 
                    value="<?= htmlspecialchars($user['user_email']) ?>" 
                    required
                >
            </div>

            <div class="field">
                <label>Phone:</label>
                <span class="field-value"><?= htmlspecialchars($user['user_phone']) ?></span>
                <span class="edit-icon">✏️</span>
                <input 
                    class="edit-input" 
                    type="tel" 
                    name="user_phone" 
                    value="<?= htmlspecialchars($user['user_phone']) ?>" 
                    required
                >
            </div>

            <div class="field">
                <label>Club Name:</label>
                <span class="field-value"><?= htmlspecialchars($membership['club_name'] ?? '-- No Club Joined --') ?></span>
                <span class="edit-icon">✏️</span>

                <select name="club_id" class="edit-input club-dropdown">
                    <option value="" <?= empty($membership['club_id']) ? 'selected' : '' ?>>
                        -- No Club Joined --
                    </option>

                    <?php foreach ($all_clubs as $club): ?>
                        <option 
                            value="<?= htmlspecialchars($club['club_id']) ?>" 
                            <?= (!empty($membership['club_id']) && $membership['club_id'] == $club['club_id']) ? 'selected' : '' ?>
                        >
                            <?= htmlspecialchars($club['club_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="field">
                <label>Committee Role:</label>
                <span><?= htmlspecialchars($membership['committee_role']) ?></span>
            </div>

            <div class="field">
                <label>Membership Status:</label>
                <span><?= htmlspecialchars($membership['member_status']) ?></span>
            </div>

            <div class="field">
                <label>Approval Status:</label>
                <span>
                    <?php 
                        $approval = htmlspecialchars($membership['member_approval']);

                        if($approval === 'Pending'){
                            $badge_color = '#f0ad4e';
                        } elseif($approval === 'Approved' || $approval === 'Active'){
                            $badge_color = '#3a7a5e';
                        } else {
                            $badge_color = '#6a7a8a';
                        }
                    ?>

                    <span style="background: <?= $badge_color ?>20; color: <?= $badge_color ?>; padding: 4px 10px; border-radius: 6px; font-weight: 600; font-size: 12px;">
                        <?= $approval ?>
                    </span>
                </span>
            </div>

            <div class="save-button" style="margin-top:25px; text-align: right;">
                <button 
                    class="btn-primary" 
                    type="submit" 
                    style="background: linear-gradient(135deg, #3a7a5e, #2a5a4e); color: white; padding: 10px 25px; border: none; border-radius: 8px; cursor: pointer; font-weight: 600;"
                >
                    Save Changes
                </button>
            </div>

        </form>
    </div>
</div>

<div class="footer" style="text-align: center; padding: 20px; color: #8a9aaa; font-size: 13px; margin-left: 260px;">
    FK Student Club & Event Management System © 2026. All rights reserved.
</div>

<script>
document.querySelectorAll('.field').forEach(function(field){
    const pen = field.querySelector('.edit-icon');
    const value = field.querySelector('.field-value');
    const input = field.querySelector('.edit-input') || field.querySelector('.club-dropdown');

    if(pen && value && input){
        pen.addEventListener('click', function(){
            value.style.display = 'none';
            pen.style.display = 'none';
            input.style.display = 'block';
            
            if(input.tagName === 'SELECT') {
                if (typeof input.showPicker === 'function') {
                    input.showPicker();
                } else {
                    input.focus();
                    input.click();
                }
            } else {
                input.focus();
            }
        });
    }
});

const photoPen = document.querySelector('.photo-edit');
const photoInput = document.querySelector('.photo-input');

if(photoPen && photoInput){
    photoPen.addEventListener('click', function(){
        photoInput.click();
    });

    photoInput.addEventListener('change', function(){
        photoPen.style.display = 'inline-block';
    });
}
</script>

</body>
</html>