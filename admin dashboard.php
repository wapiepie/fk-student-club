<?php
require_once __DIR__ . '/config.php';
// 1. Initialize session and enforce strict cache prevention headers
session_start();

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

date_default_timezone_set('Asia/Kuala_Lumpur');

// 2. Securely verify administrative session authorization
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== "Administrator") {
    header("Location: login.php");
    exit();
}

// 3. Establish Database Connection - SERVER
$link = mysqli_connect(DB_HOST, DB_USER, DB_PASS, DB_NAME);

if (!$link) {
    die("Connection failed: " . mysqli_connect_error());
}

mysqli_set_charset($link, "utf8mb4");
mysqli_query($link, "SET time_zone = '+08:00'");

// ==========================================================================
// Module 1 summary
// ==========================================================================
$resStudents = mysqli_query($link, "SELECT COUNT(*) AS total_students FROM user WHERE user_role='Student'");
$totalStudents = ($resStudents) ? (mysqli_fetch_assoc($resStudents)['total_students'] ?? 0) : 0;

$resClubs = mysqli_query($link, "SELECT COUNT(*) AS active_clubs FROM club WHERE status='Active'");
$activeClubs = ($resClubs) ? (mysqli_fetch_assoc($resClubs)['active_clubs'] ?? 0) : 0;

$resUpcomingEvents = mysqli_query($link, "SELECT COUNT(*) AS upcoming_events FROM event WHERE eventDateTime >= NOW()");
$upcomingEvents = ($resUpcomingEvents) ? (mysqli_fetch_assoc($resUpcomingEvents)['upcoming_events'] ?? 0) : 0;

