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

if(isset($_GET['action']) && $_GET['action'] == "delete" && isset($_GET['id'])){

    $user_id = $_GET['id'];

    if($user_id == $_SESSION['user_id']){
        echo "<script>
                alert('You cannot delete your own account.');
                window.location.href='admin_manage_users.php';
              </script>";
        exit();
    }

    $stmt = $conn->prepare("DELETE FROM membership WHERE stud_id = ?");
    $stmt->bind_param("s", $user_id);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare("DELETE FROM student WHERE stud_id = ?");
    $stmt->bind_param("s", $user_id);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare("DELETE FROM admin WHERE admin_id = ?");
    $stmt->bind_param("s", $user_id);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare("DELETE FROM committe WHERE user_id = ?");
    $stmt->bind_param("s", $user_id);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare("DELETE FROM user WHERE user_id = ?");
    $stmt->bind_param("s", $user_id);

    if($stmt->execute()){
        $stmt->close();
        $conn->close();

        header("Location: admin_manage_users.php?msg=deleted");
        exit();
    } else {
        echo "Delete failed: " . $stmt->error;
    }

    $stmt->close();
}

$conn->close();
header("Location: admin_manage_users.php");
exit();
?>