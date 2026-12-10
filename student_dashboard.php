<?php
require_once __DIR__ . '/config.php';
session_start();

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

// Enforce strict student validation boundary access restrictions
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== "Student") {
    header("Location: login.php"); 
    exit();
}

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$stud_id = $_SESSION['user_id'];
$event_msg = "";

// ==========================================================================
// EVENT REGISTRATION / CANCELLATION LOGIC (WITH CAPACITY CHECKS)
// ==========================================================================
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    
    if (isset($_POST['register_event'])) {
        $event_id = $conn->real_escape_string($_POST['event_id']);
        
        // 1. Fetch capacity limit alongside total occupied counts dynamically
        $cap_stmt = $conn->prepare("
            SELECT e.capacity, COUNT(er.registrationID) AS registered_count 
            FROM event e 
            LEFT JOIN event_registration er ON e.eventID = er.eventID 
            WHERE e.eventID = ?
            GROUP BY e.eventID
        ");
        $cap_stmt->bind_param("s", $event_id);
        $cap_stmt->execute();
        $cap_stmt->bind_result($max_capacity, $current_registered);
        $cap_stmt->fetch();
        $cap_stmt->close();

        // 2. ENFORCE CHECK: Stop registration if capacity is 0 or completely full
        if ($max_capacity !== null && $current_registered >= $max_capacity) {
            $_SESSION['event_msg'] = "<div class='alert alert-danger' style='color: red; background: #ffebee; padding: 10px; border-radius: 8px; font-weight: 500; margin-bottom: 15px;'>❌ Registration rejected: This event has reached its maximum capacity (Limit: " . (int)$max_capacity . ")!</div>";
        } else {
            // Anti-Duplicate Check
            $check_stmt = $conn->prepare("SELECT registrationID FROM event_registration WHERE stud_id=? AND eventID=?");
            $check_stmt->bind_param("ss", $stud_id, $event_id);
            $check_stmt->execute();
            $check_stmt->store_result();
            
            if ($check_stmt->num_rows > 0) {
                $_SESSION['event_msg'] = "<div class='alert alert-warning' style='color: #856404; background: #fff3cd; padding: 10px; border-radius: 8px; font-weight: 500; margin-bottom: 15px;'>⚠️ You are already registered for this event!</div>";
            } else {
                $reg_id = 'REG' . rand(10000, 99999); 
                $stmt = $conn->prepare("INSERT INTO event_registration (registrationID, stud_id, eventID, RegistrationDate) VALUES (?, ?, ?, NOW())");
                $stmt->bind_param("sss", $reg_id, $stud_id, $event_id);
                
                if ($stmt->execute()) {
                    $_SESSION['event_msg'] = "<div class='alert alert-success' style='color: green; background: #e8f5e9; padding: 10px; border-radius: 8px; font-weight: 500; margin-bottom: 15px;'>✅ Successfully registered for the event!</div>";
                } else {
                    $_SESSION['event_msg'] = "<div class='alert alert-danger' style='color: red; padding: 10px;'>❌ Registration failed: " . $conn->error . "</div>";
                }
                $stmt->close();
            }
            $check_stmt->close();
        }
        
        header("Location: student_dashboard.php");
        exit();
    }
    
    if (isset($_POST['cancel_event'])) {
        $event_id = $conn->real_escape_string($_POST['event_id']);
        $stmt = $conn->prepare("DELETE FROM event_registration WHERE stud_id=? AND eventID=?");
        $stmt->bind_param("ss", $stud_id, $event_id);
        
        if ($stmt->execute()) {
            $_SESSION['event_msg'] = "<div class='alert alert-warning' style='color: #856404; background: #fff3cd; padding: 10px; border-radius: 8px; font-weight: 500; margin-bottom: 15px;'>⚠️ Your registration has been cancelled.</div>";
        }
        $stmt->close();
        
        header("Location: student_dashboard.php");
        exit();
    }
}

if (isset($_SESSION['event_msg'])) {
    $event_msg = $_SESSION['event_msg'];
    unset($_SESSION['event_msg']);
}

// ==========================================================================
// DATA FETCHING ENGINE
// ==========================================================================
$res = $conn->prepare("SELECT user_name, user_program, user_email, user_phone, profile_photo FROM user WHERE user_id=?");
$res->bind_param("s", $stud_id);
$res->execute();
$res->bind_result($name, $program, $email, $phone, $profile_photo_db);
$res->fetch();
$res->close();

