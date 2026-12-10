<?php
require_once __DIR__ . '/config.php';
session_start();

if(!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== "Administrator"){
    header("Location: login.php");
    exit();
}

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
if($conn->connect_error){
    die("Connection failed: " . $conn->connect_error);
}

if(!isset($_GET['id'])){
    header("Location: admin_manage_users.php");
    exit();
}

$user_id = $_GET['id'];

$stmt = $conn->prepare("SELECT * FROM user WHERE user_id = ?");
$stmt->bind_param("s", $user_id);
$stmt->execute();
$result = $stmt->get_result();

if($result->num_rows == 0){
    die("User not found.");
}

$user = $result->fetch_assoc();
$stmt->close();

if($_SERVER['REQUEST_METHOD'] === 'POST'){
    $name = $_POST['user_name'];
    $email = $_POST['user_email'];
    $phone = $_POST['user_phone'];
    $role = $_POST['user_role'];
    $program = $_POST['user_program'];

    $stmt = $conn->prepare("
        UPDATE user 
        SET user_name = ?, user_email = ?, user_phone = ?, user_role = ?, user_program = ?
        WHERE user_id = ?
    ");
    $stmt->bind_param("ssssss", $name, $email, $phone, $role, $program, $user_id);

    if($stmt->execute()){
        header("Location: admin_manage_users.php?msg=updated");
        exit();
    } else {
        $error = "Update failed: " . $stmt->error;
    }

    $stmt->close();
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Edit User</title>
<link rel="stylesheet" href="CSS/manage_users.css">


</head>

<body>

<div class="sidebar">
    <img src="IMAGES/logo-umpsa.png" class="logo" alt="Logo">
    <div class="sidebar-title">FK Student Club & Event Management System</div>
    <ul>
        <li><a href="admin dashboard.php">🏠 Dashboard</a></li>
        <li><a href="view_analytics_report.php">📊 Faculty Engagement Rankings</a></li>
        <li><a href="admin_manage_users.php">👤 Manage Users</a></li>
    </ul>
</div>

<div class="topbar">
    <div class="dropdown">
        <div class="profile-wrapper">
            <div class="profile-circle">A</div>
            <span class="dropdown-icon">▼</span>
        </div>
        <div class="dropdown-content-top">
            <a href="logout.php">Logout</a>
        </div>
    </div>
</div>

<div class="content">
    <div class="edit-box">
        <h2>Edit User</h2>

        <?php if(isset($error)){ ?>
            <p style="color:red;"><?php echo $error; ?></p>
        <?php } ?>

        <form method="POST">
            <label>User ID</label>
            <input type="text" value="<?php echo htmlspecialchars($user['user_id']); ?>" disabled>

            <label>Name</label>
            <input type="text" name="user_name" value="<?php echo htmlspecialchars($user['user_name']); ?>" required>

            <label>Email</label>
            <input type="email" name="user_email" value="<?php echo htmlspecialchars($user['user_email']); ?>" required>

            <label>Phone</label>
            <input type="text" name="user_phone" value="<?php echo htmlspecialchars($user['user_phone']); ?>" required>

            <label>Role</label>
            <select name="user_role" required>
                <option value="Student" <?php if($user['user_role']=="Student") echo "selected"; ?>>Student</option>
                <option value="Committee" <?php if($user['user_role']=="Committee") echo "selected"; ?>>Committee</option>
                <option value="Administrator" <?php if($user['user_role']=="Administrator") echo "selected"; ?>>Administrator</option>
            </select>

            <label>Program</label>
            <select name="user_program">
                <option value="">-- None --</option>
                <option value="BCY" <?php if($user['user_program']=="BCY") echo "selected"; ?>>BCY</option>
                <option value="BCS" <?php if($user['user_program']=="BCS") echo "selected"; ?>>BCS</option>
                <option value="BCM" <?php if($user['user_program']=="BCM") echo "selected"; ?>>BCM</option>
                <option value="BCN" <?php if($user['user_program']=="BCN") echo "selected"; ?>>BCN</option>
                <option value="POSTGRADUATE" <?php if($user['user_program']=="POSTGRADUATE") echo "selected"; ?>>Master & PHD</option>
            </select>

            <button type="submit" class="btn-update">Update User</button>
            <a href="admin_manage_users.php" class="btn-cancel">Cancel</a>
        </form>
    </div>
</div>

<div class="footer">
    FK Student Club & Event Management System © 2026. All rights reserved.
</div>

</body>
</html>