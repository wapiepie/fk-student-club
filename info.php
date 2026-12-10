<?php
require_once __DIR__ . '/config.php';
session_start();

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

/* =========================
   ADD NEW CLUB FUNCTION
========================= */

if(isset($_POST['add_club'])){

    $club_name = $conn->real_escape_string($_POST['club_name']);
    $description = $conn->real_escape_string($_POST['description']);
    $advisor_name = $conn->real_escape_string($_POST['advisor_name']);
    $status = $conn->real_escape_string($_POST['status']);

    $insert = "
        INSERT INTO club
        (club_name, description, advisor_name, status)
        VALUES
        ('$club_name', '$description', '$advisor_name', '$status')
    ";

    if($conn->query($insert) === TRUE){
        echo "
        <script>
            alert('New Club Added Successfully!');
            window.location='info.php';
        </script>";
    } else {
        echo "
        <script>
            alert('Failed to Add Club: " . addslashes($conn->error) . "');
        </script>";
    }
}

/* =========================
   FETCH CLUB DATA
========================= */

$sql = "
    SELECT 
        c.club_id,
        c.club_name,
        c.description,
        c.advisor_name,
        c.status,
        GROUP_CONCAT(CONCAT(u.user_name, ' - ', cm.committee_role) SEPARATOR ', ') AS committee_members
    FROM club c
    LEFT JOIN committe cm ON c.club_id = cm.club_id
    LEFT JOIN user u ON cm.user_id = u.user_id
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

<title>Club Management</title>

<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">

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
    border-bottom:1px solid rgba(0,0,0,0.05);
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

.content{
    margin-left:260px;
    padding:100px 30px 30px;
}

.card{
    background:white;
    padding:30px;
    border-radius:20px;
    box-shadow:0 15px 40px rgba(0,0,0,0.05);
}

.section-title{
    text-align:center;
    font-size:22px;
    font-weight:600;
    color:#2c3e4e;
    margin-bottom:30px;
}

.search-container{
    margin-bottom:25px;
}

.search-container input{
    width:300px;
    padding:12px 15px;
    border-radius:10px;
    border:1px solid #e0e6ed;
    outline:none;
    font-size:13px;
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
    vertical-align:top;
}

table tr td:first-child{
    border-radius:12px 0 0 12px;
}

table tr td:last-child{
    border-radius:0 12px 12px 0;
}

.status-active{
    background:#d4edda;
    color:#155724;
    padding:5px 12px;
    border-radius:20px;
    font-size:12px;
    font-weight:600;
}

.status-inactive{
    background:#f8d7da;
    color:#721c24;
    padding:5px 12px;
    border-radius:20px;
    font-size:12px;
    font-weight:600;
}

.action-btn{
    border:none;
    padding:8px 14px;
    border-radius:6px;
    cursor:pointer;
    font-size:12px;
    font-weight:500;
    margin:2px;
}

.view-btn{
    background:#e8f5e9;
    color:#2e7d32;
}

.edit-btn{
    background:#e3f2fd;
    color:#1976d2;
}

.delete-btn{
    background:#ffebee;
    color:#d32f2f;
}

.add-btn-container{
    display:flex;
    justify-content:center;
    margin-top:30px;
}

