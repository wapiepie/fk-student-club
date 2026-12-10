<?php
require_once __DIR__ . '/config.php';
session_start();

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

/* =====================================================
   AUTOMATIC UNIQUE ALPHANUMERIC ID GENERATION FOR EVENTS
===================================================== */
function generateEventID($conn) {
    $maxNumericID = 0;
    
    $res = mysqli_query($conn, "SELECT eventID FROM event");
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            $currentID = $row['eventID'];
            if (strpos($currentID, 'EVT') === 0) {
                $numPart = intval(substr($currentID, 3));
                if ($numPart > $maxNumericID) {
                    $maxNumericID = $numPart;
                }
            }
        }
    }
    
    $newNumericID = $maxNumericID + 1;
    return "EVT" . str_pad($newNumericID, 3, "0", STR_PAD_LEFT);
}

/* =====================================================
   CREATE EVENT (WITH ESCAPED STRINGS & AUTO-ID)
===================================================== */
if(isset($_POST['create_event'])){
    // Generate a fresh unique EVT tracking key instead of leaving it blank
    $eventID = generateEventID($conn);

    $club_id = $conn->real_escape_string($_POST['event_club_id']);
    $eventTitle = $conn->real_escape_string($_POST['eventTitle']);
    $eventDateTime = $conn->real_escape_string($_POST['eventDateTime']);
    $venue = $conn->real_escape_string($_POST['venue']);
    $capacity = $conn->real_escape_string($_POST['capacity']);

    $insert_event = "
        INSERT INTO event
        (eventID, club_id, eventTitle, eventDateTime, venue, capacity)
        VALUES
        ('$eventID', '$club_id', '$eventTitle', '$eventDateTime', '$venue', '$capacity')
    ";

    if($conn->query($insert_event) === TRUE){
        echo "<script>alert('Event Created Successfully!'); window.location='event_management.php';</script>";
    } else {
        echo "<script>alert('Failed to Create Event: " . addslashes($conn->error) . "');</script>";
    }
}

/* =====================================================
   DELETE EVENT
===================================================== */
if(isset($_GET['delete_event'])){
    $event_id = $conn->real_escape_string($_GET['delete_event']);

    $delete = "
        DELETE FROM event
        WHERE eventID = '$event_id'
    ";

    if($conn->query($delete) === TRUE){
        echo "<script>alert('Event Deleted Successfully!'); window.location='event_management.php';</script>";
    } else {
        echo "<script>alert('Failed to Delete Event: " . addslashes($conn->error) . "');</script>";
    }
}

/* =====================================================
   UPDATE EVENT
===================================================== */
if(isset($_POST['save_update'])){
    $eventID = $conn->real_escape_string($_POST['eventID']);
    $eventTitle = $conn->real_escape_string($_POST['eventTitle']);
    $eventDateTime = $conn->real_escape_string($_POST['eventDateTime']);
    $venue = $conn->real_escape_string($_POST['venue']);
    $capacity = $conn->real_escape_string($_POST['capacity']);
    $club_id = $conn->real_escape_string($_POST['club_id']);

    $update_sql = "
        UPDATE event
        SET eventTitle = '$eventTitle',
            eventDateTime = '$eventDateTime',
            venue = '$venue',
            capacity = '$capacity',
            club_id = '$club_id'
        WHERE eventID = '$eventID'
    ";

    if($conn->query($update_sql) === TRUE){
        echo "<script>alert('Event Updated Successfully!'); window.location='event_management.php';</script>";
    } else {
        echo "<script>alert('Failed to Update Event: " . addslashes($conn->error) . "');</script>";
    }
}

/* FETCH ALL COMPILING EVENT DATA RECORDS */
$event_sql = "
    SELECT 
        e.*,
        c.club_name
    FROM event e
    LEFT JOIN club c ON e.club_id = c.club_id
    ORDER BY e.eventDateTime ASC
";
$event_result = $conn->query($event_sql);
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Event Management</title>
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

.sidebar ul{ list-style:none; padding:0; margin:0; }
.sidebar ul li{ margin:8px 0; }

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

/* FIXED: Changed left boundary from 0 to 260px to uncover hidden clickable elements */
.topbar{
    
    height:70px;
    background:#ffffff;
    box-shadow:0 2px 15px rgba(0,0,0,0.05);
    display:flex;
    justify-content:space-between;
    align-items:center;
    padding:0 35px;
    position:fixed;
    top:0;
    left:260px;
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
    margin-bottom:30px;
}

.section-title{
    text-align:center;
    font-size:22px;
    font-weight:600;
    color:#2c3e4e;
    margin-bottom:30px;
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
}

table tr td:first-child{ border-radius:12px 0 0 12px; }
table tr td:last-child{ border-radius:0 12px 12px 0; }

.action-btn{
    border:none;
    padding:8px 14px;
    border-radius:6px;
    cursor:pointer;
    font-size:12px;
    font-weight:500;
    margin:2px;
}

