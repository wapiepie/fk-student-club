<?php
require_once __DIR__ . '/config.php';
session_start();

// 1. Enforce strict cache prevention headers
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

// 2. Set strict local timezone matching UMPSA / Malaysian server context
date_default_timezone_set('Asia/Kuala_Lumpur');

// 3. Securely verify student session authorization
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] == "Administrator") {
    header("Location: login.php"); 
    exit();
}

// 4. Establish Database Connection targeting 'fk_clubevent'
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$stud_id = $_SESSION['user_id'];
$checkin_msg = "";

// ==========================================================================
// SUBSYSTEM 1: AJAX ENDPOINT FOR JAVASCRIPT FETCH REQUEST (Slot Architecture)
// ==========================================================================
if (isset($_GET['ajax_get_event'])) {
    header('Content-Type: application/json');
    $token = $conn->real_escape_string(trim($_GET['ajax_get_event']));
    
    // Securely JOIN attendance_slot with event using the scanned randomized QR token string
    $stmt_evt = $conn->prepare("
        SELECT e.eventID, e.eventTitle, e.eventDateTime, s.start_time, s.end_time 
        FROM attendance_slot s
        JOIN event e ON s.eventID = e.eventID
        WHERE s.qr_token = ?
    ");
    $stmt_evt->bind_param("s", $token);
    $stmt_evt->execute();
    $res_evt = $stmt_evt->get_result();
    
    if ($res_evt->num_rows > 0) {
        $evt = $res_evt->fetch_assoc();
        $now = time();
        $slot_start = strtotime($evt['start_time']);
        $slot_end = strtotime($evt['end_time']);
        
        // STRICT BOUNDARY CHECK 1: Ensure check-in window has officially opened
        if ($now < $slot_start) {
            echo json_encode([
                "error" => "early", 
                "title" => $evt['eventTitle'], 
                "open_time" => date('d M Y, h:i A', $slot_start)
            ]);
            exit();
        }
        
        // STRICT BOUNDARY CHECK 2: Ensure check-in window has not expired
        if ($now > $slot_end) {
            echo json_encode([
                "error" => "closed", 
                "title" => $evt['eventTitle']
            ]);
            exit();
        }
        
        // Prevent duplicate check-ins for this specific event
        $stmt_dup = $conn->prepare("SELECT attendanceID FROM attendance WHERE eventID = ? AND stud_id = ?");
        $stmt_dup->bind_param("ss", $evt['eventID'], $stud_id);
        $stmt_dup->execute();
        $res_dup = $stmt_dup->get_result();
        
        if ($res_dup->num_rows > 0) {
            echo json_encode(["error" => "duplicate", "title" => $evt['eventTitle']]);
        } else {
            // Return variables securely back to JavaScript to execute client-side timeline calculations
            echo json_encode([
                "success" => true, 
                "eventID" => $evt['eventID'],
                "eventTitle" => $evt['eventTitle'],
                "eventDateTime" => $evt['eventDateTime']
            ]);
        }
        $stmt_dup->close();
    } else {
        echo json_encode(["error" => "notfound"]);
    }
    $stmt_evt->close();
    exit();
}

// ==========================================================================
// SUBSYSTEM 2: PROCESS FINAL SAVE REQUEST SUBMITTED BY JAVASCRIPT
// ==========================================================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['js_submit_save'])) {
    $event_id = $conn->real_escape_string($_POST['save_event_id']);
    $event_title = $_POST['save_event_title'];
    $status = $conn->real_escape_string($_POST['calc_status']);
    $points = (int)$conn->real_escape_string($_POST['calc_points']);
    
    $badge_color = "alert-success";
    if ($status == "Late") $badge_color = "alert-warning";
    elseif ($status == "Absent") $badge_color = "alert-danger";
    
    // Generate unique attendance instance ID
    $new_att_id = "ATT" . rand(1000, 9999);
    
    // Execute active database insertion adhering directly to native DB schema column spelling 'PiointsAwarded'
    $stmt_ins = $conn->prepare("INSERT INTO attendance (attendanceID, eventID, stud_id, CheckInDateTime, AttendanceStatus, PiointsAwarded) VALUES (?, ?, ?, NOW(), ?, ?)");
    $stmt_ins->bind_param("sssss", $new_att_id, $event_id, $stud_id, $status, $points);
    
    if ($stmt_ins->execute()) {
        // FIXED: Conditional check to correctly display positive vs negative scores inside notifications
        $points_prefix = ($points >= 0) ? '+' : '';
        $checkin_msg = "<div class='alert {$badge_color}'><b>Status: {$status}</b><br>Successfully recorded attendance for <b>" . htmlspecialchars($event_title) . "</b>! ({$points_prefix}{$points} Merit Points)</div>";
    } else {
        $checkin_msg = "<div class='alert alert-danger'>❌ Database error during check-in: " . $conn->error . "</div>";
    }
    $stmt_ins->close();
}

