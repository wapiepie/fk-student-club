<?php
require_once __DIR__ . '/config.php';
session_start();

if (
    !isset($_SESSION['user_id']) || 
    ($_SESSION['user_role'] !== "Administrator" && $_SESSION['user_role'] !== "Committee")
) {
    header("Location: login.php");
    exit();
}

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$total_clubs = $conn->query("SELECT COUNT(*) AS total FROM club")->fetch_assoc()['total'] ?? 0;
$active_clubs = $conn->query("SELECT COUNT(*) AS total FROM club WHERE status='Active'")->fetch_assoc()['total'] ?? 0;
$inactive_clubs = $conn->query("SELECT COUNT(*) AS total FROM club WHERE status='Inactive'")->fetch_assoc()['total'] ?? 0;

$total_students_in_clubs = $conn->query("
    SELECT COUNT(DISTINCT stud_id) AS total 
    FROM membership
")->fetch_assoc()['total'] ?? 0;

$club_distribution = $conn->query("
    SELECT c.club_name, COUNT(m.stud_id) AS total_members
    FROM club c
    LEFT JOIN membership m ON c.club_id = m.club_id
    GROUP BY c.club_id, c.club_name
    ORDER BY total_members DESC
");

$club_names = [];
$member_counts = [];

while ($row = $club_distribution->fetch_assoc()) {
    $club_names[] = $row['club_name'];
    $member_counts[] = $row['total_members'];
}

$club_list = $conn->query("
    SELECT c.club_name, c.advisor_name, c.status, COUNT(m.stud_id) AS total_members
    FROM club c
    LEFT JOIN membership m ON c.club_id = m.club_id
    GROUP BY c.club_id, c.club_name, c.advisor_name, c.status
    ORDER BY c.club_name ASC
");
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Club Management Dashboard</title>

<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<style>
body{
    margin:0;
    font-family:'Poppins',sans-serif;
    background:linear-gradient(135deg,#f5f7fa 0%,#e9eef5 100%);
    min-height:100vh;
}

.sidebar{
    width:260px;
    /* CHANGED TO MODERN VIBRANT PINK */
    background: #00A19C;
    height:100vh;
    position:fixed;
    left:0;
    top:0;
    padding:25px 20px;
    color:#e8edf2;
    z-index:100;
    box-sizing:border-box;
}

.logo-container{
    background:white;
    border-radius:15px;
    padding:10px;
    margin-bottom:30px;
    text-align:center;
    box-shadow:0 5px 15px rgba(0,0,0,0.15);
}

.logo-container img{
    width:110px;
}

.sidebar ul{
    list-style:none;
    padding:0;
    margin:0;
}

.sidebar ul li{
    margin:8px 0;
}

.sidebar ul li a{
    color:#e8edf2;
    text-decoration:none;
    display:block;
    padding:12px 15px;
    border-radius:12px;
    font-size:14px;
    transition:0.3s;
}

.sidebar ul li a:hover,
.sidebar ul li a.active{
    background:rgba(255,255,255,0.15);
    transform:translateX(5px);
}

.topbar{
    margin-left:260px;
    height:70px;
    background:#ffffff;
    box-shadow:0 2px 15px rgba(0,0,0,0.05);
    display:flex;
    justify-content:space-between;
    align-items:center;
    padding:0 35px;
    position:fixed;
    top:0;
    left:0;
    right:0;
    z-index:99;
}

.dropdown{
    position:relative;
    display:inline-block;
}

.profile-wrapper{
    display:flex;
    align-items:center;
    cursor:pointer;
    background:#f0f2f5;
    padding:6px 15px;
    border-radius:50px;
}

.profile-circle{
    width:30px;
    height:30px;
    background:linear-gradient(135deg,#3a7a5e,#1e4e3a);
    color:white;
    border-radius:50%;
    display:flex;
    justify-content:center;
    align-items:center;
    font-weight:bold;
    margin-right:8px;
}

.dropdown-content-top{
    display:none;
    position:absolute;
    right:0;
    top:45px;
    background:white;
    min-width:160px;
    box-shadow:0 10px 30px rgba(0,0,0,0.1);
    border-radius:12px;
    overflow:hidden;
}

.dropdown:hover .dropdown-content-top{
    display:block;
}

.dropdown-content-top a{
    display:block;
    padding:12px 18px;
    color:#4a5a6a;
    text-decoration:none;
    font-size:13px;
}

.dropdown-content-top a:hover{
    background:#f5f7fa;
    color:#3a7a5e;
}

.content{
    margin-left:260px;
    padding:100px 30px 30px;
}

.stats{
    display:grid;
    grid-template-columns:repeat(4,1fr);
    gap:18px;
    margin-bottom:30px;
}

.stat-card{
    background:white;
    padding:25px;
    border-radius:18px;
    box-shadow:0 15px 40px rgba(0,0,0,0.05);
    text-align:center;
}

.stat-card h3{
    font-size:14px;
    color:#8a9aaa;
}

.stat-card h1{
    color:#2c3e4e;
    margin:0;
}

.card{
    background:white;
    padding:30px;
    border-radius:20px;
    box-shadow:0 15px 40px rgba(0,0,0,0.05);
    margin-bottom:30px;
}

.section-title{
    text-align:center;
    font-size:22px;
    font-weight:600;
    color:#2c3e4e;
    margin-bottom:25px;
}

.chart-box{
    width:340px;
    height:340px;
    margin:0 auto;
}

table{
    width:100%;
    border-collapse:separate;
    border-spacing:0 10px;
}

table th{
    color:#8a9aaa;
    font-size:12px;
    text-transform:uppercase;
    padding:10px 20px;
    text-align:left;
}

table td{
    background:#f9fafc;
    padding:15px 20px;
    font-size:14px;
    color:#2c3e4e;
}

.status-active{
    background:#d4edda;
    color:#155724;
    padding:5px 12px;
    border-radius:20px;
    font-size:12px;
}

.status-inactive{
    background:#f8d7da;
    color:#721c24;
    padding:5px 12px;
    border-radius:20px;
    font-size:12px;
}

.footer{
    text-align:center;
    padding:20px;
    color:#8a9aaa;
    margin-left:260px;
    font-size:12px;
}
</style>
</head>

<body>

<div class="sidebar">

    <div class="logo-container">
        <img src="pic/umplogo.png" alt="Logo" onerror="this.src='IMAGES/logoump.jpg';">
    </div>

    <ul>
        <li><a href="club_dashboard.php">📊 Dashboard</a></li>
        <li><a href="committee.php" class="active">👥 Committee</a></li>
        <li><a href="event_management.php">📅 Event Management</a></li>
        <li><a href="info.php">ℹ️ Club Info</a></li>
        <li><a href="clublist.php">📋 Club List</a></li>
        <li><a href="qr.php">🖨️ Generate Event QR</a></li>
    </ul>

</div>

<div class="topbar">

    <div style="font-weight:600; color:#2c3e4e; font-size:16px;">
        Club Management Dashboard
    </div>

    <div class="dropdown">

        <div class="profile-wrapper">
            <div class="profile-circle">A</div>
            <span style="font-size:14px; font-weight:500; color:#2c3e4e;">Admin</span>
            <span style="font-size:12px; color:#5a6e7c; margin-left:5px;">▼</span>
        </div>

        <div class="dropdown-content-top">
            <a href="#">Admin Profile</a>
            <a href="#">System Settings</a>
            <a href="logout.php" style="color:#d9534f;">Logout</a>
        </div>

    </div>

</div>

<div class="content">

    <div class="stats">

        <div class="stat-card">
            <h3>Total Clubs</h3>
            <h1><?php echo $total_clubs; ?></h1>
        </div>

        <div class="stat-card">
            <h3>Active Clubs</h3>
            <h1><?php echo $active_clubs; ?></h1>
        </div>

        <div class="stat-card">
            <h3>Inactive Clubs</h3>
            <h1><?php echo $inactive_clubs; ?></h1>
        </div>

        <div class="stat-card">
            <h3>Students Involved</h3>
            <h1><?php echo $total_students_in_clubs; ?></h1>
        </div>

    </div>

    <div class="card">
        <div class="section-title">
            Student Distribution Across Clubs
        </div>

        <div class="chart-box">
            <canvas id="clubChart"></canvas>
        </div>
    </div>

    <div class="card">

        <div class="section-title">
            Club Summary
        </div>

        <table>
            <thead>
                <tr>
                    <th>Club Name</th>
                    <th>Advisor</th>
                    <th>Status</th>
                    <th>Total Members</th>
                </tr>
            </thead>

            <tbody>

            <?php if($club_list && $club_list->num_rows > 0){ ?>

                <?php while($club = $club_list->fetch_assoc()){ ?>

                    <tr>
                        <td><?php echo htmlspecialchars($club['club_name']); ?></td>
                        <td><?php echo htmlspecialchars($club['advisor_name']); ?></td>
                        <td>
                            <?php if($club['status'] == 'Active'){ ?>
                                <span class="status-active">Active</span>
                            <?php } else { ?>
                                <span class="status-inactive">Inactive</span>
                            <?php } ?>
                        </td>
                        <td><?php echo $club['total_members']; ?></td>
                    </tr>

                <?php } ?>

            <?php } else { ?>

                <tr>
                    <td colspan="4" style="text-align:center;">
                        No club data found.
                    </td>
                </tr>

            <?php } ?>

            </tbody>
        </table>

    </div>

</div>

<div class="footer">
    © 2026 UMPSA Club Management Dashboard
</div>

<script>
const clubLabels = <?php echo json_encode($club_names); ?>;
const clubData = <?php echo json_encode($member_counts); ?>;

new Chart(document.getElementById('clubChart'), {
    type: 'pie',
    data: {
        labels: clubLabels,
        datasets: [{
            label: 'Students per Club',
            data: clubData,
            borderWidth: 1
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: {
                position: 'bottom',
                labels: {
                    boxWidth: 12,
                    font: {
                        size: 11
                    }
                }
            }
        }
    }
});
</script>

</body>
</html>

<?php
$conn->close();
?>