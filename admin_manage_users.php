<?php
require_once __DIR__ . '/config.php';
session_start();

if(!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== "Administrator"){
    header("Location: login.php");
    exit();
}

$link = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

if(!$link){
    die("Connection failed: " . mysqli_connect_error());
}

$query = "
SELECT 
    u.user_id, 
    u.user_name, 
    u.user_email, 
    u.user_phone, 
    u.user_role,
    CASE 
        WHEN u.user_role = 'Administrator' THEN 'Active'
        WHEN u.user_role = 'Committee' THEN 'Active'
        WHEN u.user_role = 'Student' 
             AND EXISTS (
                SELECT 1 
                FROM membership m 
                WHERE m.stud_id = u.user_id
             )
        THEN 'Active'
        ELSE 'Inactive'
    END AS status
FROM user u
";
$result = mysqli_query($link, $query);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Manage Users</title>
    <link rel="stylesheet" href="CSS/admin_manage_users.css">
</head>
<body>

<div class="sidebar">
    <img src="IMAGES/logo-umpsa.png" class="logo" alt="Logo">
    <h3 class="sidebar-title">FK Student Club & Event Management System</h3>

    <ul>
        <li><a href="admin dashboard.php">🏠 Dashboard</a></li>
        <li><a href="view_analytics_report.php">📊 Faculty Engagement Rankings</a></li>
        <li><a href="admin_manage_users.php">👤 Manage Users</a></li>
    </ul>
</div>

<div class="topbar">
    <div class="dropdown">
        <div class="profile-wrapper">
            <div class="profile-circle">
                <?php echo strtoupper(substr($_SESSION['user_name'] ?? 'A', 0, 1)); ?>
            </div>
            <span class="dropdown-icon">▼</span>
        </div>

        <div class="dropdown-content-top">
            <a href="logout.php">Logout</a>
        </div>
    </div>
</div>

<div class="content">
    <div class="profile-data">

        <h2>Profile Management</h2>

        <?php if(isset($_GET['msg']) && $_GET['msg'] == "deleted"){ ?>
            <p style="color: green; font-weight: 600;">User deleted successfully.</p>
        <?php } ?>
        <?php if(isset($_GET['msg']) && $_GET['msg'] == "updated"){ ?>
        <p class="success-message">User updated successfully.</p>
        <?php } ?>

        <div style="margin-bottom: 15px;">
            <a href="registration.php" 
               style="display:inline-block; padding:10px 15px; background:#3a7a5e; color:white; text-decoration:none; border-radius:8px;">
               + Add User
            </a>
        </div>

        <table border="1" width="100%" cellpadding="10" cellspacing="0">
            <thead>
                <tr>
                    <th>User ID</th>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Phone</th>
                    <th>Role</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>

            <tbody>
                <?php
                if(mysqli_num_rows($result) > 0){
                    while($row = mysqli_fetch_assoc($result)){
                        echo "<tr>";
                        echo "<td>" . htmlspecialchars($row['user_id']) . "</td>";
                        echo "<td>" . htmlspecialchars($row['user_name']) . "</td>";
                        echo "<td>" . htmlspecialchars($row['user_email']) . "</td>";
                        echo "<td>" . htmlspecialchars($row['user_phone']) . "</td>";
                        echo "<td>" . htmlspecialchars($row['user_role']) . "</td>";

                        echo "<td style='text-align:center;'>";
                       if($row['status'] === 'Active'){
                       echo "<span style='display:inline-block; background:#3a7a5e; color:white; padding:5px 12px; border-radius:12px; font-weight:600; font-size:13px;'>{$row['status']}</span>";
                     } 
                        else {
                          echo "<span style='display:inline-block; background:#d9534f; color:white; padding:5px 12px; border-radius:12px; font-weight:600; font-size:13px;'>{$row['status']}</span>";
                                }
                           echo "</td>";

                        echo "<td>
                                <a href='manage_users.php?id=" . urlencode($row['user_id']) . "'>Edit</a> | 
                                <a href='member_action.php?action=delete&id=" . urlencode($row['user_id']) . "' 
                                   onclick='return confirm(\"Are you sure you want to delete this user?\");'>
                                   Delete
                                </a>
                              </td>";
                        echo "</tr>";
                    }
                } else {
                    echo "<tr><td colspan='7'>No users found</td></tr>";
                }
                ?>
            </tbody>
        </table>

    </div>
</div>

<div class="footer">
    FK Student Club & Event Management System © 2026. All rights reserved.
</div>

</body>
</html>

<?php
mysqli_close($link);
?>