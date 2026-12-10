<?php
require_once __DIR__ . '/config.php';
// 1. Force error trace tracking to explicitly reveal background errors
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();

// EMBEDDED CONNECTOR: Bypasses the missing file error completely
$host = DB_HOST;
$db_user = DB_USER;  
$db_pass = DB_PASS;    
$db_name = DB_NAME; 

$link = mysqli_connect($host, $db_user, $db_pass, $db_name);

if (!$link) {
    die("<h3>Database Connection Interruption</h3><p>System Error message: " . mysqli_connect_error() . "</p>");
}

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

// 2. Fallback session validation layer to let you view the template during tests
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// Capture incoming filtered data criteria safely
$selectedClub = isset($_GET['clubFilter']) ? mysqli_real_escape_string($link, $_GET['clubFilter']) : 'all';
$selectedSem  = isset($_GET['semFilter']) ? mysqli_real_escape_string($link, $_GET['semFilter']) : 'sem2';

// Set academic semester datetime range constraints
$dateCondition = "";
$semName = "Semester II 2025/2026";
if ($selectedSem == 'sem1') {
    $dateCondition = " AND e.eventDateTime BETWEEN '2025-07-01 00:00:00' AND '2025-12-31 23:59:59' ";
    $semName = "Semester I 2025/2026";
} else {
    $dateCondition = " AND e.eventDateTime BETWEEN '2026-01-01 00:00:00' AND '2026-06-30 23:59:59' ";
}

// Typecast clean matching for structural data queries
$clubCondition = "";
if ($selectedClub !== 'all') {
    $clubCondition = " AND CONVERT(e.club_id, SIGNED) = CONVERT('$selectedClub', SIGNED) ";
}

// Fetch the targeted club name if filtered down
$clubHeaderName = "All Active Campus Organizations";
if($selectedClub !== 'all') {
    $clubQuery = mysqli_query($link, "SELECT club_name FROM club WHERE CONVERT(club_id, SIGNED) = CONVERT('$selectedClub', SIGNED)");
    if($clubQuery && $cRow = mysqli_fetch_assoc($clubQuery)) {
        $clubHeaderName = $cRow['club_name'];
    }
}

// 1. QUERY: Top Participants (Students checking in with QR)
$queryTopStudents = "
    SELECT u.user_id AS stud_id, u.user_name, u.user_program, SUM(CAST(a.PiointsAwarded AS SIGNED)) AS accumulated_points
    FROM attendance a
    JOIN user u ON CONVERT(a.stud_id USING utf8mb4) = CONVERT(u.user_id USING utf8mb4)
    JOIN event e ON CONVERT(a.eventID USING utf8mb4) = CONVERT(e.eventID USING utf8mb4)
    WHERE a.AttendanceStatus IN ('Present', 'Late', 'Volunteer') $dateCondition $clubCondition
    GROUP BY u.user_id
    ORDER BY accumulated_points DESC
    LIMIT 15
";
$resTopStudents = mysqli_query($link, $queryTopStudents);

if (!$resTopStudents) {
    die("<h3>SQL Failure in Query 1 (Top Students Ranking)</h3><p>System Error message: " . mysqli_error($link) . "</p>");
}

// 2. QUERY: Top Committee Groups (Based on total events organized)
$queryTopCommittees = "
    SELECT c.club_name, GROUP_CONCAT(DISTINCT CONCAT(u.user_name, ' (', cm.committee_role, ')') SEPARATOR ', ') AS committee_members, COUNT(DISTINCT e.eventID) AS total_events_held
    FROM club c
    JOIN event e ON CONVERT(c.club_id, SIGNED) = CONVERT(e.club_id, SIGNED)
    LEFT JOIN committe cm ON CONVERT(c.club_id, SIGNED) = CONVERT(cm.club_id, SIGNED)
    LEFT JOIN user u ON CONVERT(cm.user_id USING utf8mb4) = CONVERT(u.user_id USING utf8mb4)
    WHERE 1=1 $dateCondition $clubCondition
    GROUP BY c.club_id
    ORDER BY total_events_held DESC