.add-btn{
    background:linear-gradient(135deg,#3a7a5e,#2a5a4e);
    color:white;
    border:none;
    padding:12px 30px;
    border-radius:10px;
    cursor:pointer;
    font-size:13px;
    font-weight:600;
}

.modal{
    display:none;
    position:fixed;
    z-index:999;
    left:0;
    top:0;
    width:100%;
    height:100%;
    background:rgba(0,0,0,0.4);
}

.modal-content{
    background:white;
    width:450px;
    padding:30px;
    border-radius:20px;
    position:relative;
    margin:6% auto;
}

.close-btn{
    position:absolute;
    top:15px;
    right:20px;
    font-size:28px;
    cursor:pointer;
}

.form-group{
    margin-bottom:20px;
}

.form-group label{
    display:block;
    margin-bottom:8px;
    font-weight:500;
}

.form-group input,
.form-group select,
.form-group textarea{
    width:100%;
    padding:12px;
    border:1px solid #dcdfe5;
    border-radius:10px;
    box-sizing:border-box;
    font-family:'Poppins',sans-serif;
}

.form-group textarea{
    min-height:90px;
    resize:vertical;
}

.save-btn{
    width:100%;
    background:linear-gradient(135deg,#3a7a5e,#2a5a4e);
    color:white;
    border:none;
    padding:12px;
    border-radius:10px;
    cursor:pointer;
    font-weight:600;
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
        Club Management Link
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
            Club Information Overview
        </div>

        <table id="clubTable">

            <thead>
                <tr>
                    <th>Club Name</th>
                    <th>Description</th>
                    <th>Advisor</th>
                    <th>Committee Members</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>

            <tbody>

            <?php if($result && $result->num_rows > 0){ ?>

                <?php while($row = $result->fetch_assoc()){ ?>

                <tr>

                    <td>
                        <strong><?php echo htmlspecialchars($row['club_name']); ?></strong>
                    </td>

                    <td>
                        <?php 
                        echo !empty($row['description']) 
                            ? htmlspecialchars($row['description']) 
                            : "No description available."; 
                        ?>
                    </td>

                    <td>
                        <?php echo htmlspecialchars($row['advisor_name']); ?>
                    </td>

                    <td>
                        <?php 
                        echo !empty($row['committee_members']) 
                            ? htmlspecialchars($row['committee_members']) 
                            : "No committee assigned."; 
                        ?>
                    </td>

                    <td>
                        <?php if(strtolower($row['status']) == 'active'){ ?>
                            <span class="status-active">Active</span>
                        <?php } else { ?>
                            <span class="status-inactive">Inactive</span>
                        <?php } ?>
                    </td>

                    <td>

                        <a href="view_club.php?id=<?php echo $row['club_id']; ?>">
                            <button class="action-btn view-btn">View</button>
                        </a>

                        <a href="edit_club.php?id=<?php echo $row['club_id']; ?>">
                            <button class="action-btn edit-btn">Edit</button>
                        </a>

                        <a href="delete_club.php?id=<?php echo $row['club_id']; ?>"
                           onclick="return confirm('Are you sure you want to delete this club?');">
                            <button class="action-btn delete-btn">Delete</button>
                        </a>

                    </td>

                </tr>

                <?php } ?>

            <?php } else { ?>

                <tr>
                    <td colspan="6" style="text-align:center;">
                        No clubs found in database.
                    </td>
                </tr>

            <?php } ?>

            </tbody>

        </table>

        <div class="add-btn-container">
            <button class="add-btn" onclick="openModal()">
                + Add New Club
            </button>
        </div>

    </div>

</div>

<div id="clubModal" class="modal">

    <div class="modal-content">

        <span class="close-btn" onclick="closeModal()">&times;</span>

        <h2>Add New Club</h2>

        <form method="POST">

            <div class="form-group">
                <label>Club Name</label>
                <input type="text" name="club_name" required>
            </div>

            <div class="form-group">
                <label>Club Description</label>
                <textarea name="description" required></textarea>
            </div>

            <div class="form-group">
                <label>Advisor Name</label>
                <input type="text" name="advisor_name" required>
            </div>

            <div class="form-group">
                <label>Status</label>
                <select name="status" required>
                    <option value="Active">Active</option>
                    <option value="Inactive">Inactive</option>
                </select>
            </div>

            <button type="submit" name="add_club" class="save-btn">
                Save Club
            </button>

        </form>

    </div>

</div>

<div class="footer">
    © 2026 UMPSA Club Management System
</div>

<script>
function openModal(){
    document.getElementById("clubModal").style.display = "block";
}

function closeModal(){
    document.getElementById("clubModal").style.display = "none";
}

window.onclick = function(event){
    let modal = document.getElementById("clubModal");

    if(event.target == modal){
        modal.style.display = "none";
    }
}

document.getElementById("search").addEventListener("keyup", function(){
    let value = this.value.toLowerCase();
    let rows = document.querySelectorAll("#clubTable tbody tr");

    rows.forEach(row => {
        row.style.display = row.innerText.toLowerCase().includes(value) ? "" : "none";
    });
});
</script>

</body>
</html>

<?php
$conn->close();
?>