$profile_photo = !empty($profile_photo_db) ? $profile_photo_db : 'IMAGES/default.png';

$membership_res = $conn->query("SELECT club_name, committee_members FROM club WHERE member_id='$stud_id'");
if ($membership_res && $membership_res->num_rows > 0) {
    $membership = $membership_res->fetch_assoc();
} else {
    $membership = ['club_name' => 'No clubs joined', 'committee_members' => 'None'];
}

$clubs = [];
$res = $conn->prepare("SELECT c.club_name, m.committee_role FROM membership m JOIN club c ON m.club_id = c.club_id WHERE m.stud_id=?");
$res->bind_param("s", $stud_id);
$res->execute();
$res->bind_result($club_name, $committee_role);
while ($res->fetch()) {
    $clubs[] = ['club_name' => $club_name, 'committee_role' => $committee_role ?? 'Member'];
}
$res->close();

// Included 'Absent' tracking parameters securely within core sum equations
$queryTotal = $conn->prepare("SELECT SUM(CAST(PiointsAwarded AS SIGNED)) FROM attendance WHERE stud_id = ? AND AttendanceStatus IN ('Present', 'Late', 'Volunteer', 'Absent')");
$queryTotal->bind_param("s", $stud_id);
$queryTotal->execute();
$queryTotal->bind_result($total_points_db);
$queryTotal->fetch();
$total_points = $total_points_db ? (int)$total_points_db : 0;
$queryTotal->close();

$attendances = [];
$res = $conn->prepare("SELECT e.eventTitle, a.CheckInDateTime, a.AttendanceStatus, a.PiointsAwarded FROM attendance a JOIN event e ON a.eventID = e.eventID WHERE a.stud_id=? ORDER BY a.CheckInDateTime DESC");
$res->bind_param("s", $stud_id);
$res->execute();
$res->bind_result($eventTitle, $checkInDate, $status, $points);
while ($res->fetch()) {
    $attendances[] = ['eventTitle' => $eventTitle, 'checkInDate' => $checkInDate, 'status' => $status, 'points' => (int)$points];
}
$res->close();