";
$resTopCommittees = mysqli_query($link, $queryTopCommittees);

if (!$resTopCommittees) {
    die("<h3>SQL Failure in Query 2 (Committee Rankings Matrix)</h3><p>System Error message: " . mysqli_error($link) . "</p>");
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Faculty Engagement Standings Report</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="CSS/admin_dashboard.css">
    <style>
        body { font-family: 'Poppins', sans-serif; background-color: #f5f7fa; color: #2c3e4e; margin: 0; }
        .report-container { background: white; padding: 40px; border-radius: 16px; box-shadow: 0 10px 30px rgba(0,0,0,0.03); border: 1px solid #e1e8ed; margin-top: 15px; }
        .header-section { border-bottom: 3px double #3a7a5e; padding-bottom: 20px; margin-bottom: 35px; text-align: center; }
        .header-section h2 { margin: 0 0 10px 0; color: #1a2a3a; font-size: 26px; }
        .meta-badge-grid { display: flex; justify-content: center; gap: 15px; margin-top: 15px; }
        .meta-badge { background: #f0f4f2; color: #3a7a5e; padding: 6px 16px; border-radius: 50px; font-size: 13px; font-weight: 600; border: 1px solid #d1e2da; }
        .section-title { font-size: 18px; color: #2c3e4e; font-weight: 600; margin-top: 40px; margin-bottom: 15px; border-left: 4px solid #3a7a5e; padding-left: 12px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 25px; font-size: 14px; }
        table th { background: #f9fafc; color: #6a7a8a; font-weight: 600; text-transform: uppercase; font-size: 12px; padding: 12px 15px; border-bottom: 2px solid #e1e8ed; text-align: left; }
        table td { padding: 12px 15px; border-bottom: 1px solid #e1e8ed; color: #334e68; }
        .tier-span { font-weight: 600; font-size: 12px; padding: 4px 10px; border-radius: 6px; }
        .btn-group { display: flex; gap: 12px; margin-bottom: 25px; justify-content: space-between; }
        .btn { padding: 10px 20px; border: none; border-radius: 8px; cursor: pointer; font-family: inherit; font-weight: 600; font-size: 13px; text-decoration: none; transition: 0.2s; }
        .btn-back { background: #e1e8ed; color: #4a5a6a; }
        .btn-print { background: #3a7a5e; color: white; }
        
        @media print {
            body { background: white; }
            .sidebar, .topbar, .btn-group { display: none !important; }
            .content { margin-left: 0 !important; padding: 0 !important; width: 100% !important; }
            .report-container { box-shadow: none; border: none; padding: 0; }
        }
    </style>
</head>
<body>

    <div class="sidebar">
        <div class="logo-wrapper">
            <img src="IMAGES/logo-umpsa.png" alt="UMPSA Logo" class="sidebar-logo" onerror="this.src='IMAGES/logoump.jpg';">
        </div>
        <ul>
            <li><a href="admin dashboard.php">🏠 Dashboard</a></li>
            <li><a href="view_analytics_report.php" class="active-link">📊 Faculty Engagement Rankings</a></li>
            <li><a href="admin_manage_users.php">👤 Manage Users</a></li>
        </ul>
    </div>

    <div class="topbar">
        <div style="font-weight:600; color:#2c3e4e; font-size:16px;">System Administrative Link</div>
        <div class="dropdown">
            <div class="profile-wrapper">
                <div class="profile-circle" style="background: linear-gradient(135deg, #3a7a5e, #1e4e3a);">A</div>
                <span>Administrator</span>
                <span class="dropdown-icon">▼</span>
            </div>
            <div class="dropdown-content-top">
                <a href="logout.php" style="color: #d9534f; font-weight:600;">Logout</a>
            </div>
        </div>
    </div>

    <div class="content">
        <div class="report-container">
            
            <div class="btn-group">
                <a href="admin dashboard.php" class="btn btn-back">⬅ Return to Dashboard</a>
                <button type="button" onclick="window.print();" class="btn btn-print">🖨️ Print / Save PDF Report</button>
            </div>

            <div class="header-section">
                <h2>Faculty Engagement & Participation Report</h2>
                <div style="font-size: 14px; color: #6a7a8a;">UMPSA Student Club Management Systems Analytics</div>
                
                <div class="meta-badge-grid">
                    <span class="meta-badge">📂 Scope: <?php echo htmlspecialchars($clubHeaderName); ?></span>
                    <span class="meta-badge">📅 Timeline: <?php echo htmlspecialchars($semName); ?></span>
                </div>
            </div>

            <div class="section-title">⭐ Top Outstanding Student Participants Matrix</div>
            <table>
                <thead>
                    <tr>
                        <th>Rank</th>
                        <th>Student ID</th>
                        <th>Full Name</th>
                        <th>Academic Program</th>
                        <th>Merit Points</th>
                        <th>Recognition Standing</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    if ($resTopStudents && mysqli_num_rows($resTopStudents) > 0) {
                        $rank = 1;
                        while ($student = mysqli_fetch_assoc($resTopStudents)) {
                            $pts = (int)$student['accumulated_points'];
                            $tier = "Warning"; $color = "#d9534f"; 
                            if ($pts >= 80) { $tier = "Outstanding"; $color = "#3a7a5e"; } 
                            elseif ($pts >= 50) { $tier = "Active"; $color = "#5a7c9e"; } 
                            elseif ($pts >= 30) { $tier = "Eligible"; $color = "#f0ad4e"; }
                            ?>
                            <tr>
                                <td><b>#<?php echo $rank++; ?></b></td>
                                <td><?php echo htmlspecialchars($student['stud_id']); ?></td>
                                <td style="font-weight: 500;"><?php echo htmlspecialchars($student['user_name']); ?></td>
                                <td><?php echo htmlspecialchars($student['user_program'] ?? 'N/A'); ?></td>
                                <td style="font-weight: 700; color: #3a7a5e;"><?php echo $pts; ?></td>
                                <td>
                                    <span class="tier-span" style="background: <?php echo $color; ?>15; color: <?php echo $color; ?>;">
                                        <?php echo $tier; ?>
                                    </span>
                                </td>
                            </tr>
                            <?php
                        }
                    } else {
                        echo "<tr><td colspan='6' style='text-align:center; color:#8a9aaa; font-style:italic;'>No student participant records tracked for this selected filter window.</td></tr>";
                    }
                    ?>
                </tbody>
            </table>

            <div class="section-title">👥 Active Organizing Committees Standings</div>
            <table>
                <thead>
                    <tr>
                        <th>Club Name</th>
                        <th>Committee Leadership Roster</th>
                        <th style="text-align: center;">Events Executed</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    if ($resTopCommittees && mysqli_num_rows($resTopCommittees) > 0) {
                        while ($comm = mysqli_fetch_assoc($resTopCommittees)) {
                            ?>
                            <tr>
                                <td style="font-weight: 600;">📋 <?php echo htmlspecialchars($comm['club_name']); ?></td>
                                <td><?php echo htmlspecialchars($comm['committee_members'] ?? 'None Assigned / Active'); ?></td>
                                <td style="text-align: center; font-weight: 700; color: #2c3e4e;"><?php echo $comm['total_events_held']; ?></td>
                            </tr>
                            <?php
                        }
                    } else {
                        echo "<tr><td colspan='3' style='text-align:center; color:#8a9aaa; font-style:italic;'>No organizing club records matched this criteria.</td></tr>";
                    }
                    ?>
                </tbody>
            </table>

        </div>
    </div>

    <div class="footer" style="text-align: center; padding: 20px; color: #8a9aaa; margin-left: 260px; font-size: 12px;">
        © 2026 UMPSA Administrator Analytics Portal
    </div>

</body>
</html>
<?php 
if (isset($link)) {
    mysqli_close($link); 
}
?>