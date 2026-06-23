<?php
session_start();
require_once '../config.php'; 

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'user') {
    header("Location: ../index.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$full_name = $_SESSION['full_name'];
$department = $_SESSION['dept'];

$message = "";
$success_trigger = false;

// Handle Booking Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['book_hall'])) {
    $coordinator = trim($_POST['coordinator']);
    $dept_raised = trim($_POST['department']);
    $hall = trim($_POST['hall_name']);
    $date = $_POST['booking_date'];
    $start = $_POST['start_time'];
    $end = $_POST['end_time'];
    $reason = trim($_POST['reason']);
    $event_name = trim($_POST['event_name']);
    
    $floor = "Ground Floor";
    if ($hall === "Thomas Alva Edison Hall (ECE)") $floor = "First Floor";
    if ($hall === "Sir Isaac Newton Hall (Civil)") $floor = "Second Floor";
    if ($hall === "Sir C.V. Raman Hall (AI&DS)") $floor = "Third Floor";
    if ($hall === "Kamarajar Auditorium (S&H)") $floor = "Oxford Block";

    // Combine event name into the purpose field tracking parameters cleanly
    $full_reason_desc = "Event: " . $event_name . " | Details: " . $reason;

    $check_stmt = $pdo->prepare("
        SELECT COUNT(*) FROM bookings 
        WHERE hall_name = ? AND booking_date = ? 
        AND hod_status != 'Rejected' AND admin_status != 'Rejected'
        AND ((start_time <= ? AND end_time > ?) OR (start_time < ? AND end_time >= ?))
    ");
    $check_stmt->execute([$hall, $date, $start, $start, $end, $end]);
    
    if ($check_stmt->fetchColumn() > 0) {
        $message = "<div class='alert error'>Conflict Error: This time slot is already taken or pending approval!</div>";
    } else {
        $ins_stmt = $pdo->prepare("
            INSERT INTO bookings (user_id, coordinator_name, department, hall_name, floor, booking_date, start_time, end_time, reason) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        if ($ins_stmt->execute([$user_id, $coordinator, $dept_raised, $hall, $floor, $date, $start, $end, $full_reason_desc])) {
            $success_trigger = true; // Flips state switch for instant JavaScript trigger redirection execution
        }
    }
}

// Fetch approved bookings for calendar processing
$cal_stmt = $pdo->query("SELECT hall_name, booking_date, start_time, end_time, department FROM bookings WHERE admin_status = 'Approved'");
$approved_slots = $cal_stmt->fetchAll();

$booked_dates_by_hall = [];
foreach ($approved_slots as $slot) {
    $booked_dates_by_hall[$slot['hall_name']][] = $slot['booking_date'];
}

// Fetch user's active personal booking details for the main dashboard reports frame table
$history_stmt = $pdo->prepare("SELECT * FROM bookings WHERE user_id = ? ORDER BY id DESC");
$history_stmt->execute([$user_id]);
$my_bookings = $history_stmt->fetchAll();

// Handle Dynamic Date-Range Report Generation
$report_bookings = [];
$from_date_val = "";
$to_date_val = "";
if (isset($_POST['generate_report'])) {
    $from_date_val = $_POST['from_date'];
    $to_date_val = $_POST['to_date'];
    
    $rep_stmt = $pdo->prepare("SELECT * FROM bookings WHERE booking_date BETWEEN ? AND ? ORDER BY booking_date ASC");
    $rep_stmt->execute([$from_date_val, $to_date_val]);
    $report_bookings = $rep_stmt->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Dashboard - AAA FMS</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Segoe UI', Arial, sans-serif; }
        body { display: flex; height: 100vh; width: 100vw; background-color: #f8fafc; overflow: hidden; }

        /* Sidebar Styling */
        .sidebar { width: 280px; height: 100vh; background-color: #0f172a; color: #ffffff; display: flex; flex-direction: column; flex-shrink: 0; }
        .sidebar-header { padding: 25px 20px; text-align: center; background-color: #1e293b; border-bottom: 1px solid #334155; }
        .sidebar-logo { height: 60px; width: auto; margin-bottom: 10px; }
        .sidebar-header .logo-text { font-size: 1.2rem; font-weight: bold; color: #38bdf8; margin-bottom: 4px; letter-spacing: 0.5px; }
        .sidebar-header .user-display-name { font-size: 0.9rem; color: #cbd5e1; font-weight: 500; }
        
        .menu-list { list-style: none; padding: 15px 0; flex-grow: 1; }
        .menu-list li button { width: 100%; text-align: left; background: none; border: none; padding: 14px 24px; color: #94a3b8; font-size: 0.95rem; font-weight: 600; cursor: pointer; transition: all 0.2s; }
        .menu-list li button:hover, .menu-list li button.active { background-color: #1e293b; color: #ffffff; border-left: 4px solid #38bdf8; }
        
        .sidebar-footer-credit { padding: 12px 20px; font-size: 0.75rem; color: #64748b; border-top: 1px solid #1e293b; text-align: center; font-weight: 600; line-height: 1.3; }
        .logout-btn { padding: 16px; text-align: center; background-color: #1e293b; color: #f87171; text-decoration: none; font-weight: bold; font-size: 0.9rem; text-transform: uppercase; border-top: 1px solid #334155; }
        .logout-btn:hover { background-color: #ef4444; color: #ffffff; }

        /* Workspace Viewports */
        .workspace-viewport { flex-grow: 1; height: 100vh; overflow-y: auto; padding: 40px; position: relative; }
        .dashboard-section { display: none; }
        .dashboard-section.active { display: block; }
        
        h2 { font-size: 1.5rem; color: #1e293b; margin-bottom: 20px; font-weight: 700; }
        h3 { font-size: 1.05rem; color: #475569; margin-bottom: 15px; font-weight: 600; }

        /* Hall Selection Grid */
        .hall-selection-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px; margin-bottom: 25px; }
        .hall-btn { background-color: #ffffff; border: 1px solid #e2e8f0; padding: 14px 10px; border-radius: 6px; font-size: 0.85rem; font-weight: 600; color: #334155; cursor: pointer; text-align: center; transition: all 0.2s; box-shadow: 0 1px 3px rgba(0,0,0,0.02); }
        .hall-btn:hover { border-color: #2563eb; color: #2563eb; background-color: #f8fafc; }
        .hall-btn.selected { background-color: #2563eb; color: #ffffff; border-color: #2563eb; }

        /* Calendar Styling */
        .calendar-card { display: none; background: #ffffff; padding: 16px; border-radius: 8px; border: 1px solid #e2e8f0; max-width: 320px; margin: 20px 0 35px 0; box-shadow: 0 4px 12px rgba(0,0,0,0.03); position: relative; }
        .calendar-grid { display: grid; grid-template-columns: repeat(7, 1fr); gap: 4px; text-align: center; margin-top: 10px; }
        .calendar-day-header { font-size: 0.7rem; font-weight: 700; color: #94a3b8; padding-bottom: 4px; text-transform: uppercase; }
        .calendar-cell { padding: 8px 0; border-radius: 4px; font-size: 0.85rem; font-weight: 600; color: #334155; background-color: #f8fafc; border: 1px solid #f1f5f9; }
        .calendar-cell.booked { background-color: #fee2e2 !important; color: #ef4444 !important; border-color: #fca5a5 !important; font-weight: 700; }
        .calendar-cell.empty { background: transparent; border: none; }

        /* Clean Forms & Container Inputs styling */
        .form-container-card, .filter-container-card { background: #ffffff; padding: 30px; border-radius: 8px; border: 1px solid #e2e8f0; max-width: 750px; box-shadow: 0 2px 8px rgba(0,0,0,0.02); margin-bottom: 25px; }
        .form-grid-row { display: flex; gap: 16px; width: 100%; margin-bottom: 14px; }
        .form-group { display: flex; flex-direction: column; gap: 6px; flex: 1; }
        .form-group label { font-size: 0.8rem; font-weight: 700; color: #475569; text-transform: uppercase; }
        .form-group input, .form-group select, .form-group textarea { padding: 10px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 0.9rem; color: #334155; outline: none; background-color: #ffffff; }
        .form-group input[readonly] { background-color: #f1f5f9; color: #64748b; border-color: #cbd5e1; cursor: not-allowed; }
        
        .btn-primary { background-color: #2563eb; color: #ffffff; border: none; padding: 12px 24px; font-size: 0.9rem; font-weight: 600; border-radius: 6px; cursor: pointer; text-transform: uppercase; display: inline-flex; align-items: center; justify-content: center; gap: 8px; }
        .btn-primary:hover { background-color: #1d4ed8; }
        .btn-print { background-color: #0f172a; margin-left: 10px; }
        .btn-print:hover { background-color: #1e293b; }

        /* Tables layout logic */
        table { width: 100%; border-collapse: collapse; background: #ffffff; border-radius: 8px; overflow: hidden; border: 1px solid #e2e8f0; margin-top: 10px; box-shadow: 0 2px 5px rgba(0,0,0,0.01); }
        th, td { padding: 14px 18px; text-align: left; border-bottom: 1px solid #e2e8f0; font-size: 0.9rem; }
        th { background-color: #f8fafc; color: #64748b; font-weight: 700; text-transform: uppercase; font-size: 0.75rem; letter-spacing: 0.5px; }
        
        .status-badge { padding: 4px 12px; border-radius: 50px; font-size: 0.75rem; font-weight: 700; text-transform: uppercase; display: inline-block; }
        .status-badge-Pending { background-color: #fef3c7; color: #d97706; }
        .status-badge-Approved { background-color: #dcfce7; color: #15803d; }
        .status-badge-Rejected { background-color: #fee2e2; color: #b91c1c; }

        .alert { padding: 12px; border-radius: 6px; margin-bottom: 20px; font-weight: 600; font-size: 0.9rem; }
        .alert.error { background-color: #fee2e2; color: #b91c1c; border-left: 4px solid #dc2626; }

        /* Beautiful Popup Overlay styling block */
        .popup-success-overlay { display: none; position: fixed; inset: 0; background-color: rgba(15, 23, 42, 0.6); z-index: 9999; justify-content: center; align-items: center; backdrop-filter: blur(2px); }
        .popup-success-card { background-color: #ffffff; padding: 35px 40px; border-radius: 12px; box-shadow: 0 20px 25px -5px rgba(0,0,0,0.15); text-align: center; max-width: 400px; width: 90%; animation: popScale 0.25s cubic-bezier(0.34, 1.56, 0.64, 1); }
        .popup-icon-circle { width: 60px; height: 60px; background-color: #dcfce7; color: #16a34a; font-size: 2rem; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 15px auto; font-weight: bold; }
        .popup-success-card h4 { font-size: 1.3rem; color: #0f172a; margin-bottom: 8px; font-weight: 700; }
        .popup-success-card p { font-size: 0.9rem; color: #64748b; font-weight: 500; }

        @keyframes popScale {
            0% { transform: scale(0.8); opacity: 0; }
            100% { transform: scale(1); opacity: 1; }
        }

        @media print {
            body { background: #ffffff; }
            .sidebar, .hall-selection-grid, #interactive-calendar-card, .filter-container-card, h2, h3, .btn-primary { display: none !important; }
            .workspace-viewport { padding: 0; overflow: visible; height: auto; width: 100%; }
            #booking-reports-tab { display: block !important; }
            .print-header { display: block !important; text-align: center; margin-bottom: 30px; border-bottom: 2px solid #000000; padding-bottom: 15px; }
            .print-header h1 { font-size: 1.6rem; color: #cc0000; margin-bottom: 5px; }
            table { border: 1px solid #000000; }
            th { background-color: #e2e8f0 !important; color: #000000 !important; }
        }
        .print-header { display: none; }
    </style>
</head>
<body>

    <div class="popup-success-overlay" id="success-blink-popup">
        <div class="popup-success-card">
            <div class="popup-icon-circle">✓</div>
            <h4>Booking Successful</h4>
            <p>Your institutional request has been logged. Redirecting back to dashboard...</p>
        </div>
    </div>

    <nav class="sidebar">
        <div class="sidebar-header">
            <img class="sidebar-logo" src="https://ik.imagekit.io/loganaimage/college%20logo.png" alt="AAACET Logo">
            <div class="logo-text">AAA FMS</div>
            <div class="user-display-name"><?php echo htmlspecialchars($full_name); ?></div>
        </div>

        <ul class="menu-list">
            <li><button class="tab-btn <?php echo !isset($_POST['generate_report']) ? 'active' : ''; ?>" id="nav-dashboard-node" onclick="switchTab(event, 'user-dashboard-tab')">Dashboard</button></li>
            <li><button class="tab-btn" id="nav-booking-node" onclick="switchTab(event, 'make-booking')">Hall Booking</button></li>
            <li><button class="tab-btn <?php echo isset($_POST['generate_report']) ? 'active' : ''; ?>" id="reports-nav-node" onclick="switchTab(event, 'booking-reports-tab')">Booking Reports</button></li>
        </ul>

        <div class="sidebar-footer-credit">
            Developed by Department of<br>Artificial Intelligence and Data Science
        </div>

        <a href="../logout.php" class="logout-btn">Log Out</a>
    </nav>

    <main class="workspace-viewport">
        <?php if (!empty($message)) echo $message; ?>

        <div class="print-header">
            <h1>AAA COLLEGE OF ENGINEERING AND TECHNOLOGY</h1>
            <h3>Facility Management System Audit Report Log</h3>
            <p>Generated Range: <?php echo htmlspecialchars($from_date_val) . " to " . htmlspecialchars($to_date_val); ?></p>
        </div>

        <div id="user-dashboard-tab" class="dashboard-section <?php echo !isset($_POST['generate_report']) ? 'active' : ''; ?>">
            <h2>Live Facility Reservation Track</h2>
            
            <h3>Select a Hall to View Availability Calendar:</h3>
            <div class="hall-selection-grid">
                <button class="hall-btn" onclick="loadHallCalendar('Sri Visveswaraya Hall (CSE)', this)">Sri Visveswaraya Hall (CSE)</button>
                <button class="hall-btn" onclick="loadHallCalendar('Thomas Alva Edison Hall (ECE)', this)">Thomas Alva Edison Hall (ECE)</button>
                <button class="hall-btn" onclick="loadHallCalendar('Sir Isaac Newton Hall (Civil)', this)">Sir Isaac Newton Hall (Civil)</button>
                <button class="hall-btn" onclick="loadHallCalendar('Sir C.V. Raman Hall (AI&DS)', this)">Sir C.V. Raman Hall (AI&DS)</button>
                <button class="hall-btn" onclick="loadHallCalendar('Kamarajar Auditorium (S&H)', this)">Kamarajar Auditorium (S&H)</button>
            </div>

            <div class="calendar-card" id="interactive-calendar-card">
                <button type="button" onclick="closeCalendarView()" style="position: absolute; top: 10px; right: 12px; background: none; border: none; font-size: 0.8rem; font-weight: bold; color: #94a3b8; cursor: pointer;">✕ Close</button>
                <h3 id="selected-hall-title" style="font-size:0.95rem; margin-bottom:2px; text-align:center; color:#0f172a; padding-right: 40px;">-</h3>
                <div style="font-size:0.75rem; text-align:center; color:#ef4444; font-weight:700; margin-bottom:12px;">June 2026 (Red Dates Booked)</div>
                <div class="calendar-grid">
                    <div class="calendar-day-header">S</div><div class="calendar-day-header">M</div><div class="calendar-day-header">T</div>
                    <div class="calendar-day-header">W</div><div class="calendar-day-header">T</div><div class="calendar-day-header">F</div><div class="calendar-day-header">S</div>
                    
                    <?php
                        echo '<div class="calendar-cell empty"></div>';
                        for ($day = 1; $day <= 30; $day++) {
                            $formatted_date = "2026-06-" . str_pad($day, 2, "0", STR_PAD_LEFT);
                            echo '<div class="calendar-cell day-node" data-date="'.$formatted_date.'">'.$day.'</div>';
                        }
                    ?>
                </div>
            </div>

            <div style="margin-top: 25px;">
                <h2>Your Booking Details</h2>
                <table>
                    <thead>
                        <tr>
                            <th>Selected Venue Facility</th>
                            <th>Floor Location</th>
                            <th>Reservation Date</th>
                            <th>Time Window Frame</th>
                            <th>HOD Status</th>
                            <th>Admin Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($my_bookings) > 0): ?>
                            <?php foreach($my_bookings as $b): ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($b['hall_name']); ?></strong></td>
                                <td><small style="color:#64748b; font-weight:bold;"><?php echo htmlspecialchars($b['floor']); ?></small></td>
                                <td><?php echo date('d-m-Y', strtotime($b['booking_date'])); ?></td>
                                <td><?php echo date('h:i A', strtotime($b['start_time'])) . " - " . date('h:i A', strtotime($b['end_time'])); ?></td>
                                <td><span class="status-badge status-badge-<?php echo $b['hod_status']; ?>"><?php echo $b['hod_status']; ?></span></td>
                                <td><span class="status-badge status-badge-<?php echo $b['admin_status']; ?>"><?php echo $b['admin_status']; ?></span></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" style="color: #64748b; text-align: center; padding: 25px;">No active hall reservation request items logged.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div id="make-booking" class="dashboard-section">
            <h2>Hall Booking</h2>
            <div class="form-container-card">
                <form action="" method="POST">
                    <input type="hidden" name="book_hall" value="1">
                    
                    <div class="form-grid-row">
                        <div class="form-group">
                            <label>User ID</label>
                            <input type="text" value="<?php echo htmlspecialchars($user_id); ?>" readonly>
                        </div>
                        <div class="form-group">
                            <label>Event Coordinator Name</label>
                            <input type="text" name="coordinator" value="<?php echo htmlspecialchars($full_name); ?>" readonly>
                        </div>
                    </div>

                    <div class="form-grid-row">
                        <div class="form-group">
    <label>Department of the User</label>
    <!-- Manual dropdown menu option selector -->
    <select name="department" required>
        <option value="" disabled selected>Select Department</option>
        <option value="AI&DS">Artificial Intelligence and Data Science (AI&DS)</option>
        <option value="CSE">Computer Science and Engineering (CSE)</option>
        <option value="ECE">Electronics and Communication Engineering (ECE)</option>
        <option value="EEE">Electrical and electronics engineering (EEE)</option>
        <option value="ECE">Mechanical enginerring (Mech)</option>
        <option value="Civil">Civil Engineering (Civil)</option>
        <option value="S&H">Science & Humanities (S&H)</option>
    </select>
</div>
                        <div class="form-group">
                            <label>Event Name</label>
                            <input type="text" name="event_name" placeholder="e.g., AI Guest Lecture, Association Meet" required autocomplete="off">
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Target Facility / Hall Location</label>
                        <select name="hall_name" required>
                            <option value="Sri Visveswaraya Hall (CSE)">Sri Visveswaraya Hall (CSE) - Ground Floor</option>
                            <option value="Thomas Alva Edison Hall (ECE)">Thomas Alva Edison Hall (ECE) - First Floor</option>
                            <option value="Sir Isaac Newton Hall (Civil)">Sir Isaac Newton Hall (Civil) - Second Floor</option>
                            <option value="Sir C.V. Raman Hall (AI&DS)">Sir C.V. Raman Hall (AI&DS) - Third Floor</option>
                            <option value="Kamarajar Auditorium (S&H)">Kamarajar Auditorium (S&H) - Oxford Block</option>
                        </select>
                    </div>

                    <div class="form-grid-row">
                        <div class="form-group">
                            <label>Booking Date</label>
                            <input type="date" name="booking_date" min="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                        <div class="form-group">
                            <label>Start Time</label>
                            <input type="time" name="start_time" required>
                        </div>
                    </div>

                    <div class="form-grid-row">
                        <div class="form-group">
                            <label>End Time</label>
                            <input type="time" name="end_time" required>
                        </div>
                    </div>

                    <div class="form-group" style="width:100%;">
                        <label>Purpose / Event Description Details</label>
                        <textarea name="reason" rows="3" placeholder="Describe the specific purpose of the event reservation..." required style="width:100%; resize:none;"></textarea>
                    </div>

                    <button type="submit" class="btn-primary" style="width:100%;">Submit Booking</button>
                </form>
            </div>
        </div>

        <div id="booking-reports-tab" class="dashboard-section <?php echo isset($_POST['generate_report']) ? 'active' : ''; ?>">
            <h2>Booking Reports</h2>
            
            <div class="filter-container-card">
                <form action="" method="POST">
                    <div class="form-grid-row" style="align-items: flex-end; margin-bottom:0;">
                        <div class="form-group">
                            <label>From Date</label>
                            <input type="date" name="from_date" value="<?php echo htmlspecialchars($from_date_val); ?>" required>
                        </div>
                        <div class="form-group">
                            <label>To Date</label>
                            <input type="date" name="to_date" value="<?php echo htmlspecialchars($to_date_val); ?>" required>
                        </div>
                        <div class="form-group" style="flex:0;">
                            <button type="submit" name="generate_report" class="btn-primary">Generate Report</button>
                        </div>
                    </div>
                </form>
            </div>

            <?php if (isset($_POST['generate_report'])): ?>
                <div style="margin-top: 15px;">
                    <div style="display:flex; justify-content:space-between; align-items:center;">
                        <h3>Halls Booked from <?php echo date('d-m-Y', strtotime($from_date_val)); ?> to <?php echo date('d-m-Y', strtotime($to_date_val)); ?>:</h3>
                        <button onclick="window.print()" class="btn-primary btn-print">Print Audit Log</button>
                    </div>
                    
                    <table>
                        <thead>
                            <tr>
                                <th>Hall Venue name</th>
                                <th>Department Name</th>
                                <th>Coordinator</th>
                                <th>Booked Date</th>
                                <th>Timings Interval</th>
                                <th>Status Flag</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($report_bookings) > 0): ?>
                                <?php foreach($report_bookings as $rep): ?>
                                <tr>
                                    <td><strong><?php echo htmlspecialchars($rep['hall_name']); ?></strong></td>
                                    <td><?php echo htmlspecialchars($rep['department']); ?></td>
                                    <td><?php echo htmlspecialchars($rep['coordinator_name']); ?></td>
                                    <td><?php echo date('d-m-Y', strtotime($rep['booking_date'])); ?></td>
                                    <td><small><?php echo $rep['start_time'] . " - " . $rep['end_time']; ?></small></td>
                                    <td><span class="status-badge status-badge-<?php echo $rep['admin_status']; ?>"><?php echo $rep['admin_status']; ?></span></td>
                                </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="6" style="color:#64748b; text-align:center; padding:20px;">Zero institutional halls are booked within this specific date frame window.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </main>

    <script>
        const globalBookings = <?php echo json_encode($booked_dates_by_hall); ?>;
        let activeHallSelection = null;

        function loadHallCalendar(hallName, element) {
            const calendarCard = document.getElementById('interactive-calendar-card');
            
            if (activeHallSelection === hallName) {
                closeCalendarView();
                return;
            }

            document.querySelectorAll('.hall-btn').forEach(btn => btn.classList.remove('selected'));
            if(element) element.classList.add('selected');

            activeHallSelection = hallName;
            document.getElementById('selected-hall-title').innerText = hallName;
            calendarCard.style.display = 'block';

            document.querySelectorAll('.day-node').forEach(cell => {
                cell.classList.remove('booked');
            });

            const targetedDates = globalBookings[hallName] || [];
            targetedDates.forEach(dateStr => {
                const matchedDayNode = document.querySelector(`.day-node[data-date="${dateStr}"]`);
                if(matchedDayNode) {
                    matchedDayNode.classList.add('booked');
                }
            });
        }

        function closeCalendarView() {
            document.getElementById('interactive-calendar-card').style.display = 'none';
            document.querySelectorAll('.hall-btn').forEach(btn => btn.classList.remove('selected'));
            activeHallSelection = null;
        }

        function switchTab(evt, sectionId) {
            document.querySelectorAll('.dashboard-section').forEach(sec => sec.classList.remove('active'));
            document.querySelectorAll('.tab-btn').forEach(btn => btn.classList.remove('active'));
            document.getElementById(sectionId).classList.add('active');
            if(evt) evt.currentTarget.classList.add('active');
        }

        // Handles the flash display notification and triggers the redirect delay seamlessly
        document.addEventListener('DOMContentLoaded', () => {
            <?php if ($success_trigger): ?>
                const popup = document.getElementById('success-blink-popup');
                popup.style.display = 'flex';
                
                setTimeout(() => {
                    popup.style.display = 'none';
                    // Automatically click dashboard tab to reset the workspace window view mapping smoothly
                    document.getElementById('nav-dashboard-node').click();
                }, 1000); // 1-second delay execution window
            <?php endif; ?>
        });
    </script>
</body>
</html>