$resRecentUsers = mysqli_query($link, "
    SELECT 
        user_id, 
        user_name, 
        user_role, 
        DATE_FORMAT(created_at, '%d %b %Y, %h:%i %p') AS registered_at
    FROM user 
    ORDER BY created_at DESC, user_id DESC 
    LIMIT 6
");

$recentUsers = [];
if ($resRecentUsers) {
    while ($row = mysqli_fetch_assoc($resRecentUsers)) {
        $recentUsers[] = $row;
    }
}

// ==========================================================================
// REAL-TIME DATA EXTRACTION QUERIES (KPIs)
// ==========================================================================

// KPI 1: Total Events Conducted
$resEvents = mysqli_query($link, "SELECT COUNT(*) AS total_events FROM event");
$totalEvents = ($resEvents) ? (mysqli_fetch_assoc($resEvents)['total_events'] ?? 0) : 0;

// KPI 2: Total Student Participation
$resParticipants = mysqli_query($link, "
    SELECT COUNT(*) AS total_participants 
    FROM attendance 
    WHERE AttendanceStatus IN ('Present', 'Late', 'Volunteer')
");
$totalParticipants = ($resParticipants) ? (mysqli_fetch_assoc($resParticipants)['total_participants'] ?? 0) : 0;

// KPI 3: Attendance Rate
$resRegistrations = mysqli_query($link, "SELECT COUNT(*) AS total_registered FROM event_registration");
$totalRegistrations = ($resRegistrations) ? (mysqli_fetch_assoc($resRegistrations)['total_registered'] ?? 0) : 0;

$attendanceRate = ($totalRegistrations > 0) 
    ? round(($totalParticipants / $totalRegistrations) * 100, 1) 
    : 0.0;

// ==========================================================================
// CHART DATA EXTRACTION QUERIES
// ==========================================================================

// Chart 1: Events per Club
$clubEventLabels = [];
$clubEventData = [];

$resClubEvents = mysqli_query($link, "
    SELECT c.club_name, COUNT(e.eventID) AS count 
    FROM club c 
    LEFT JOIN event e ON c.club_id = e.club_id 
    GROUP BY c.club_id, c.club_name
");

if ($resClubEvents) {
    while ($row = mysqli_fetch_assoc($resClubEvents)) {
        $clubEventLabels[] = strlen($row['club_name']) > 15 
            ? substr($row['club_name'], 0, 15) . '...' 
            : $row['club_name'];
        $clubEventData[] = (int)$row['count'];
    }
}

// Chart 2: Popular Events
$popEventLabels = [];
$popEventData = [];

$resPopEvents = mysqli_query($link, "
    SELECT e.eventTitle, COUNT(er.stud_id) AS reg_count 
    FROM event e 
    LEFT JOIN event_registration er ON e.eventID = er.eventID 
    GROUP BY e.eventID, e.eventTitle
    ORDER BY reg_count DESC 
    LIMIT 5
");

if ($resPopEvents) {
    while ($row = mysqli_fetch_assoc($resPopEvents)) {
        $popEventLabels[] = strlen($row['eventTitle']) > 20 
            ? substr($row['eventTitle'], 0, 20) . '...' 
            : $row['eventTitle'];
        $popEventData[] = (int)$row['reg_count'];
    }
}

// Chart 3: Monthly Activity Trends
$trendLabels = [];
$trendData = [];

$resTrend = mysqli_query($link, "
    SELECT 
        DATE_FORMAT(eventDateTime, '%b %Y') AS month_label, 
        DATE_FORMAT(eventDateTime, '%Y-%m') AS month_order,
        COUNT(eventID) AS total 
    FROM event 
    GROUP BY month_order, month_label 
    ORDER BY month_order ASC 
    LIMIT 12
");

if ($resTrend) {
    while ($row = mysqli_fetch_assoc($resTrend)) {
        $trendLabels[] = $row['month_label'];
        $trendData[] = (int)$row['total'];
    }
}

// Chart 4: Points Distribution
$tiers = [
    'Outstanding' => 0, 
    'Active' => 0, 
    'Eligible' => 0, 
    'Warning' => 0
];

$resTiers = mysqli_query($link, "
    SELECT SUM(CAST(PiointsAwarded AS SIGNED)) AS pts 
    FROM attendance 
    WHERE AttendanceStatus IN ('Present', 'Late', 'Volunteer') 
    GROUP BY stud_id
");

if ($resTiers) {
    while ($row = mysqli_fetch_assoc($resTiers)) {
        $p = (int)$row['pts'];

        if ($p >= 80) {
            $tiers['Outstanding']++;
        } elseif ($p >= 50) {
            $tiers['Active']++;
        } elseif ($p >= 30) {
            $tiers['Eligible']++;
        } else {
            $tiers['Warning']++;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Administrator Analytics Dashboard</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link 
        href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" 
        rel="stylesheet"
    >

    <link rel="stylesheet" href="CSS/admin_dashboard.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <style>
        .filter-bar {
            display: flex;
            align-items: center;
            gap: 25px;
            flex-wrap: wrap;
            margin-top: 15px;
        }

        .filter-group {
            display: flex;
            align-items: center;
            gap: 15px;
            flex: 1;
            min-width: 250px;
        }

        .filter-group label {
            font-weight: 700;
            color: #3a5a6e;
            font-size: 13px;
            line-height: 1.4;
            white-space: nowrap;
        }

        .filter-group select {
            flex: 1;
            padding: 10px 15px;
            border-radius: 8px;
            border: 1px solid #dcdfe5;
            font-family: inherit;
            font-size: 13px;
            color: #4a5a6a;
            outline: none;
            background-color: #fff;
        }

        .btn-apply {
            background: #3a7a5e;
            color: white;
            border: none;
            padding: 10px 24px;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.3s ease;
            height: 40px;
        }

        .btn-apply:hover {
            background: #2a5a4e;
        }

        .chart-card { 
            background: #fff; 
            padding: 20px; 
            border-radius: 12px; 
            border: 1px solid #e1e8ed; 
            margin-bottom: 20px; 
            box-shadow: 0 2px 10px rgba(0,0,0,0.02);
            overflow-x: auto;
        }

        .analytics-grid { 
            display: grid; 
            grid-template-columns: repeat(3, 1fr); 
            gap: 20px; 
        }

        .analytics-card { 
            background: #fff; 
            padding: 20px; 
            border-radius: 12px; 
            border: 1px solid #e1e8ed; 
            box-shadow: 0 2px 10px rgba(0,0,0,0.02); 
            text-align: center;
        }

        .analytics-card h4 { 
            margin: 0 0 10px 0; 
            color: #6a7a8a; 
            font-size: 13px; 
            font-weight: 500; 
        }

        .analytics-card h2 { 
            margin: 0; 
            color: #2c3e4e; 
            font-size: 28px; 
            font-weight: 700; 
        }

        table th,
        table td {
            padding: 10px;
        }

        @media screen and (max-width: 992px) {
            .analytics-grid {
                grid-template-columns: 1fr;
            }

            .chart-card[style] {
                width: 100% !important;
            }
        }
    </style>
</head>

<body>

    <div class="sidebar">
        <div class="logo-wrapper">
            <img 
                src="IMAGES/logo-umpsa.png" 
                alt="UMPSA Logo" 
                class="sidebar-logo" 
                onerror="this.src='IMAGES/logoump.jpg';"
      
            >
        </div>
        
        <ul>
            <li>
                <a href="admin dashboard.php" class="active-link">🏠 Dashboard</a>
            </li>
            <li>
                <a href="view_analytics_report.php">📊 Faculty Engagement Rankings</a>
            </li>
            <li>
                <a href="admin_manage_users.php">👤 Manage Users</a>
            </li>
        </ul>
    </div>

    <div class="topbar">
        <div style="font-weight:600; color:#2c3e4e; font-size:16px;">
            System Administrative Link
        </div>

        <div class="dropdown">
            <div class="profile-wrapper">
                <div class="profile-circle" style="background: linear-gradient(135deg, #3a7a5e, #1e4e3a);">
                    A
                </div>
                <span>Administrator</span>
                <span class="dropdown-icon">▼</span>
            </div>

            <div class="dropdown-content-top">
                <a href="#profile">Admin Profile</a>
                <a href="#settings">System Settings</a>
                <a href="logout.php" style="color: #d9534f; font-weight:600;">Logout</a>
            </div>
        </div>
    </div>

    <div class="content">
        
        <div class="profile-data" id="filters" style="margin-bottom: 30px;">
            <h3>Filter Dashboard Analytics</h3>

            <form method="GET" action="view_analytics_report.php" class="filter-bar">
                
                <div class="filter-group">
                    <label for="clubFilter">Target<br>Club / Society:</label>

                    <select id="clubFilter" name="clubFilter">
                        <option value="all">All Clubs</option>

                        <?php
                        $resClubsDropdown = mysqli_query($link, "SELECT club_id, club_name FROM club ORDER BY club_name ASC");

                        if ($resClubsDropdown) {
                            while ($rowClub = mysqli_fetch_assoc($resClubsDropdown)) {
                                echo "<option value='" . htmlspecialchars($rowClub['club_id']) . "'>" . htmlspecialchars($rowClub['club_name']) . "</option>";
                            }
                        }
                        ?>
                    </select>
                </div>
                
                <div class="filter-group">
                    <label for="semFilter">Academic<br>Semester:</label>

                    <select id="semFilter" name="semFilter">
                        <option value="sem2">Semester II 2025/2026</option>
                        <option value="sem1">Semester I 2025/2026</option>
                    </select>
                </div>
                
                <button type="submit" class="btn-apply">
                    Apply Filters & View Report
                </button>
            </form>
        </div>

        <div class="analytics-grid" style="margin-bottom: 30px;">
            <div class="analytics-card">
                <h4>Total Registered Students</h4>
                <h2><?php echo number_format($totalStudents); ?></h2>
            </div>

            <div class="analytics-card">
                <h4>Total Active Clubs</h4>
                <h2><?php echo number_format($activeClubs); ?></h2>
            </div>

            <div class="analytics-card">
                <h4>Upcoming Events</h4>
                <h2><?php echo number_format($upcomingEvents); ?></h2>
            </div>

            <div class="analytics-card">
                <h4>Total Events Conducted</h4>
                <h2><?php echo number_format($totalEvents); ?></h2>
            </div>

            <div class="analytics-card">
                <h4>Total Student Participation</h4>
                <h2><?php echo number_format($totalParticipants); ?></h2>
            </div>

            <div class="analytics-card">
                <h4>Overall Attendance Rate</h4>
                <h2 style="color: #3a7a5e;"><?php echo $attendanceRate; ?>%</h2>
            </div>
        </div>

        <div class="profile-data" id="module1-dashboard" style="margin-bottom: 30px;">
            <h3>Administrator Dashboard Summary</h3>

            <p style="color: #6a7a8a; font-size: 13px; margin: 0 0 15px 0;">
                Summary of registered students, active clubs, upcoming events and recent user registrations.
            </p>

            <div class="analytics-grid">
                <div class="chart-card">
                    <h4 style="margin-top: 0; font-size: 13px;">Dashboard Overview</h4>

                    <div style="position: relative; height: 200px; width: 100%;">
                        <canvas id="module1SummaryChart"></canvas>
                    </div>
                </div>

                <div class="chart-card">
                    <h4 style="margin-top: 0; font-size: 13px;">Recent User Registrations</h4>

                    <table width="100%" style="border-collapse: collapse; text-align: left; font-size: 13px;">
                        <tr style="background: #f9fafc; border-bottom: 2px solid #e1e8ed; color: #6a7a8a;">
                            <th>User ID</th>
                            <th>Name</th>
                            <th>Role</th>
                            <th>Registered At</th>
                        </tr>

                        <?php if (!empty($recentUsers)): ?>
                            <?php foreach($recentUsers as $user): ?>
                                <tr style="border-bottom: 1px solid #e1e8ed; color: #2c3e4e;">
                                    <td><?php echo htmlspecialchars($user['user_id']); ?></td>
                                    <td style="font-weight: 500;">
                                        <?php echo htmlspecialchars($user['user_name']); ?>
                                    </td>
                                    <td><?php echo htmlspecialchars($user['user_role']); ?></td>
                                    <td style="color: #6a7a8a;">
                                        <?php echo htmlspecialchars($user['registered_at'] ?? '-'); ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="4" style="text-align:center; color:#6a7a8a;">
                                    No recent users found.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </table>
                </div>
            </div>
        </div>

        <div class="profile-data" id="event-management" style="margin-bottom: 30px;">
            <h3>Event Management Insights</h3>

            <p style="color: #6a7a8a; font-size: 13px; margin: 0 0 15px 0;">
                Overview of events organized, registrations, and activity trends.
            </p>

            <div class="analytics-grid">
                <div class="chart-card">
                    <h4 style="margin-top: 0; font-size: 13px;">Events per Club</h4>

                    <div style="position: relative; height: 200px; width: 100%;">
                        <canvas id="clubEventsChart"></canvas>
                    </div>
                </div>
                
                <div class="chart-card">
                    <h4 style="margin-top: 0; font-size: 13px;">Popular Events</h4>

                    <div style="position: relative; height: 200px; width: 100%;">
                        <canvas id="popEventsChart"></canvas>
                    </div>
                </div>
                
                <div class="chart-card">
                    <h4 style="margin-top: 0; font-size: 13px;">Monthly Activity Trends</h4>

                    <div style="position: relative; height: 200px; width: 100%;">
                        <canvas id="trendChart"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <div class="profile-data" id="analytics-chart" style="margin-bottom: 30px;">
            <h3>Engagement Trends & Points Distribution</h3>

            <p style="color: #6a7a8a; font-size: 13px; margin: 0 0 15px 0;">
                Displaying student recognition point spread.
            </p>
            
            <div class="chart-card" style="width: 50%; margin: 0 auto;">
                <h4 style="margin-top: 0; text-align: center; font-size: 13px;">
                    Student Recognition Tiers
                </h4>

                <div style="position: relative; height: 250px; width: 100%;">
                    <canvas id="tierChart"></canvas>
                </div>
            </div>
        </div>

    </div>

    <script>
        Chart.defaults.font.family = "'Poppins', sans-serif";
        Chart.defaults.color = '#6a7a8a';

        new Chart(document.getElementById('module1SummaryChart'), {
            type: 'bar',
            data: {
                labels: ['Students', 'Active Clubs', 'Upcoming Events'],
                datasets: [{
                    label: 'Total',
                    data: [
                        <?php echo (int)$totalStudents; ?>,
                        <?php echo (int)$activeClubs; ?>,
                        <?php echo (int)$upcomingEvents; ?>
                    ],
                    backgroundColor: ['#3a7a5e', '#5a7c9e', '#f0ad4e'],
                    borderRadius: 4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { 
                    legend: { display: false } 
                },
                scales: { 
                    y: { 
                        beginAtZero: true, 
                        ticks: { precision: 0 } 
                    } 
                }
            }
        });

        new Chart(document.getElementById('clubEventsChart'), {
            type: 'bar',
            data: {
                labels: <?php echo json_encode($clubEventLabels); ?>,
                datasets: [{
                    label: 'Events Organized',
                    data: <?php echo json_encode($clubEventData); ?>,
                    backgroundColor: '#5a7c9e',
                    borderRadius: 4
                }]
            },
            options: { 
                responsive: true, 
                maintainAspectRatio: false, 
                plugins: { 
                    legend: { display: false } 
                } 
            }
        });

        new Chart(document.getElementById('popEventsChart'), {
            type: 'bar',
            data: {
                labels: <?php echo json_encode($popEventLabels); ?>,
                datasets: [{
                    label: 'Registrations',
                    data: <?php echo json_encode($popEventData); ?>,
                    backgroundColor: '#f0ad4e',
                    borderRadius: 4
                }]
            },
            options: { 
                indexAxis: 'y', 
                responsive: true, 
                maintainAspectRatio: false, 
                plugins: { 
                    legend: { display: false } 
                } 
            }
        });

        new Chart(document.getElementById('trendChart'), {
            type: 'line',
            data: {
                labels: <?php echo json_encode($trendLabels); ?>,
                datasets: [{
                    label: 'Events Held',
                    data: <?php echo json_encode($trendData); ?>,
                    borderColor: '#3a7a5e',
                    backgroundColor: 'rgba(58, 122, 94, 0.1)',
                    tension: 0.4,
                    fill: true
                }]
            },
            options: { 
                responsive: true, 
                maintainAspectRatio: false, 
                plugins: { 
                    legend: { display: false } 
                } 
            }
        });

        new Chart(document.getElementById('tierChart'), {
            type: 'doughnut',
            data: {
                labels: ['Outstanding (80+)', 'Active (50-79)', 'Eligible (30-49)', 'Warning (<30)'],
                datasets: [{
                    data: [
                        <?php echo (int)$tiers['Outstanding']; ?>, 
                        <?php echo (int)$tiers['Active']; ?>, 
                        <?php echo (int)$tiers['Eligible']; ?>, 
                        <?php echo (int)$tiers['Warning']; ?>
                    ],
                    backgroundColor: ['#3a7a5e', '#5a7c9e', '#f0ad4e', '#d9534f'],
                    borderWidth: 2,
                    hoverOffset: 4
                }]
            },
            options: { 
                responsive: true, 
                maintainAspectRatio: false 
            }
        });
    </script>

    <div class="footer" style="text-align: center; padding: 20px; color: #8a9aaa; font-size: 12px;">
        © 2026 UMPSA Administrator Analytics Portal
    </div>

</body>
</html>

<?php
mysqli_close($link);
?>