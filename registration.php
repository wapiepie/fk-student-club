<?php
require_once __DIR__ . '/config.php';
session_start();
$error = '';

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

if($conn->connect_error){
    die("Connection failed: " . $conn->connect_error);
}

$conn->set_charset("utf8mb4");

if($_SERVER['REQUEST_METHOD'] === 'POST'){

    $user_id = trim($_POST['user_id']);
    $name = trim($_POST['user_name']);
    $email = trim($_POST['user_email']);
    $phone = trim($_POST['user_phone']);
    $password = password_hash($_POST['user_password'], PASSWORD_DEFAULT);
    $role = trim($_POST['user_role']);
    
    // Selesai Isu: Jika bukan student, hantar string kosong "" bukannya NULL disebabkan kekangan NOT NULL jadual user
    $program = (isset($_POST['user_program']) && $_POST['user_program'] !== "" && $role === "Student") ? $_POST['user_program'] : "";

    // Semak duplicate user_id
    $check = $conn->prepare("SELECT user_id FROM user WHERE user_id = ?");
    $check->bind_param("s", $user_id);
    $check->execute();
    $check_result = $check->get_result();

    if($check_result->num_rows > 0){
        $error = "User ID already exists. Please use another User ID.";
        $check->close();
    } else {
        $check->close(); // Tutup sejurus selepas digunakan

        // Insert ke dalam jadual user
        $stmt = $conn->prepare("
            INSERT INTO user 
            (user_id, user_name, user_email, user_phone, user_password, user_role, user_program, created_at) 
            VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
        ");

        if(!$stmt){
            die("Prepare user insert failed: " . $conn->error);
        }

        $stmt->bind_param("sssssss", $user_id, $name, $email, $phone, $password, $role, $program);

        if($stmt->execute()){

            if($role === "Student"){
                $stmt2 = $conn->prepare("INSERT INTO student (stud_id, program) VALUES (?, ?)");
                if($stmt2){
                    $stmt2->bind_param("ss", $user_id, $program);
                    $stmt2->execute();
                    $stmt2->close();
                }
            } elseif($role === "Administrator"){
                $stmt2 = $conn->prepare("INSERT INTO admin (admin_id) VALUES (?)");
                if($stmt2){
                    $stmt2->bind_param("s", $user_id);
                    $stmt2->execute();
                    $stmt2->close();
                }
            }

            // Tutup semua koneksi dengan selamat sebelum proses redirect
            $stmt->close();
            $conn->close();

            header("Location: login.php");
            exit();

        } else {
            $error = "Registration failed: " . $stmt->error;
            $stmt->close(); // Hanya tutup di sini jika execute gagal
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Account Registration</title>
<link rel="stylesheet" href="CSS/registration.css">
</head>
<body>
<div class="container">
<div class="left-side">
<img src="IMAGES/logo-umpsa.png" alt="Logo">
<p class="description">Sign up today and contribute to our mission !!</p>
</div>
<div class="right-side">
<h1>Account Registration</h1>
<?php if($error) echo "<p class='error-message' style='color: red; font-weight: 500;'>$error</p>"; ?>
<form method="POST" action="registration.php">
<label>User ID</label><input type="text" name="user_id" required>
<label>Name</label><input type="text" name="user_name" required>
<label>Email</label><input type="email" name="user_email" required>
<label>Phone</label><input type="tel" name="user_phone" required>
<label>Password</label><input type="password" name="user_password" required>
<label>User Role</label>
<select id="user_role" name="user_role" required>
<option value="">-- Select Role --</option>
<option value="Student">Student</option>
<option value="Committee">Committee</option>
<option value="Administrator">Administrator</option>
</select>

<div id="program-selection" style="display:none;">
<label>Student Program</label>
<select name="user_program">
<option value="">-- Select Program --</option>
<option value="BCY">BCY - Cyber Security</option>
<option value="BCS">BCS - Software Engineering</option>
<option value="BCM">BCM - Multimedia Software</option>
<option value="BCN">BCN - Computer Systems & Networking</option>
<option value="POSTGRADUATE">Master & PHD</option>
</select>
</div>

<button type="submit" class="gradient-button">Register</button>
</form>
</div>
</div>

<script>
const roleSelect=document.getElementById('user_role');
const programDiv=document.getElementById('program-selection');
roleSelect.addEventListener('change',()=>{
    if(roleSelect.value.toLowerCase()==='student'){
        programDiv.style.display='block';
        programDiv.querySelector('select').setAttribute('required', 'required');
    } else {
        programDiv.style.display='none';
        programDiv.querySelector('select').removeAttribute('required');
    }
});
</script>
</body>
</html>