// Included 'Absent' calculation modifiers to keep rank badges fully synchronized
$rank_query = $conn->prepare("
    SELECT COUNT(*) + 1 AS my_rank 
    FROM (
        SELECT SUM(CAST(a.PiointsAwarded AS SIGNED)) AS total_pts 
        FROM attendance a
        JOIN user u ON a.stud_id = u.user_id 
        WHERE a.AttendanceStatus IN ('Present', 'Late', 'Volunteer', 'Absent') 
        GROUP BY a.stud_id
    ) AS all_scores 
    WHERE total_pts > ?
");
$rank_query->bind_param("i", $total_points);
$rank_query->execute();
$rank_query->bind_result($my_rank);
$rank_query->fetch();
$rank_query->close();

$events = [];
$res = $conn->prepare("SELECT e.eventID, e.eventTitle, e.eventDateTime FROM event_registration er JOIN event e ON er.eventID = e.eventID WHERE er.stud_id=? AND e.eventDateTime >= NOW() ORDER BY e.eventDateTime ASC");
if ($res) {
    $res->bind_param("s", $stud_id);
    $res->execute();
    $res->bind_result($reg_eventID, $eventTitle, $eventDateTime);
    while ($res->fetch()) {
        $events[] = ['eventID' => $reg_eventID, 'eventTitle' => $eventTitle, 'eventDateTime' => $eventDateTime];
    }
    $res->close();
}

// Included 'Absent' criteria configurations into top university high-scorer leaderboard
$leaderboard = [];
$queryLeaderboard = "SELECT u.user_id AS stud_id, u.user_name, SUM(CAST(a.PiointsAwarded AS SIGNED)) AS accumulated_points FROM attendance a JOIN user u ON a.stud_id = u.user_id WHERE a.AttendanceStatus IN ('Present', 'Late', 'Volunteer', 'Absent') GROUP BY a.stud_id ORDER BY accumulated_points DESC LIMIT 10";
$resLeaderboard = $conn->query($queryLeaderboard);
if ($resLeaderboard) {
    while ($row = $resLeaderboard->fetch_assoc()) {
        $leaderboard[] = $row;
    }
}

$available_events = [];
$resAvailable = $conn->prepare("SELECT eventID, eventTitle, eventDateTime, venue FROM event WHERE eventDateTime >= NOW() ORDER BY eventDateTime ASC");
$resAvailable->execute();
$resAvailable->bind_result($av_eventID, $av_eventTitle, $av_eventDateTime, $av_venue);
while ($resAvailable->fetch()) {
    $available_events[] = ['eventID' => $av_eventID, 'eventTitle' => $av_eventTitle, 'eventDateTime' => $av_eventDateTime, 'venue' => $av_venue ?? 'TBA'];
}
$resAvailable->close();
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Dashboard Overview</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="CSS/student_dashboard.css">
    <style>
        .points-card { background: linear-gradient(135deg, #1a2a3a, #2c3e4e); color: white; padding: 25px 30px; border-radius: 15px; margin-bottom: 30px; box-shadow: 0 5px 15px rgba(0,0,0,0.1); }
        .points-content { display: flex; justify-content: space-between; align-items: center; }
        .points-content h3 { color: white !important; margin: 0 0 5px 0 !important; padding: 0 !important; border: none !important; font-size: 20px; }
        .points-content h3::after { display: none; }
        .points-content p { color: #bac7d5; font-size: 14px; margin: 0; }
        .points-number { font-size: 36px; font-weight: 700; color: #3a7a5e; background: white; padding: 10px 30px; border-radius: 12px; text-align: center; line-height: 1.2; box-shadow: 0 4px 10px rgba(0,0,0,0.1); }
        .points-number span { display: block; font-size: 12px; color: #5a6e7c; font-weight: 600; text-transform: uppercase; }
        .my-rank-badge { margin-top: 12px; text-align: center; background: rgba(255,255,255,0.1); padding: 6px 12px; border-radius: 8px; font-size: 13px; color: #bac7d5; border: 1px solid rgba(255,255,255,0.2); }
        .my-rank-badge strong { color: #f1c40f; font-size: 15px; margin-left: 5px; }
        .profile-flex { display: flex; justify-content: space-between; align-items: flex-start; }
        .profile-info { flex: 1; }
        .profile-image-container { margin-left: 20px; display: flex; justify-content: center; align-items: center; padding-top: 10px; }
        .event-table { width: 100%; border-collapse: collapse; margin-top: 15px; font-size: 14px; }
        .event-table th, .event-table td { padding: 12px 15px; text-align: left; border-bottom: 1px solid #e1e8ed; }
        .event-table th { background: #f9fafc; color: #2c3e4e; font-weight: 600; }
        .highlight-row { background-color: #e8f5e9; font-weight: 600; }
        .badge-you { background: #3a7a5e; color: white; padding: 2px 8px; border-radius: 4px; font-size: 11px; margin-left: 8px; font-weight: bold; }
        .action-btn { padding: 8px 14px; border: none; border-radius: 6px; font-size: 12px; font-weight: 600; cursor: pointer; color: white; transition: all 0.2s ease; }
        .register-btn { background: #3a7a5e; }
        .register-btn:hover { background: #2a5a4e; transform: translateY(-1px); }
        .cancel-btn { background: #e74c3c; }
        .cancel-btn:hover { background: #c0392b; transform: translateY(-1px); }
    </style>
</head>
<body>

<div class="sidebar">
    <img src="IMAGES/logo-umpsa.png" class="logo" alt="Logo" onerror="this.src='IMAGES/logoump.jpg';">
    <div class="sidebar-title">FK Student Club & Event Management System</div>
    <ul>
        <li><a href="student_dashboard.php" style="color: #3a7a5e; font-weight: 600;">🏠 Dashboard Overview</a></li>
        <li><a href="student_profile.php">👤 Personal Profile</a></li>
        <li><a href="student_attendance.php">📷 Live QR Check-in</a></li>
        
    </ul>
</div>

<div class="topbar">
    <div class="dropdown">
        <div class="profile-wrapper">
            <img src="<?= htmlspecialchars($profile_photo) ?>" alt="Profile" style="width:38px;height:38px;border-radius:50%;object-fit:cover;margin-right:8px;" onerror="this.src='IMAGES/default.png';">
            <span class="dropdown-icon">▼</span>
        </div>
        <div class="dropdown-content-top">
            <a href="logout.php">Secure Logout</a>
        </div>
    </div>
</div>

<div class="content">
    
    <div class="profile-data profile-flex">
        <div class="profile-info">
            <h3 style="margin-top: 0;">Student Dashboard Overview</h3>
            <div class="field"><label>Full Name:</label><span><?php echo htmlspecialchars($name); ?></span></div>
            <div class="field"><label>Academic Program:</label><span><?php echo htmlspecialchars($program); ?></span></div>
            <div class="field"><label>Email Address:</label><span><?php echo htmlspecialchars($email); ?></span></div>
            <div class="field"><label>Phone Number:</label><span><?php echo htmlspecialchars($phone); ?></span></div>
        </div>
        <div class="profile-image-container">
            <img src="<?= htmlspecialchars($profile_photo) ?>" alt="Profile Photo" style="width:110px;height:110px;border-radius:50%;object-fit:cover;box-shadow: 0 4px 15px rgba(0,0,0,0.1);" onerror="this.src='IMAGES/default.png';">
        </div>
    </div>

    <div class="profile-data points-card">
        <div class="points-content">
            <div>
                <h3>Total Accumulated Merit Points</h3>
                <p>Your current participation score and standing</p>
            </div>
            <div>
                <div class="points-number">
                    <?php echo $total_points; ?>
                    <span>Points</span>
                </div>
                <div class="my-rank-badge">
                    University Rank: <strong>#<?php echo $my_rank; ?></strong>
                </div>
            </div>
        </div>
    </div>

    <div class="profile-data">
        <h3>🏆 Top Outstanding Participants</h3>
        <table class="event-table">
            <tr>
                <th style="text-align: center; width: 60px;">Rank</th>
                <th>Student ID</th>
                <th>Full Name</th>
                <th style="text-align: center;">Total Points</th>
            </tr>
            <?php if (empty($leaderboard)): ?>
                <tr>
                    <td colspan="4" style="text-align: center; color: #8a9aaa; font-style: italic; padding: 20px;">No participation records available.</td>
                </tr>
            <?php else: ?>
                <?php 
                $rank_counter = 1;
                $display_rank = 1;
                $previous_points = null;

                foreach ($leaderboard as $student): 
                    $is_current_user = ($student['stud_id'] === $stud_id);
                    $row_class = $is_current_user ? "highlight-row" : "";

                    if ($previous_points !== null && $student['accumulated_points'] < $previous_points) {
                        $display_rank = $rank_counter;
                    }
                ?>
                    <tr class="<?php echo $row_class; ?>">
                        <td style="text-align: center; color: #2c3e4e; font-weight: bold;">#<?php echo $display_rank; ?></td>
                        <td><?php echo htmlspecialchars($student['stud_id']); ?></td>
                        <td>
                            <?php echo htmlspecialchars($student['user_name']); ?>
                            <?php if ($is_current_user): ?>
                                <span class="badge-you">YOU</span>
                            <?php endif; ?>
                        </td>
                        <td style="text-align: center; color: #3a7a5e; font-weight: bold;"><?php echo $student['accumulated_points']; ?></td>
                    </tr>
                <?php 
                    $previous_points = $student['accumulated_points'];
                    $rank_counter++;
                endforeach; 
                ?>
            <?php endif; ?>
        </table>
    </div>

    <div class="profile-data">
        <h3>📅 Available Events Registration</h3>
        <?php if (!empty($event_msg)) echo $event_msg; ?>
        <table class="event-table">
            <tr>
                <th>Event Title</th>
                <th>Scheduled Date</th>
                <th>Venue</th>
                <th style="text-align: center;">Action</th>
            </tr>
            <?php if(empty($available_events)): ?>
                <tr>
                    <td colspan="4" style="text-align: center; color: #8a9aaa; font-style: italic; padding: 20px;">No upcoming events available for registration.</td>
                </tr>
            <?php else: ?>
                <?php foreach($available_events as $ev): ?>
                    <?php
                        $is_registered = false;
                        foreach ($events as $reg_ev) {
                            if ((string)$reg_ev['eventID'] === (string)$ev['eventID']) {
                                $is_registered = true;
                                break;
                            }
                        }
                    ?>
                    <tr>
                        <td style="font-weight: 500; color: #2c3e4e;"><?php echo htmlspecialchars($ev['eventTitle']); ?></td>
                        <td><?php echo date('d M Y, h:i A', strtotime($ev['eventDateTime'])); ?></td>
                        <td><?php echo htmlspecialchars($ev['venue']); ?></td>
                        <td style="text-align: center;">
                            <form method="post" style="margin: 0;">
                                <input type="hidden" name="event_id" value="<?php echo htmlspecialchars($ev['eventID']); ?>">
                                <?php if ($is_registered): ?>
                                    <button type="submit" name="cancel_event" class="action-btn cancel-btn">Cancel Registration</button>
                                <?php else: ?>
                                    <button type="submit" name="register_event" class="action-btn register-btn">Register Now</button>
                                <?php endif; ?>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </table>
    </div>

    <div class="profile-data">
        <h3>Upcoming Registered Events:</h3>
        <?php if (empty($events)): ?>
            <p class="no-data" style="background: #f9fafc; color: #8a9aaa; text-align: center; padding: 15px; border-radius: 12px; font-style: italic;">No upcoming events scheduled</p>
        <?php else: ?>
            <ul style="list-style: none; padding: 0; margin: 0;">
                <?php foreach ($events as $e): ?>
                    <li style="position: relative; padding: 12px 20px 12px 45px; background: #f9fafc; border-radius: 8px; margin-bottom: 8px;">
                        <div style="display: flex; align-items: center; justify-content: space-between; gap: 15px;">
                            <div style="font-weight: 600; color: #2c3e4e; flex: 1; word-break: break-word;">
                                <?php echo htmlspecialchars($e['eventTitle']); ?>
                            </div>
                            <div style="color: #5a6e7c; font-size: 13px; white-space: nowrap;">
                                🕒 <?php echo date('d M Y, h:i A', strtotime($e['eventDateTime'])); ?>
                            </div>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>

    <div class="profile-data">
        <h3>Clubs Joined:</h3>
        <?php if (empty($clubs)): ?>
            <p class="no-data" style="background: #f9fafc; color: #8a9aaa; text-align: center; padding: 15px; border-radius: 12px; font-style: italic;">No clubs joined yet</p>
        <?php else: ?>
            <ul style="list-style: none; padding: 0; margin: 0;">
                <?php foreach ($clubs as $club): ?>
                    <li style="position: relative; padding: 12px 20px 12px 45px; background: #f9fafc; border-radius: 8px; margin-bottom: 8px;">
                        <div style="display: flex; justify-content: space-between; align-items: center; gap: 15px;">
                            <span style="flex: 1; word-break: break-word; font-weight: 600; color: #2c3e4e;">
                                <?php echo htmlspecialchars($club['club_name']); ?>
                            </span>
                            <strong style="white-space: nowrap; color: #3a7a5e; font-size: 14px;">
                                <?php echo htmlspecialchars($club['committee_role']); ?>
                            </strong>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>

    <div class="profile-data">
        <h3>My Attendance History:</h3>
        <?php if (empty($attendances)): ?>
            <p class="no-data" style="background: #f9fafc; color: #8a9aaa; text-align: center; padding: 15px; border-radius: 12px; font-style: italic;">No attendance records found</p>
        <?php else: ?>
            <ul style="list-style: none; padding: 0; margin: 0;">
                <?php foreach ($attendances as $att): ?>
                    <?php
                        $badgeClass = 'status-present';
                        $status_lower = strtolower($att['status']);
                        
                        if ($status_lower == 'late') {
                            $badgeClass = 'status-late';
                        } elseif ($status_lower == 'absent') {
                            $badgeClass = 'status-absent';
                        } elseif ($status_lower == 'volunteer') {
                            $badgeClass = 'status-volunteer';
                        }
                    ?>
                    <li style="position: relative; padding: 12px 20px 12px 45px; background: #f9fafc; border-radius: 8px; margin-bottom: 8px;">
                        <div style="display: flex; align-items: center; justify-content: space-between; gap: 15px;">
                            <div style="flex: 1; word-break: break-word;">
                                <strong style="color: #2c3e4e;"><?php echo htmlspecialchars($att['eventTitle']); ?></strong> 
                                <span style="color: #8a9aaa; font-size: 12px; margin-left: 8px; white-space: nowrap;">(<?php echo date('d M Y, h:i A', strtotime($att['checkInDate'])); ?>)</span>
                                <span class="status-badge <?php echo $badgeClass; ?>" style="padding: 3px 8px; border-radius: 4px; font-size: 11px; font-weight: 600; margin-left: 10px; white-space: nowrap;"><?php echo htmlspecialchars($att['status']); ?></span> 
                            </div>
                            <span style="font-weight: 600; color: <?= ($att['points'] < 0) ? '#d9534f' : '#3a7a5e'; ?>; white-space: nowrap;">
                                <?php echo ($att['points'] >= 0 ? '+' : '') . $att['points']; ?> pts
                            </span>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>

</div>

<div class="footer" style="text-align: center; padding: 20px; color: #8a9aaa; margin-left: 260px;">
    FK Student Club & Event Management System © 2026. All rights reserved.
</div>

</body>
</html>