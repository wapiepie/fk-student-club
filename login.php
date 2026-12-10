<?php
require_once __DIR__ . '/config.php';
session_start();
$error='';

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
if($conn->connect_error) die("Connection failed: ".$conn->connect_error);

if($_SERVER['REQUEST_METHOD']==='POST'){
    $user_id=$_POST['user_id'];
    $password=$_POST['user_password'];
    $role=$_POST['user_role']; 


    $stmt = $conn->prepare("
        SELECT u.user_name, u.user_role, m.committee_role, u.user_password
        FROM user u
        LEFT JOIN membership m ON u.user_id = m.stud_id
        WHERE u.user_id=?
        LIMIT 1
    ");
    $stmt->bind_param("s",$user_id);
    $stmt->execute();
    $stmt->store_result();
    $stmt->bind_result($name,$db_role,$db_committee_role,$db_pass);

    if($stmt->num_rows===1){ $stmt->fetch();

        if(password_verify($password,$db_pass)){

    if($role !== $db_role){
        $error = "Selected role does not match your registered role!";
    } else {
        $_SESSION['user_id'] = $user_id;
        $_SESSION['user_name'] = $name;
        $_SESSION['user_role'] = $db_role;

        if($db_role === "Committee"){
            $_SESSION['committee_role'] = $db_committee_role ?? 'Member';
            header("Location: committee.php");
        } elseif($db_role === "Administrator"){
            header("Location: admin dashboard.php");
        } else {
            header("Location: student_dashboard.php");
        }
        exit();
    }

    } else {
    $error = "Invalid password!";
}
    } else $error="User not found!";

    $stmt->close();
}
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Login - FK Student Club</title>
<link rel="stylesheet" href="CSS/login.css">
</head>
<body>
<div class="container">
<div class="left-side">
<img src="IMAGES/logo-umpsa.png" alt="Logo">
<p class="description">Log in to access your account</p>
</div>
<div class="right-side">
<h1>Login</h1>
<?php if($error) echo "<p class='error-message'>$error</p>"; ?>
<form method="POST" action="login.php">
<label>User ID</label><input type="text" name="user_id" required>
<label>Password</label><input type="password" name="user_password" required>


<label>User Role</label>
<select name="user_role" required>
    <option value="Student">Student</option>
    <option value="Committee">Committee</option>
    <option value="Administrator">Administrator</option>
</select>
<button type="submit" class="gradient-button">Login</button>

<p style="text-align:center; margin-top:15px;">
   Please contact administrator to register your account.
   
</p>

</form>
</div>
</div>
</body>
</html>