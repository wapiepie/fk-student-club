<?php
require_once __DIR__ . '/config.php';
session_start();

// Enforce strict cache prevention headers
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

require_once 'lib/phpqrcode/qrlib.php';
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$qr_status_msg = "";
$generated_qr = "";
$display_token = "";

// =====================================================================
// HANDLE CREATE NEW QR CHECK-IN SLOT (UPDATED TO SAVE PATH)
// =====================================================================
if(isset($_POST['generate_qr'])) {
    $raw_event_id = trim($_POST['qr_event_id']);
    $start_time = $conn->real_escape_string(trim($_POST['start_time']));
    $end_time = $conn->real_escape_string(trim($_POST['end_time']));
    
    $stmt_evt = $conn->prepare("SELECT eventTitle, eventID FROM event WHERE eventID = ?");
    $stmt_evt->bind_param("s", $raw_event_id);
    $stmt_evt->execute();
    $stmt_evt->store_result();
    
    if ($stmt_evt->num_rows > 0) {
        $stmt_evt->bind_result($event_title, $db_event_id);
        $stmt_evt->fetch();
        $stmt_evt->close();
        
        if (is_numeric($db_event_id)) {
            $event_id = 'EVT' . rand(10000, 99999);
            
            $update_evt_table = $conn->prepare("UPDATE event SET eventID = ? WHERE eventID = ?");
            $update_evt_table->bind_param("ss", $event_id, $db_event_id);
            $update_evt_table->execute();
            $update_evt_table->close();
        } else {
            $event_id = $db_event_id;
        }
        
        $slot_id = "SLOT_" . rand(10000, 99999);
        $qr_token = "ATT_" . bin2hex(random_bytes(5));
        $display_token = $qr_token;
        
        $qr_filename = "QR_" . $slot_id . ".png";
        $qr_folder = "QR_Codes";
        $qr_filepath = $qr_folder . "/" . $qr_filename;
        
        if (!file_exists($qr_folder)) {
            mkdir($qr_folder, 0777, true);
        }
        
        QRCode::png($qr_token, $qr_filepath, QR_ECLEVEL_H, 6, 2);
        
        if (file_exists($qr_filepath)) {
            // UPDATED: Now saving $qr_filepath into the new qr_path database column
            $stmt_slot = $conn->prepare("INSERT INTO attendance_slot (slot_id, eventID, qr_token, start_time, end_time, qr_path) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt_slot->bind_param("ssssss", $slot_id, $event_id, $qr_token, $start_time, $end_time, $qr_filepath);
            
            if ($stmt_slot->execute()) {
                $generated_qr = $qr_filepath;
                $qr_status_msg = "<div style='color: green; background: #e8f5e9; padding: 15px; border-radius: 8px; margin-bottom: 25px; text-align:center;'>✅ Secure check-in slot created successfully for <b>" . htmlspecialchars($event_title) . "</b> (ID: " . htmlspecialchars($event_id) . ").</div>";
            } else {
                $qr_status_msg = "<div style='color: red; background: #ffebee; padding: 15px; border-radius: 8px; margin-bottom: 25px; text-align:center;'>❌ Database Error: Failed to save slot record. " . $conn->error . "</div>";
            }
            $stmt_slot->close();
        } else {
            $qr_status_msg = "<div style='color: red; background: #ffebee; padding: 15px; border-radius: 8px; margin-bottom: 25px; text-align:center;'>❌ File Error: Could not generate physical QR graphic file.</div>";
        }
    } else {
        $qr_status_msg = "<div style='color: red; background: #ffebee; padding: 15px; border-radius: 8px; margin-bottom: 25px; text-align:center;'>❌ Target Event selection missing or invalid.</div>";
        if(isset($stmt_evt)) { $stmt_evt->close(); }
    }
}

// =====================================================================
// HANDLE UPDATE / EXTEND / POSTPONE TIMELINE WINDOWS
// =====================================================================
if(isset($_POST['update_slot_timeline'])){
    $slot_id = $conn->real_escape_string($_POST['slot_id']);
    $new_start = $conn->real_escape_string($_POST['start_time']);
    $new_end = $conn->real_escape_string($_POST['end_time']);
    
    $update_stmt = $conn->prepare("UPDATE attendance_slot SET start_time=?, end_time=? WHERE slot_id=?");
    $update_stmt->bind_param("sss", $new_start, $new_end, $slot_id);
    
    if($update_stmt->execute()){
        $qr_status_msg = "<div style='color: green; background: #e8f5e9; padding: 15px; border-radius: 8px; margin-bottom: 25px; text-align:center;'>🔄 Timeline window successfully updated/extended!</div>";
    } else {
        $qr_status_msg = "<div style='color: red; background: #ffebee; padding: 15px; border-radius: 8px; margin-bottom: 25px; text-align:center;'>❌ Timeline adjustment failed.</div>";
    }
    $update_stmt->close();
}

// =====================================================================
// HANDLE DELETE / CLOSE ACTIVE SLOT
// =====================================================================
if(isset($_GET['delete_slot'])){
    $del_slot_id = $conn->real_escape_string($_GET['delete_slot']);
    $conn->query("DELETE FROM attendance_slot WHERE slot_id='$del_slot_id'");
    header("Location: qr.php");
    exit();
}

/* =====================================================
   FETCH ACTIVE ATTENDANCE SLOTS
===================================================== */
$active_slots_sql = "
    SELECT 
        s.slot_id, 
        s.eventID, 
        s.start_time, 
        s.end_time, 
        s.qr_token,
        s.qr_path,
        e.eventTitle 
    FROM attendance_slot s
    JOIN event e ON s.eventID = e.eventID
    ORDER BY s.start_time DESC
";
$active_slots_result = $conn->query($active_slots_sql);
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Generate Event QR Code</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">
<style>
body{ margin:0; font-family:'Poppins',sans-serif; background:linear-gradient(135deg,#f5f7fa 0%,#e9eef5 100%); min-height:100vh; }
.sidebar{ width:260px;
    /* CHANGED TO MODERN VIBRANT PINK */
    background: #00A19C;
    height:100vh;
    position:fixed;
    left:0;
    top:0;
    padding:25px 20px;
    color:#e8edf2;
    z-index:100;
    box-sizing:border-box; }
.logo-container{ background:white; border-radius:15px; padding:10px; margin-bottom:30px; text-align:center; box-shadow:0 5px 15px rgba(0,0,0,0.15); }
.logo-container img{ width:110px; }
.sidebar ul{ list-style:none; padding:0; margin:0; }
.sidebar ul li{ margin:8px 0; }
.sidebar ul li a{ color:#e8edf2; text-decoration:none; display:block; padding:12px 15px; border-radius:12px; font-size:14px; transition:0.3s; }
.sidebar ul li a:hover, .sidebar ul li a.active{ background:rgba(255,255,255,0.15); transform:translateX(5px); }
.topbar{ margin-left:260px; height:70px; background:#ffffff; box-shadow:0 2px 15px rgba(0,0,0,0.05); display:flex; justify-content:space-between; align-items:center; padding:0 35px; position:fixed; top:0; left:0; right:0; z-index:99; border-bottom:1px solid rgba(0,0,0,0.05); }
.dropdown{ position:relative; display:inline-block; }
.profile-wrapper{ display:flex; align-items:center; cursor:pointer; background:#f0f2f5; padding:6px 15px; border-radius:50px; }
.profile-circle{ width:30px; height:30px; background:linear-gradient(135deg,#3a7a5e,#1e4e3a); color:white; border-radius:50%; display:flex; justify-content:center; align-items:center; font-weight:bold; margin-right:8px; }
.dropdown-content-top{ display:none; position:absolute; right:0; top:45px; background:white; min-width:160px; box-shadow:0 10px 30px rgba(0,0,0,0.1); border-radius:12px; overflow:hidden; }
.dropdown:hover .dropdown-content-top{ display:block; }
.dropdown-content-top a{ display:block; padding:12px 18px; color:#4a5a6a; text-decoration:none; font-size:13px; }
.dropdown-content-top a:hover{ background:#f5f7fa; }
.content{ margin-left:260px; padding:100px 30px 30px; }
.card{ background:white; padding:40px; border-radius:20px; box-shadow:0 15px 40px rgba(0,0,0,0.05); margin: 0 auto 30px auto; max-width: 800px; }
.section-title{ text-align:center; font-size:22px; font-weight:600; color:#2c3e4e; margin-bottom:10px; }
.form-group{ margin-bottom:20px; }
.form-group label{ display:block; margin-bottom:8px; font-weight:500; color:#2c3e4e; }
.form-group input, .form-group select{ width:100%; padding:12px; border:1px solid #dcdfe5; border-radius:10px; box-sizing:border-box; font-family:inherit; }
.save-btn{ width:100%; background:linear-gradient(135deg,#3a7a5e,#2a5a4e); color:white; border:none; padding:15px; border-radius:10px; cursor:pointer; font-weight:600; font-size: 15px; margin-top: 10px; }

table{ width:100%; border-collapse:separate; border-spacing:0 10px; margin-top: 15px; }
table th{ color:#8a9aaa; font-size:12px; text-transform:uppercase; padding:10px 20px; text-align:left; }
table td{ background:#f9fafc; padding:15px 20px; font-size:14px; vertical-align: middle; }
table tr td:first-child{ border-radius:12px 0 0 12px; }
table tr td:last-child{ border-radius:0 12px 12px 0; }

table th:last-child, table td:last-child {
    width: 360px; /* Expanded slightly to handle the 3rd button smoothly */
    text-align: center;
}
.action-btn{ border:none; padding:8px 12px; border-radius:6px; cursor:pointer; font-size:12px; font-weight:500; text-decoration:none; display: inline-block; white-space: nowrap; }
.edit-btn{ background:#e3f2fd; color:#1976d2; margin-right:5px; }
.view-btn{ background:#e8f5e9; color:#2e7d32; margin-right:5px; }
.delete-btn{ background:#ffebee; color:#d32f2f; }

/* MODAL BOX STYLING */
.qr-modal { display:none; position:fixed; z-index:9999; left:0; top:0; width:100%; height:100%; background:rgba(0,0,0,0.5); }
.qr-modal-content { background:white; width:340px; padding:30px; border-radius:20px; position:relative; margin:12% auto; text-align:center; box-shadow: 0 10px 25px rgba(0,0,0,0.2); }
.qr-modal-close { position:absolute; top:12px; right:18px; font-size:24px; cursor:pointer; color:#aaa; font-weight:bold; }
.qr-modal-close:hover { color:black; }

.footer{ text-align:center; padding:20px; color:#8a9aaa; margin-left:260px; font-size:12px; }
</style>
</head>
<body>

<div class="sidebar">
    <div class="logo-container">
        <img src="IMAGES/logo-umpsa.png" alt="Logo" onerror="this.src='IMAGES/logoump.jpg';">    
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
    <div style="font-weight:600; color:#2c3e4e; font-size:16px;">Committee Management Link</div>
    <div class="dropdown">
        <div class="profile-wrapper">
            <div class="profile-circle">A</div>
            <span style="font-size:14px; font-weight:500; color:#2c3e4e;">Admin</span>
        </div>
        <div class="dropdown-content-top">
            <a href="#">Admin Profile</a>
            <a href="#">System Settings</a>
            <a href="logout.php" style="color:#d9534f;">Logout</a>
        </div>
    </div>
</div>

<div class="content">

    <div class="card">
        <?php
        if(isset($_GET['extend_slot'])) {
            $target_slot_id = $conn->real_escape_string($_GET['extend_slot']);
            $edit_res = $conn->query("SELECT s.*, e.eventTitle FROM attendance_slot s JOIN event e ON s.eventID=e.eventID WHERE s.slot_id='$target_slot_id'");
            if($edit_res && $edit_res->num_rows > 0) {
                $edit_slot = $edit_res->fetch_assoc();
        ?>
            <div style="background: #fff3cd; padding: 15px; border-radius: 8px; margin-bottom: 20px; border-left: 4px solid #f0ad4e; display: flex; justify-content: space-between; align-items: center;">
                <span style="color: #856404; font-weight: 500;">⏳ Adjusting Timeline for: <b><?php echo htmlspecialchars($edit_slot['eventTitle']); ?></b></span>
                <a href="qr.php" style="color: #d32f2f; text-decoration: none; font-size: 13px; font-weight: 600;">✖ Cancel Adjustment</a>
            </div>

            <form method="POST" action="qr.php">
                <input type="hidden" name="slot_id" value="<?php echo $edit_slot['slot_id']; ?>">
                
                <div class="form-group">
                    <label>Slot Open Window (New Start Time):</label>
                    <input type="datetime-local" name="start_time" value="<?php echo date('Y-m-d\TH:i', strtotime($edit_slot['start_time'])); ?>" required>
                </div>
                
                <div class="form-group">
                    <label>Slot Closing Threshold (New End Time / Extend):</label>
                    <input type="datetime-local" name="end_time" value="<?php echo date('Y-m-d\TH:i', strtotime($edit_slot['end_time'])); ?>" required>
                </div>
                
                <button type="submit" name="update_slot_timeline" class="save-btn" style="background: linear-gradient(135deg, #f0ad4e, #e67e22);">Apply Timeline Changes</button>
            </form>
        <?php
            }
        } else {
        ?>
            <div class="section-title">🖨️ Generate Event QR Code</div>
            <p style="font-size: 14px; color: #5a6e7c; text-align: center; margin-bottom: 30px;">Configure your target event and operating timelines below to establish active validation slots.</p>
            
            <?php if (!empty($qr_status_msg)) echo $qr_status_msg; ?>
            
            <form method="POST" action="qr.php">
                <div class="form-group">
                    <label>Target Event mapping:</label>
                    <select name="qr_event_id" required>
                        <option value="">-- Select Event --</option>
                        <?php
                        $events_list_query = $conn->query("SELECT eventID, eventTitle FROM event ORDER BY eventDateTime DESC");
                        if ($events_list_query && $events_list_query->num_rows > 0) {
                            while($evt = $events_list_query->fetch_assoc()){
                                echo "<option value='".htmlspecialchars($evt['eventID'])."'>".htmlspecialchars($evt['eventTitle'])."</option>";
                            }
                        }
                        ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label>Slot Open Window (Start Time):</label>
                    <input type="datetime-local" name="start_time" required>
                </div>
                
                <div class="form-group">
                    <label>Slot Closing Threshold (End Time):</label>
                    <input type="datetime-local" name="end_time" required>
                </div>
                
                <button type="submit" name="generate_qr" class="save-btn">Generate Target Slot & QR</button>
            </form>
        <?php } ?>

        <?php if (!empty($generated_qr)): ?>
            <div style="text-align: center; margin-top: 35px; padding: 25px; background: #f9fafc; border-radius: 12px; border: 2px dashed #3a7a5e;">
                <h4 style="color: #2c3e4e; margin-top: 0; margin-bottom: 12px;">Active Check-in Portal Ready:</h4>
                <img src="<?php echo htmlspecialchars($generated_qr); ?>" alt="Secure Token QR Code" style="border: 6px solid #fff; box-shadow: 0 4px 15px rgba(0,0,0,0.1); border-radius: 12px; max-width: 250px;"><br>
                
                <span style="font-size: 14px; color: #6a7a8a; display: block; margin: 12px 0;">
                    Target ID: <strong><?php echo htmlspecialchars($event_id); ?></strong><br>
                    Secure Token Encoded: <strong style="color: #3a7a5e;"><?php echo htmlspecialchars($display_token); ?></strong>
                </span>
                
                <a href="<?php echo htmlspecialchars($generated_qr); ?>" download style="display: inline-block; margin-top: 10px; font-size: 14px; color: white; background: #3a7a5e; padding: 10px 20px; border-radius: 8px; font-weight: 600; text-decoration: none; box-shadow: 0 4px 10px rgba(58,122,94,0.3);">
                    📥 Download Standard Graphic
                </a>
            </div>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="section-title" style="font-size: 18px; text-align: left; margin-bottom: 15px;">📋 Active Checking Slots Overview</div>
        <table>
            <thead>
                <tr>
                    <th>Event Title</th>
                    <th>Start Window</th>
                    <th>Closing Threshold</th>
                    <th style="text-align: center;">Timeline Tuning Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php
            if($active_slots_result && $active_slots_result->num_rows > 0){
                while($slot = $active_slots_result->fetch_assoc()){
                    $path = !empty($slot['qr_path']) ? htmlspecialchars($slot['qr_path']) : '';
            ?>
                <tr>
                    <td><strong><?php echo htmlspecialchars($slot['eventTitle']); ?></strong></td>
                    <td><?php echo date('d M, h:i A', strtotime($slot['start_time'])); ?></td>
                    <td><?php echo date('d M, h:i A', strtotime($slot['end_time'])); ?></td>
                    <td style="text-align: center;">
                        <?php if(!empty($path)): ?>
                            <button type="button" class="action-btn view-btn" onclick="showQRModal('<?php echo $path; ?>', '<?php echo htmlspecialchars($slot['eventTitle']); ?>', '<?php echo htmlspecialchars($slot['qr_token']); ?>')">🔍 View QR</button>
                        <?php else: ?>
                            <button type="button" class="action-btn view-btn" style="opacity: 0.4; cursor: not-allowed;" disabled title="No saved path found for legacy row">🔍 View QR</button>
                        <?php endif; ?>

                        <a href="?extend_slot=<?php echo $slot['slot_id']; ?>" class="action-btn edit-btn">Extend / Postpone</a>
                        <a href="?delete_slot=<?php echo $slot['slot_id']; ?>" class="action-btn delete-btn" onclick="return confirm('Close validation capabilities for this checking window?');">Close Slot</a>
                    </td>
                </tr>
            <?php
                }
            } else {
                echo "<tr><td colspan='4' style='text-align:center; color:#8a9aaa; font-style:italic;'>No active QR check-in slots found in database.</td></tr>";
            }
            ?>
            </tbody>
        </table>
    </div>

</div>

<div id="viewQrModal" class="qr-modal">
    <div class="qr-modal-content">
        <span class="qr-modal-close" onclick="closeQRModal()">&times;</span>
        <h4 id="modalEventTitle" style="color: #2c3e4e; margin-top:0; margin-bottom: 15px;"></h4>
        <img id="modalQrImg" src="" alt="Event QR" style="border: 4px solid #eee; border-radius: 8px; max-width: 200px; width: 100%;"><br>
        <span style="font-size: 12px; color: #6a7a8a; display: block; margin: 10px 0;">
            Token: <strong id="modalQrToken" style="color: #3a7a5e;"></strong>
        </span>
        <a id="modalDownloadLink" href="" download style="display: inline-block; margin-top: 5px; font-size: 13px; color: white; background: #3a7a5e; padding: 8px 16px; border-radius: 6px; font-weight: 600; text-decoration: none;">📥 Download Graphic</a>
    </div>
</div>

<script>
function showQRModal(imgPath, eventTitle, token) {
    document.getElementById('modalQrImg').src = imgPath;
    document.getElementById('modalEventTitle').innerText = eventTitle;
    document.getElementById('modalQrToken').innerText = token;
    document.getElementById('modalDownloadLink').href = imgPath;
    document.getElementById('viewQrModal').style.display = "block";
}

function closeQRModal() {
    document.getElementById('viewQrModal').style.display = "none";
}

window.onclick = function(event) {
    let modal = document.getElementById('viewQrModal');
    if (event.target == modal) {
        modal.style.display = "none";
    }
}
</script>

</body>
</html>
<?php $conn->close(); ?>