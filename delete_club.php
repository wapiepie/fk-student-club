<?php
require_once __DIR__ . '/config.php';

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

$id = $_GET['id'];

$delete = "DELETE FROM club WHERE club_id='$id'";

if($conn->query($delete) === TRUE){

    echo "
    <script>
        alert('Club Deleted Successfully');
        window.location='info.php';
    </script>
    ";

} else {

    echo "
    <script>
        alert('Delete Failed');
        window.location='info.php';
    </script>
    ";

}

?>