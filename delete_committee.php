<?php
require_once __DIR__ . '/config.php';
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$id = $_GET['id'];

$delete = "
    DELETE FROM committe
    WHERE commitee_id='$id'
";

if($conn->query($delete) === TRUE){

    echo "
    <script>
        alert('Committee Deleted Successfully!');
        window.location='committee.php';
    </script>
    ";
}
?>