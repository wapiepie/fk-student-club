<?php
require_once __DIR__ . '/config.php';
session_start();

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

/* =========================
   FETCH CLUB DATA
========================= */

$sql = "
    SELECT 
        c.club_id,
        c.club_name,
        c.advisor_name,
        c.status,
        c.description,
        COUNT(DISTINCT m.stud_id) AS total_members,
        GROUP_CONCAT(DISTINCT CONCAT(u.user_name, ' (', cm.committee_role, ')') SEPARATOR ', ') AS committee_members
    FROM club c
    LEFT JOIN membership m ON c.club_id = m.club_id
    LEFT JOIN committe cm ON c.club_id = cm.club_id
    LEFT JOIN user u ON cm.user_id = u.user_id
    WHERE c.status = 'Active'
    GROUP BY c.club_id
    ORDER BY c.club_name ASC
";

$result = $conn->query($sql);
?>

<!DOCTYPE html>
<html lang="en">

<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Club List</title>

<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">

<style>
body{
    margin:0;
    font-family:'Poppins',sans-serif;
    background:linear-gradient(135deg,#f5f7fa 0%,#e9eef5 100%);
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
}

.logo-container img{ width:110px; }

.sidebar ul{ list-style:none; padding:0; margin:0; }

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

.content{
    margin-left:260px;
    padding:100px 30px 30px;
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

.search-container input{
    width:300px;
    padding:12px;
    border-radius:10px;
    border:1px solid #e0e6ed;
    margin-bottom:20px;
}

.club-grid{
    display:grid;
    grid-template-columns:repeat(auto-fit, minmax(320px, 1fr));
    gap:20px;
}

.club-card{
    background:#f9fafc;
    padding:22px;
    border-radius:18px;
    border:1px solid #edf0f3;
}

.club-card h3{
    margin-top:0;
    color:#2c3e4e;
}

.club-card p{
    font-size:14px;
    color:#4a5a6a;
    line-height:1.6;
}

.status-active{
    background:#d4edda;
    color:#155724;
    padding:5px 12px;
    border-radius:20px;
    font-size:12px;
    display:inline-block;
    margin-bottom:10px;
}

.info-label{
    font-weight:600;
    color:#2c3e4e;
}

.event-box{
    background:white;
    padding:12px;
    border-radius:12px;
    margin-top:10px;
}

.event-box ul{
    padding-left:18px;
    margin:8px 0 0;
}

.event-box li{
    font-size:13px;
    margin-bottom:6px;
}

.footer{
    text-align:center;
    padding:20px;
    color:#8a9aaa;
    margin-left:260px;
    font-size:12px;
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
        Available Club List & Details
    </div>

    <div class="dropdown">

        <div class="profile-wrapper">
            <div class="profile-circle">A</div>
            <span style="font-size:14px; font-weight:500; color:#2c3e4e;">Admin</span>
        </div>

        <div class="dropdown-content-top">
            <a href="#">Admin Profile</a>
            <a href="#">System Settings</a>
            <a href="logout.php" style="color:#d9534f;">Logout</a>
        </div>

    </div>

</div>

<div class="content">

    <div class="card">

        <div class="search-container">
            <input type="text" id="search" placeholder="Search clubs...">
        </div>

        <div class="section-title">
            Faculty of Computing Clubs
        </div>

        <div class="club-grid" id="clubGrid">

        <?php if($result && $result->num_rows > 0){ ?>

            <?php while($row = $result->fetch_assoc()){ ?>

                <div class="club-card">

                    <span class="status-active">
                        Active
                    </span>

                    <h3>
                        <?php echo htmlspecialchars($row['club_name']); ?>
                    </h3>

                    <p>
                        <span class="info-label">Description:</span><br>
                        <?php 
                        echo !empty($row['description']) 
                            ? htmlspecialchars($row['description']) 
                            : "No description available."; 
                        ?>
                    </p>

                    <p>
                        <span class="info-label">Advisor:</span>
                        <?php echo htmlspecialchars($row['advisor_name']); ?>
                    </p>

                    <p>
                        <span class="info-label">Total Members:</span>
                        <?php echo htmlspecialchars($row['total_members']); ?>
                    </p>

                    <p>
                        <span class="info-label">Committee Members:</span><br>
                        <?php 
                        echo !empty($row['committee_members']) 
                            ? htmlspecialchars($row['committee_members']) 
                            : "No committee assigned."; 
                        ?>
                    </p>

                    <div class="event-box">

                        <strong>Upcoming Events</strong>

                        <ul>
                            <?php
                            $club_id = $row['club_id'];

                            $upcoming = $conn->query("
                                SELECT eventTitle, eventDateTime
                                FROM event
                                WHERE club_id = '$club_id'
                                AND eventDateTime >= NOW()
                                ORDER BY eventDateTime ASC
                                LIMIT 3
                            ");

                            if($upcoming && $upcoming->num_rows > 0){
                                while($ev = $upcoming->fetch_assoc()){
                                    echo "<li>" . htmlspecialchars($ev['eventTitle']) . 
                                         " - " . date('d M Y, h:i A', strtotime($ev['eventDateTime'])) . 
                                         "</li>";
                                }
                            } else {
                                echo "<li>No upcoming events.</li>";
                            }
                            ?>
                        </ul>

                    </div>

                    <div class="event-box">

                        <strong>Past Events</strong>

                        <ul>
                            <?php
                            $past = $conn->query("
                                SELECT eventTitle, eventDateTime
                                FROM event
                                WHERE club_id = '$club_id'
                                AND eventDateTime < NOW()
                                ORDER BY eventDateTime DESC
                                LIMIT 3
                            ");

                            if($past && $past->num_rows > 0){
                                while($ev = $past->fetch_assoc()){
                                    echo "<li>" . htmlspecialchars($ev['eventTitle']) . 
                                         " - " . date('d M Y', strtotime($ev['eventDateTime'])) . 
                                         "</li>";
                                }
                            } else {
                                echo "<li>No past events.</li>";
                            }
                            ?>
                        </ul>

                    </div>

                </div>

            <?php } ?>

        <?php } else { ?>

            <p style="text-align:center; color:#8a9aaa;">
                No active clubs found.
            </p>

        <?php } ?>

        </div>

    </div>

</div>

<div class="footer">
    © 2026 UMPSA Club Management System
</div>

<script>
document.getElementById("search").addEventListener("keyup", function(){
    let value = this.value.toLowerCase();
    let cards = document.querySelectorAll(".club-card");

    cards.forEach(card => {
        card.style.display = card.innerText.toLowerCase().includes(value) ? "" : "none";
    });
});
</script>

</body>
</html>

<?php $conn->close(); ?>