.edit-btn{ background:#e3f2fd; color:#1976d2; text-decoration: none; display: inline-block; }
.delete-btn{ background:#ffebee; color:#d32f2f; text-decoration: none; display: inline-block; }
.view-btn{ background:#e8f5e9; color:#2e7d32; text-decoration: none; display: inline-block; }

.event-form{
    background:#f9fafc;
    padding:20px;
    border-radius:12px;
    margin-bottom:25px;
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
.form-group select{
    width:100%;
    padding:12px;
    border:1px solid #dcdfe5;
    border-radius:10px;
    box-sizing:border-box;
    font-family: inherit;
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
    <div style="font-weight:600; color:#2c3e4e; font-size:16px;">Event Management Workspace</div>
    <div class="dropdown">
        <div class="profile-wrapper">
            <div class="profile-circle">A</div>
            <span style="font-size:14px; font-weight:500; color:#2c3e4e;">Admin</span>
        </div>
        <div class="dropdown-content-top">
            <a href="logout.php">Logout</a>
        </div>
    </div>
</div>

<div class="content">

    <div class="card" id="event-workspace-node">
        <div class="section-title">Event Operations</div>

        <?php
        if(isset($_GET['update_event'])){
            $event_id = $conn->real_escape_string($_GET['update_event']);
            $resUpdate = $conn->query("SELECT * FROM event WHERE eventID='$event_id'");
            if($resUpdate && $resUpdate->num_rows > 0){
                $ev = $resUpdate->fetch_assoc();
        ?>
            <div style="background: #fff3cd; padding: 15px; border-radius: 8px; margin-bottom: 20px; border-left: 4px solid #f0ad4e; display: flex; justify-content: space-between; align-items: center;">
                <span style="color: #856404; font-weight: 500;">Editing Event: <b><?php echo htmlspecialchars($ev['eventTitle']); ?></b></span>
                <a href="event_management.php" style="font-size: 13px; color: #e74c3c; text-decoration: none; font-weight: bold;">✖ Cancel Edit</a>
            </div>

            <form method="POST" class="event-form" style="border: 2px solid #f0ad4e;">
                <input type="hidden" name="eventID" value="<?php echo htmlspecialchars($ev['eventID']); ?>">
                <div class="form-group">
                    <label>Event Title</label>
                    <input type="text" name="eventTitle" value="<?php echo htmlspecialchars($ev['eventTitle']); ?>" required>
                </div>
                <div class="form-group">
                    <label>Date & Time</label>
                    <input type="datetime-local" name="eventDateTime" value="<?php echo date('Y-m-d\TH:i', strtotime($ev['eventDateTime'])); ?>" required>
                </div>
                <div class="form-group">
                    <label>Venue</label>
                    <input type="text" name="venue" value="<?php echo htmlspecialchars($ev['venue']); ?>">
                </div>
                <div class="form-group">
                    <label>Capacity</label>
                    <input type="number" name="capacity" value="<?php echo htmlspecialchars($ev['capacity']); ?>">
                </div>
                <div class="form-group">
                    <label>Organizing Club</label>
                    <select name="club_id" required>
                        <option value="">-- Select a Club --</option>
                        <?php
                        $club_update_result = $conn->query("SELECT club_id, club_name FROM club ORDER BY club_name ASC");
                        if ($club_update_result) {
                            while($club_update_row = $club_update_result->fetch_assoc()){
                                $selected = ($club_update_row['club_id'] == $ev['club_id']) ? "selected" : "";
                                echo "<option value='".htmlspecialchars($club_update_row['club_id'])."' $selected>".htmlspecialchars($club_update_row['club_name'])."</option>";
                            }
                        }
                        ?>
                    </select>
                </div>
                <button type="submit" name="save_update" class="save-btn" style="background: linear-gradient(135deg, #f0ad4e, #e67e22);">Save Changes</button>
            </form>

        <?php
            }
        } else {
        ?>
            <form method="POST" class="event-form">
                <div class="form-group">
                    <label>Club</label>
                    <select name="event_club_id" required>
                        <option value="">Select Club</option>
                        <?php
                        $event_clubs = $conn->query("SELECT club_id, club_name FROM club WHERE status='Active'");
                        while($club = $event_clubs->fetch_assoc()){
                        ?>
                            <option value="<?php echo $club['club_id']; ?>">
                                <?php echo htmlspecialchars($club['club_name']); ?>
                            </option>
                        <?php } ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>Event Title</label>
                    <input type="text" name="eventTitle" required>
                </div>

                <div class="form-group">
                    <label>Date & Time</label>
                    <input type="datetime-local" name="eventDateTime" required>
                </div>

                <div class="form-group">
                    <label>Venue</label>
                    <input type="text" name="venue">
                </div>

                <div class="form-group">
                    <label>Capacity</label>
                    <input type="number" name="capacity">
                </div>

                <button type="submit" name="create_event" class="save-btn">Save Event</button>
            </form>
        <?php } ?>

        <table>
            <thead>
                <tr>
                    <th>Club</th>
                    <th>Event Title</th>
                    <th>Date & Time</th>
                    <th>Venue</th>
                    <th>Capacity</th>
                    
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
            <?php if($event_result && $event_result->num_rows > 0){ ?>
                <?php while($event = $event_result->fetch_assoc()){ ?>
                <tr>
                    <td><?php echo htmlspecialchars($event['club_name']); ?></td>
                    <td><?php echo htmlspecialchars($event['eventTitle']); ?></td>
                    <td><?php echo date('d M Y, h:i A', strtotime($event['eventDateTime'])); ?></td>
                    <td><?php echo htmlspecialchars($event['venue'] ?? 'TBA'); ?></td>
                    <td><?php echo htmlspecialchars($event['capacity']); ?></td>

                    

                    <td>
                        <a href="?update_event=<?php echo $event['eventID']; ?>#event-workspace-node" class="action-btn edit-btn">
                            Update
                        </a>
                        <a href="?delete_event=<?php echo $event['eventID']; ?>" class="action-btn delete-btn" onclick="return confirm('Delete this event?');">
                            Delete
                        </a>
                    </td>
                </tr>
                <?php } ?>
            <?php } else { ?>
                <tr>
                    <td colspan="7" style="text-align:center;">No events found in database.</td>
                </tr>
            <?php } ?>
            </tbody>
        </table>

    </div>

</div>

<div class="footer">
    © 2026 UMPSA Event Management System
</div>

</body>
</html>
<?php
$conn->close();
?>