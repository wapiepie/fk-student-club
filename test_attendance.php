// ==========================================================================
// DYNAMIC TIME-BASED ATTENDANCE CAPTURE LOGIC
// ==========================================================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['qr_checkin'])) {
    // Sanitize the submitted Event ID/Token
    $qr_event_id = $conn->real_escape_string(trim($_POST['event_qr_token']));
    
    // Step A: Query both the Event Title AND the scheduled Start Time (eventDateTime)
    $stmt_evt = $conn->prepare("SELECT eventTitle, eventDateTime FROM event WHERE eventID = ?");
    $stmt_evt->bind_param("s", $qr_event_id);
    $stmt_evt->execute();
    $stmt_evt->store_result();
    
    if ($stmt_evt->num_rows > 0) {
        $stmt_evt->bind_result($evt_title, $evt_date);
        $stmt_evt->fetch();
        
        // Step B: Check if the student has ALREADY checked in to this event
        $stmt_dup = $conn->prepare("SELECT attendanceID FROM attendance WHERE eventID = ? AND stud_id = ?");
        $stmt_dup->bind_param("ss", $qr_event_id, $stud_id);
        $stmt_dup->execute();
        $stmt_dup->store_result();
        
        if ($stmt_dup->num_rows > 0) {
            // Duplicate detected: Reject check-in
            $checkin_msg = "<div class='alert alert-warning'>⚠️ Check-in Rejected: You have already verified attendance for <b>" . htmlspecialchars($evt_title) . "</b>.</div>";
        } else {
            // Step C: Calculate the Time Difference dynamically
            $event_timestamp = strtotime($evt_date); // Event start time from database
            $current_timestamp = time();             // Current live server time
            
            // Calculate difference in minutes
            // (If negative, the student is checking in early before the event starts)
            $diff_minutes = ($current_timestamp - $event_timestamp) / 60;
            
            // Step D: Apply Threshold Rules to set Status and Points
            if ($diff_minutes <= 15) {
                // Early or within 15-minute grace period
                $status = "Present";
                $points_awarded = "10";
                $badge_color = "alert-success";
            } elseif ($diff_minutes <= 60) {
                // Checked in between 15 and 60 minutes late
                $status = "Late";
                $points_awarded = "5"; // Deducted merit points for late arrival
                $badge_color = "alert-warning";
            } else {
                // Checked in over 60 minutes late -> Marked as Absent
                $status = "Absent";
                $points_awarded = "0";
                $badge_color = "alert-danger";
            }

            // Generate unique Attendance ID
            $new_att_id = "ATT" . rand(1000, 9999);
            
            // Execute INSERT into the native attendance table
            // Matches schema column spelling 'PiointsAwarded' exactly
            $stmt_ins = $conn->prepare("INSERT INTO attendance (attendanceID, eventID, stud_id, CheckInDateTime, AttendanceStatus, PiointsAwarded) VALUES (?, ?, ?, NOW(), ?, ?)");
            $stmt_ins->bind_param("sssss", $new_att_id, $qr_event_id, $stud_id, $status, $points_awarded);
            
            if ($stmt_ins->execute()) {
                $checkin_msg = "<div class='alert {$badge_color}'><b>Status: {$status}</b><br>Successfully recorded attendance for <b>" . htmlspecialchars($evt_title) . "</b>! (+{$points_awarded} Points)</div>";
            } else {
                $checkin_msg = "<div class='alert alert-danger'>❌ System Error: Could not save attendance record. " . $conn->error . "</div>";
            }
            $stmt_ins->close();
        }
        $stmt_dup->close();
    } else {
        // Event ID not found in database
        $checkin_msg = "<div class='alert alert-danger'>❌ Check-in Failed: Invalid Event ID. Please verify the code and try again.</div>";
    }
    $stmt_evt->close();
}
// ==========================================================================