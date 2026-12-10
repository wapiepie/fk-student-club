<?php
require_once __DIR__ . '/config.php';
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$id = $_GET['id'];

/* FETCH DATA */

$sql = "
    SELECT *
    FROM committe
    WHERE commitee_id='$id'
";

$result = $conn->query($sql);
$row = $result->fetch_assoc();

/* UPDATE */

if(isset($_POST['update'])){

    $user_id = $_POST['user_id'];
    $club_id = $_POST['club_id'];
    $committee_role = $_POST['committee_role'];

    $update = "
        UPDATE committe
        SET
            user_id='$user_id',
            club_id='$club_id',
            committee_role='$committee_role'
        WHERE commitee_id='$id'
    ";

    if($conn->query($update) === TRUE){

        echo "
        <script>
            alert('Committee Updated Successfully!');
            window.location='committee.php';
        </script>
        ";
    }
}
?>

<!DOCTYPE html>
<html>
<head>

<title>Edit Committee</title>

<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">

<style>

body{
    font-family:'Poppins',sans-serif;
    background:#f5f7fa;
    padding:40px;
}

.container{
    width:450px;
    background:white;
    margin:auto;
    padding:30px;
    border-radius:20px;
    box-shadow:0 10px 30px rgba(0,0,0,0.1);
}

h2{
    text-align:center;
    margin-bottom:30px;
}

.form-group{
    margin-bottom:20px;
}

label{
    display:block;
    margin-bottom:8px;
    font-weight:500;
}

select,
input{
    width:100%;
    padding:12px;
    border:1px solid #ddd;
    border-radius:10px;
    box-sizing:border-box;
}

button{
    width:100%;
    padding:12px;
    border:none;
    background:#3a7a5e;
    color:white;
    border-radius:10px;
    font-weight:600;
    cursor:pointer;
}

</style>

</head>

<body>

<div class="container">

<h2>Edit Committee Member</h2>

<form method="POST">

<div class="form-group">

<label>User</label>

<select name="user_id" required>

<?php

$user_query = $conn->query("SELECT * FROM user");

while($user = $user_query->fetch_assoc()){

?>

<option value="<?php echo $user['user_id']; ?>"

<?php
if($user['user_id'] == $row['user_id']){
    echo "selected";
}
?>

>

<?php echo $user['user_name']; ?>

</option>

<?php } ?>

</select>

</div>

<div class="form-group">

<label>Club</label>

<select name="club_id" required>

<?php

$club_query = $conn->query("SELECT * FROM club");

while($club = $club_query->fetch_assoc()){

?>

<option value="<?php echo $club['club_id']; ?>"

<?php
if($club['club_id'] == $row['club_id']){
    echo "selected";
}
?>

>

<?php echo $club['club_name']; ?>

</option>

<?php } ?>

</select>

</div>

<div class="form-group">

<label>Committee Role</label>

<input
type="text"
name="committee_role"
value="<?php echo $row['committee_role']; ?>"
required>

</div>

<button type="submit" name="update">
    Update Committee
</button>

</form>

</div>

</body>
</html>