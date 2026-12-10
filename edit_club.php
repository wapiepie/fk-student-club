<?php
require_once __DIR__ . '/config.php';

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

$id = $_GET['id'];

$sql = "SELECT * FROM club WHERE club_id='$id'";
$result = $conn->query($sql);
$row = $result->fetch_assoc();

if(isset($_POST['update'])){

    $club_name = $_POST['club_name'];
    $advisor_name = $_POST['advisor_name'];
    $status = $_POST['status'];

    $update = "
        UPDATE club
        SET
        club_name='$club_name',
        advisor_name='$advisor_name',
        status='$status'
        WHERE club_id='$id'
    ";

    if($conn->query($update) === TRUE){

        echo "
        <script>
            alert('Club Updated Successfully');
            window.location='info.php';
        </script>
        ";

    }

}

?>

<!DOCTYPE html>
<html>
<head>

<title>Edit Club</title>

<style>

body{
    font-family:Poppins;
    background:#f5f7fa;
}

.container{
    width:400px;
    margin:60px auto;
    background:white;
    padding:30px;
    border-radius:20px;
}

input, select{
    width:100%;
    padding:12px;
    margin-bottom:20px;
}

button{
    width:100%;
    padding:12px;
    background:#2a5a4e;
    color:white;
    border:none;
}

</style>

</head>

<body>

<div class="container">

<h2>Edit Club</h2>

<form method="POST">

<input type="text"
name="club_name"
value="<?php echo $row['club_name']; ?>"
required>

<input type="text"
name="advisor_name"
value="<?php echo $row['advisor_name']; ?>"
required>

<select name="status">

<option value="Active">Active</option>

<option value="Inactive">Inactive</option>

</select>

<button type="submit" name="update">
Update Club
</button>

</form>

</div>

</body>
</html>