// --- Retrieve Student Basic Identity Details ---
$res_user = $conn->prepare("SELECT user_name FROM user WHERE user_id=?");
$res_user->bind_param("s", $stud_id);
$res_user->execute();
$res_user->bind_result($name);
$res_user->fetch();
$res_user->close();

// --- Fetch Recent Check-in Logs ---
$attendances = [];
$res_history = $conn->prepare("
    SELECT e.eventTitle, a.CheckInDateTime, a.AttendanceStatus, a.PiointsAwarded
    FROM attendance a
    JOIN event e ON a.eventID = e.eventID
    WHERE a.stud_id=?
    ORDER BY a.CheckInDateTime DESC
");
if ($res_history) {
    $res_history->bind_param("s", $stud_id);
    $res_history->execute();
    $res_history->bind_result($eventTitle, $checkInDate, $status, $points);
    while ($res_history->fetch()) {
        $attendances[] = [
            'eventTitle' => $eventTitle,
            'checkInDate' => $checkInDate,
            'status' => $status,
            'points' => (int)$points
        ];
    }
    $res_history->close();
}
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Live QR Attendance Check-in</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="CSS/student_dashboard.css">
    <script src="https://unpkg.com/html5-qrcode"></script>
    <style>
        /* Camera Interface Container Styling */
        #reader {
            width: 100%;
            max-width: 400px;
            margin: 0 auto 20px auto;
            border-radius: 12px;
            overflow: hidden;
            border: 2px solid #3a7a5e;
            display: none; /* Hidden until toggled */
            background: #000;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }
        .btn-cam {
            background: linear-gradient(135deg, #2c3e50, #1a252f);
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            margin-bottom: 20px;
            display: inline-block;
            transition: all 0.2s ease;
        }
        .btn-cam:hover { transform: translateY(-2px); }
    </style>
</head>
<body>

<div class="sidebar">
    <img src="IMAGES/logo-umpsa.png" class="logo" alt="Logo" onerror="this.src='IMAGES/logoump.jpg';">
    <div class="sidebar-title">FK Student Club & Event Management System</div>
    <ul>
        <li><a href="student_dashboard.php">🏠 Dashboard Overview</a></li>
        <li><a href="student_profile.php">👤 Personal Profile</a></li>
        <li><a href="student_attendance.php" style="color: #3a7a5e; font-weight: 600;">📷 Live QR Check-in</a></li>
        
        
    </ul>
</div>

<div class="topbar">
    <div class="dropdown">
        <div class="profile-wrapper">
            <div class="profile-circle"><?php echo strtoupper(!empty($name) ? $name[0] : 'U'); ?></div>
            <span class="dropdown-icon">▼</span>
        </div>
        <div class="dropdown-content-top">
            <a href="logout.php">Secure Logout</a>
        </div>
    </div>
</div>

<div class="content">
    <div class="profile-data">
        
        <h3 style="margin-top: 0;">📷 Live QR Attendance Check-in</h3>
        
        <div id="jsNotificationArea"><?php if (!empty($checkin_msg)) echo $checkin_msg; ?></div>
        
        <div class="qr-card">
            <button type="button" id="btnStartCamera" class="btn-cam">📷 Open Camera Scanner</button>
            <div id="reader"></div>

            <p style="font-size: 13px; color: #5a6e7c; margin-top: 0;">Scan an Event QR Code using your camera or enter the secure token below.</p>
            
            <form id="scannerForm">
                <input type="text" id="eventInputToken" placeholder="e.g., ATT_a1b2c3d4e5" required autocomplete="off"><br>
                <button type="submit">Verify Attendance</button>
            </form>
        </div>

        <form id="hiddenSubmitForm" method="POST" action="student_attendance.php" style="display: none;">
            <input type="hidden" name="save_event_id" id="hiddenEventId">
            <input type="hidden" name="save_event_title" id="hiddenEventTitle">
            <input type="hidden" name="calc_status" id="hiddenCalcStatus">
            <input type="hidden" name="calc_points" id="hiddenCalcPoints">
            <input type="hidden" name="js_submit_save" value="1">
        </form>

        <h3>My Attendance History:</h3>
        <?php if (empty($attendances)): ?>
            <p class="no-data">No attendance records found</p>
        <?php else: ?>
            <ul>
                <?php foreach ($attendances as $att): ?>
                    <?php
                        $badgeClass = 'status-present';
                        $status_lower = strtolower($att['status']);
                        if ($status_lower == 'late') $badgeClass = 'status-late';
                        elseif ($status_lower == 'absent') $badgeClass = 'status-absent';
                    ?>
                    <li>
                        <strong><?php echo htmlspecialchars($att['eventTitle']); ?></strong> 
                        <span style="color: #8a9aaa; font-size: 13px;">(<?php echo date('d M Y, h:i A', strtotime($att['checkInDate'])); ?>)</span>
                        <span class="status-badge <?php echo $badgeClass; ?>"><?php echo htmlspecialchars($att['status']); ?></span> 
                        
                        <!-- FIXED: Removed the hardcoded plus sign and added status calculation color updates -->
                        <span style="font-weight: 600; float: right; color: <?= ($att['points'] < 0) ? '#d9534f' : '#2c3e4e'; ?>;">
                            <?php echo ($att['points'] >= 0 ? '+' : '') . $att['points']; ?> pts
                        </span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

    </div>
</div>

<div class="footer">
    FK Student Club & Event Management System © 2026. All rights reserved.
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const btnStartCamera = document.getElementById('btnStartCamera');
    const readerDiv = document.getElementById('reader');
    const targetInput = document.getElementById('eventInputToken');
    const notificationArea = document.getElementById('jsNotificationArea');
    const scannerForm = document.getElementById('scannerForm');
    
    let html5QrcodeScanner = null;

    // --- Webcam Interface Execution Logic ---
    btnStartCamera.addEventListener('click', function() {
        if (readerDiv.style.display === "block") {
            if (html5QrcodeScanner) {
                html5QrcodeScanner.clear();
            }
            readerDiv.style.display = "none";
            btnStartCamera.innerHTML = "📷 Open Camera Scanner";
            btnStartCamera.style.background = "linear-gradient(135deg, #2c3e50, #1a252f)";
        } else {
            readerDiv.style.display = "block";
            btnStartCamera.innerHTML = "🛑 Turn Off Camera Scanner";
            btnStartCamera.style.background = "#e74c3c";
            
            html5QrcodeScanner = new Html5QrcodeScanner(
                "reader", 
                { fps: 10, qrbox: { width: 250, height: 250 } }, 
                false
            );
            
            html5QrcodeScanner.render(onScanSuccess, onScanFailure);
        }
    });

    function onScanSuccess(decodedText, decodedResult) {
        html5QrcodeScanner.clear();
        readerDiv.style.display = "none";
        btnStartCamera.innerHTML = "📷 Open Camera Scanner";
        btnStartCamera.style.background = "linear-gradient(135deg, #2c3e50, #1a252f)";

        targetInput.value = decodedText;
        processTokenSubmission(decodedText);
    }

    function onScanFailure(error) {
        // Background loop continuously checks camera frames silently
    }

    // --- Core Data Verification Form Execution Logic ---
    scannerForm.addEventListener('submit', function(e) {
        e.preventDefault();
        processTokenSubmission(targetInput.value.trim());
    });

    function processTokenSubmission(token) {
        if (!token) return;
        notificationArea.innerHTML = "";
        
        // Securely pass scanned string to query the linked attendance_slot table
        fetch('student_attendance.php?ajax_get_event=' + encodeURIComponent(token))
        .then(response => response.json())
        .then(data => {
            // Natively intercept slot lifecycle flags and output immediate dynamic feedback alerts
            if (data.error === "notfound") {
                notificationArea.innerHTML = "<div class='alert alert-danger'>❌ Check-in Failed: Unrecognized QR Token. Ensure scanning source maps to an operational instance.</div>";
                targetInput.value = "";
                return;
            } else if (data.error === "early") {
                notificationArea.innerHTML = "<div class='alert alert-warning'>⚠️ Verification Denied: The check-in slot for <b>" + data.title + "</b> is not open yet. (Opens at: <b>" + data.open_time + "</b>)</div>";
                targetInput.value = "";
                return;
            } else if (data.error === "closed") {
                notificationArea.innerHTML = "<div class='alert alert-danger'>❌ Verification Denied: The check-in slot for <b>" + data.title + "</b> has expired.</div>";
                targetInput.value = "";
                return;
            } else if (data.error === "duplicate") {
                notificationArea.innerHTML = "<div class='alert alert-warning'>⚠️ Check-in Rejected: You have already verified attendance for <b>" + data.title + "</b>.</div>";
                targetInput.value = "";
                return;
            }
            
            // LECTURER REQUIREMENT: Pure JavaScript Timeline Integration Logic
            const eventTimeStr = data.eventDateTime.replace(/-/g, '/'); 
            const scheduledTimestamp = new Date(eventTimeStr).getTime();
            const currentTimestamp = new Date().getTime();
            
            const diffMinutes = (currentTimestamp - scheduledTimestamp) / (1000 * 60);
            
            let assignedStatus = "Present";
            let assignedPoints = 10;
            
            if (diffMinutes <= 15) {
                assignedStatus = "Present";
                assignedPoints = 10;
            } else if (diffMinutes <= 60) {
                assignedStatus = "Late";
                assignedPoints = 5;
            } else {
                assignedStatus = "Absent";
                assignedPoints = -10;
            }
            
            // Populate calculated variables straight into target submission inputs
            document.getElementById('hiddenEventId').value = data.eventID;
            document.getElementById('hiddenEventTitle').value = data.eventTitle;
            document.getElementById('hiddenCalcStatus').value = assignedStatus;
            document.getElementById('hiddenCalcPoints').value = assignedPoints;
            
            // Execute automated form post to persist tracked state natively
            document.getElementById('hiddenSubmitForm').submit();
        })
        .catch(err => {
            notificationArea.innerHTML = "<div class='alert alert-danger'>❌ Network Error: Unable to communicate with the verification server.</div>";
        });
    }
});
</script>
</body>
</html>