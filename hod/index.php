<?php
session_start();
require_once '../config.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'hod') {
    header("Location: ../index.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$full_name = $_SESSION['full_name'];
$department = $_SESSION['dept'];

$message = "";
$booking_success = false;
$stock_success = false;
$maintenance_success = false;

// 1. Handle Approval / Rejection Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_type'])) {
    $booking_id = $_POST['booking_id'];
    $status_action = $_POST['action_type']; 
    
    $update_stmt = $pdo->prepare("UPDATE bookings SET hod_status = ? WHERE id = ?");
    $update_stmt->execute([$status_action, $booking_id]);
}

// 2. Handle Hall Booking Submission from HOD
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

    $full_reason_desc = "Event: " . $event_name . " | Details: " . $reason;

    $ins_stmt = $pdo->prepare("
        INSERT INTO bookings (user_id, coordinator_name, department, hall_name, floor, booking_date, start_time, end_time, reason, hod_status) 
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Approved')
    ");
    if ($ins_stmt->execute([$user_id, $coordinator, $dept_raised, $hall, $floor, $date, $start, $end, $full_reason_desc])) {
        $booking_success = true;
    }
}

// 3. Handle Inventory Stock Updates
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_stock'])) {
    $target_hall = $_POST['target_hall'];
    $projectors = intval($_POST['stock_projectors']);
    $mics = intval($_POST['stock_mics']);
    $chairs = intval($_POST['stock_chairs']);
    $acs = intval($_POST['stock_acs']);

    $stock_stmt = $pdo->prepare("
        UPDATE hall_stock 
        SET projectors = ?, mics = ?, chairs = ?, acs = ? 
        WHERE hall_name = ?
    ");
    if ($stock_stmt->execute([$projectors, $mics, $chairs, $acs, $target_hall])) {
        $stock_success = true; 
    }
}

// 4. Handle Maintenance Complaint Request Submission with exact parameters
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['raise_maintenance'])) {
    $r_name = $_POST['maint_name'];
    $r_hall = $_POST['fault_hall'];
    $r_dept = $_POST['maint_dept'];
    $r_equip = $_POST['faulty_equipment'];
    $r_issue = trim($_POST['issue_description']);
    
    $current_date = date('Y-m-d');
    $current_time = date('H:i:s');
    
    $fault_stmt = $pdo->prepare("
        INSERT INTO maintenance_faults (reporter_name, hall_name, department, faulty_equipment, issue_reason, status, log_date, log_time) 
        VALUES (?, ?, ?, ?, ?, 'Pending', ?, ?)
    ");
    if ($fault_stmt->execute([$r_name, $r_hall, $r_dept, $r_equip, $r_issue, $current_date, $current_time])) {
        $maintenance_success = true;
    }
}

// Unified Query Execution: Fetches both Pending and Approved requests based strictly on Selected Hall Name
$pending_stmt = $pdo->prepare("
    SELECT * FROM bookings 
    WHERE hall_name LIKE ? 
    AND (hod_status = 'Pending' OR hod_status = 'Approved') 
    ORDER BY id DESC
");
$pending_stmt->execute(["%($department)%"]);
$pending_requests = $pending_stmt->fetchAll();

$cal_stmt = $pdo->query("SELECT hall_name, booking_date FROM bookings WHERE admin_status = 'Approved'");
$booked_dates_by_hall = [];
foreach ($cal_stmt->fetchAll() as $slot) {
    $booked_dates_by_hall[$slot['hall_name']][] = $slot['booking_date'];
}

$inventory_rows = $pdo->query("SELECT * FROM hall_stock ORDER BY hall_name ASC")->fetchAll();

$report_bookings = [];
$from_date_val = ""; $to_date_val = "";
if (isset($_POST['generate_report'])) {
    $from_date_val = $_POST['from_date']; $to_date_val = $_POST['to_date'];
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
    <title>HOD Dashboard - AAA FMS</title>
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

        /* Content Workspace Viewports */
        .workspace-viewport { flex-grow: 1; height: 100vh; overflow-y: auto; padding: 40px; position: relative; }
        .dashboard-section { display: none; }
        .dashboard-section.active { display: block; }
        
        h2 { font-size: 1.5rem; color: #1e293b; margin-bottom: 20px; font-weight: 700; }
        h3 { font-size: 1.05rem; color: #475569; margin-bottom: 15px; font-weight: 600; }

        /* Selection Layout Matrix Grid Component */
        .hall-selection-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px; margin-bottom: 25px; }
        .hall-btn { background-color: #ffffff; border: 1px solid #e2e8f0; padding: 14px 10px; border-radius: 6px; font-size: 0.85rem; font-weight: 600; color: #334155; cursor: pointer; text-align: center; transition: all 0.2s; }
        .hall-btn:hover { border-color: #2563eb; color: #2563eb; background-color: #f8fafc; }
        .hall-btn.selected { background-color: #2563eb; color: #ffffff; border-color: #2563eb; }

        /* Calendar Styling elements */
        .calendar-card { display: none; background: #ffffff; padding: 16px; border-radius: 8px; border: 1px solid #e2e8f0; max-width: 320px; margin: 20px 0 35px 0; box-shadow: 0 4px 12px rgba(0,0,0,0.03); position: relative; }
        .calendar-grid { display: grid; grid-template-columns: repeat(7, 1fr); gap: 4px; text-align: center; margin-top: 10px; }
        .calendar-day-header { font-size: 0.7rem; font-weight: 700; color: #94a3b8; padding-bottom: 4px; text-transform: uppercase; }
        .calendar-cell { padding: 8px 0; border-radius: 4px; font-size: 0.85rem; font-weight: 600; color: #334155; background-color: #f8fafc; border: 1px solid #f1f5f9; }
        .calendar-cell.booked { background-color: #fee2e2 !important; color: #ef4444 !important; border-color: #fca5a5 !important; font-weight: 700; }
        .calendar-cell.empty { background: transparent; border: none; }

        .btn-action { padding: 6px 14px; border: none; border-radius: 4px; font-size: 0.8rem; font-weight: bold; cursor: pointer; text-transform: uppercase; margin-right: 5px; color: #ffffff; }
        .btn-approve { background-color: #10b981; }
        .btn-reject { background-color: #ef4444; }

        /* Form elements styles layout alignment fixes */
        .form-container-card, .filter-container-card { background: #ffffff; padding: 30px; border-radius: 8px; border: 1px solid #e2e8f0; max-width: 750px; box-shadow: 0 2px 8px rgba(0,0,0,0.02); margin-bottom: 25px; }
        .form-grid-row { display: flex; gap: 12px; width: 100%; margin-bottom: 14px; flex-wrap: nowrap; align-items: flex-end; }
        .form-group { display: flex; flex-direction: column; gap: 6px; flex: 1; min-width: 0; }
        .form-group label { font-size: 0.8rem; font-weight: 700; color: #475569; text-transform: uppercase; }
        .form-group input, .form-group select, .form-group textarea { padding: 10px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 0.9rem; color: #334155; outline: none; }
        
        .btn-primary { background-color: #2563eb; color: #ffffff; border: none; padding: 12px 24px; font-size: 0.9rem; font-weight: 600; border-radius: 6px; cursor: pointer; text-transform: uppercase; text-align:center; }
        .btn-primary:hover { background-color: #1d4ed8; }
        
        /* Modernized Green Save Stock Button */
        .btn-stock-save { background-color: #198754; color: white; padding: 12px 24px; font-weight: 700; border-radius: 6px; border: none; cursor: pointer; margin-top: 10px; text-transform: uppercase; font-size: 0.85rem; width: 100%; display: block; transition: all 0.2s; }
        .btn-stock-save:disabled { background-color: #cbd5e1; color: #94a3b8; cursor: not-allowed; }

        table { width: 100%; border-collapse: collapse; background: #ffffff; border-radius: 8px; overflow: hidden; border: 1px solid #e2e8f0; margin-top: 10px; }
        th, td { padding: 14px 18px; text-align: left; border-bottom: 1px solid #e2e8f0; font-size: 0.9rem; }
        th { background-color: #007fff; color: #ffffff; font-weight: 700; text-transform: uppercase; font-size: 0.8rem; letter-spacing: 0.5px; }
        
        /* Interactive Badges */
        .status-badge { padding: 5px 12px; border-radius: 50px; font-size: 0.75rem; font-weight: 700; text-transform: uppercase; display: inline-block; text-align: center; }
        .badge-approved { background-color: #dcfce7; color: #15803d; }
        .badge-rejected { background-color: #fee2e2; color: #b91c1c; }
        .badge-pending { background-color: #fef3c7; color: #d97706; }

        /* Popup Notification components layout styles */
        .popup-success-overlay { display: none; position: fixed; inset: 0; background-color: rgba(15, 23, 42, 0.6); z-index: 9999; justify-content: center; align-items: center; backdrop-filter: blur(2px); }
        .popup-success-card { background-color: #ffffff; padding: 35px 40px; border-radius: 12px; text-align: center; max-width: 400px; width: 90%; box-shadow: 0 20px 25px -5px rgba(0,0,0,0.1); }
        .popup-icon-circle { width: 60px; height: 60px; background-color: #dcfce7; color: #16a34a; font-size: 2rem; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 15px auto; font-weight: bold; }
        .popup-success-card h4 { font-size: 1.25rem; color: #0f172a; margin-bottom: 5px; font-weight: 700; }
        .popup-success-card p { font-size: 0.9rem; color: #64748b; }
    </style>
</head>
<body>

    <div class="popup-success-overlay" id="success-blink-popup">
        <div class="popup-success-card">
            <div class="popup-icon-circle">✓</div>
            <h4 id="popup-heading-text">Action Successful</h4>
            <p id="popup-body-text">Processing your configuration parameters safely...</p>
        </div>
    </div>

    <nav class="sidebar">
        <div class="sidebar-header">
            <img class="sidebar-logo" src="https://ik.imagekit.io/loganaimage/college%20logo.png" alt="AAACET Logo">
            <div class="logo-text">AAACET FMS</div>
            <div class="user-display-name">HOD - <?php echo htmlspecialchars($department); ?></div>
        </div>

        <ul class="menu-list">
            <li><button class="tab-btn <?php echo (!isset($_POST['generate_report']) && !$stock_success && !$maintenance_success) ? 'active' : ''; ?>" id="nav-dashboard-node" onclick="switchTab(event, 'hod-dashboard-tab')">Dashboard</button></li>
            <li><button class="tab-btn" id="nav-booking-node" onclick="switchTab(event, 'make-booking')">Hall Booking</button></li>
            <li><button class="tab-btn <?php echo isset($_POST['generate_report']) ? 'active' : ''; ?>" id="reports-nav-node" onclick="switchTab(event, 'booking-reports-tab')">Booking Reports</button></li>
            <li><button class="tab-btn <?php echo $stock_success ? 'active' : ''; ?>" id="nav-stock-node" onclick="switchTab(event, 'stock-management-tab')">Stock Management</button></li>
            <li><button class="tab-btn <?php echo $maintenance_success ? 'active' : ''; ?>" id="nav-maintenance-node" onclick="switchTab(event, 'maintenance-complaints-tab')">Maintenance</button></li>
        </ul>

        <div class="sidebar-footer-credit">
            Developed by Department of<br>Artificial Intelligence and Data Science
        </div>

        <a href="../logout.php" class="logout-btn">Log Out</a>
    </nav>

    <main class="workspace-viewport">

        <div id="hod-dashboard-tab" class="dashboard-section <?php echo (!isset($_POST['generate_report']) && !$stock_success && !$maintenance_success) ? 'active' : ''; ?>">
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
                <h2>Booked Requests (Pending Department Approvals)</h2>
                <table>
                    <thead>
                        <tr>
                            <th>Facility Venue</th>
                            <th>Coordinator</th>
                            <th>Date</th>
                            <th>Timings Frame</th>
                            <th>Purpose Notes</th>
                            <th>Admin Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($pending_requests) > 0): ?>
                            <?php foreach($pending_requests as $p): ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($p['hall_name']); ?></strong></td>
                                <td><?php echo htmlspecialchars($p['coordinator_name']); ?> (<?php echo htmlspecialchars($p['department']); ?>)</td>
                                <td><?php echo date('d-m-Y', strtotime($p['booking_date'])); ?></td>
                                <td><small><?php echo date('h:i A', strtotime($p['start_time'])) . " - " . date('h:i A', strtotime($p['end_time'])); ?></small></td>
                                <td><?php echo htmlspecialchars($p['reason']); ?></td>
                                <td>
                                    <?php 
                                        $adm = $p['admin_status'];
                                        $badge_class = ($adm === 'Approved') ? 'badge-approved' : (($adm === 'Rejected') ? 'badge-rejected' : 'badge-pending');
                                    ?>
                                    <span class="status-badge <?php echo $badge_class; ?>">
                                        <?php echo htmlspecialchars($adm); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($p['hod_status'] === 'Pending'): ?>
                                        <form action="" method="POST" style="display:inline;">
                                            <input type="hidden" name="booking_id" value="<?php echo $p['id']; ?>">
                                            <button type="submit" name="action_type" value="Approved" class="btn-action btn-approve">Approve</button>
                                            <button type="submit" name="action_type" value="Rejected" class="btn-action btn-reject">Reject</button>
                                        </form>
                                    <?php else: ?>
                                        <span class="status-badge badge-approved">
                                            Forwarded to Admin Approval
                                        </span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" style="color: #64748b; text-align: center; padding: 25px;">Zero incoming department booking allocation queries pending verification loops.</td>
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
                            <input type="text" value="<?php echo htmlspecialchars($user_id); ?>" readonly style="background-color:#f1f5f9;">
                        </div>
                        <div class="form-group">
                            <label>Event Coordinator Name</label>
                            <input type="text" name="coordinator" value="<?php echo htmlspecialchars($full_name); ?>" readonly style="background-color:#f1f5f9;">
                        </div>
                    </div>
                    <div class="form-grid-row">
                        <div class="form-group">
                            <label>Department of the User</label>
                            <input type="text" name="department" value="<?php echo htmlspecialchars($department); ?>" readonly style="background-color:#f1f5f9;">
                        </div>
                        <div class="form-group">
                            <label>Event Name</label>
                            <input type="text" name="event_name" required autocomplete="off">
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Target Location</label>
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
                        <label>Purpose Details</label>
                        <textarea name="reason" rows="3" required style="width:100%; resize:none;"></textarea>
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
                        <button type="submit" name="generate_report" class="btn-primary">Generate Report</button>
                    </div>
                </form>
            </div>
            <?php if (isset($_POST['generate_report'])): ?>
                <table>
                    <thead>
                        <tr>
                            <th>Hall Venue</th><th>Department</th><th>Coordinator</th><th>Booked Date</th><th>Timings</th><th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($report_bookings as $rep): ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($rep['hall_name']); ?></strong></td>
                            <td><?php echo htmlspecialchars($rep['department']); ?></td>
                            <td><?php echo htmlspecialchars($rep['coordinator_name']); ?></td>
                            <td><?php echo date('d-m-Y', strtotime($rep['booking_date'])); ?></td>
                            <td><?php echo $rep['start_time'] . " - " . $rep['end_time']; ?></td>
                            <td><?php echo $rep['admin_status']; ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

        <div id="stock-management-tab" class="dashboard-section <?php echo $stock_success ? 'active' : ''; ?>">
            <h2>Stock Management</h2>
            <div class="form-container-card" style="max-width:1000px;">
                <h3 style="color:#0056b3; border-bottom:2px solid #198754; padding-bottom:8px; margin-bottom:20px;">Update Hall Stock</h3>
                <form action="" method="POST" id="stock-update-form">
                    <input type="hidden" name="update_stock" value="1">
                    <div class="form-grid-row">
                        <div class="form-group" style="flex:1.5;">
                            <label>Select Hall</label>
                            <select name="target_hall" required>
                                <option value="Sir Isaac Newton Hall (Civil)">Sir Isaac Newton Hall (Civil)</option>
                                <option value="Kamarajar Auditorium (S&H)">Kamarajar Auditorium (S&H)</option>
                                <option value="Sir C.V. Raman Hall (AI&DS)">Sir C.V. Raman Hall (AI&DS)</option>
                                <option value="Sri Visveswaraya Hall (CSE)">Sri Visveswaraya Hall (CSE)</option>
                                <option value="Thomas Alva Edison Hall (ECE)">Thomas Alva Edison Hall (ECE)</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Projectors</label>
                            <input type="number" class="stock-field" name="stock_projectors" min="0" value="0" required>
                        </div>
                        <div class="form-group">
                            <label>Mics</label>
                            <input type="number" class="stock-field" name="stock_mics" min="0" value="0" required>
                        </div>
                        <div class="form-group">
                            <label>Chairs</label>
                            <input type="number" class="stock-field" name="stock_chairs" min="0" value="0" required>
                        </div>
                        <div class="form-group">
                            <label>ACs</label>
                            <input type="number" class="stock-field" name="stock_acs" min="0" value="0" required>
                        </div>
                    </div>
                    <button type="submit" class="btn-stock-save" id="stock-submit-btn" disabled>Save Stock Updates</button>
                </form>
            </div>

            <div style="margin-top:30px;">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
                    <h3 style="color:#0056b3; font-weight:bold;">Inventory Report</h3>
                    <button onclick="window.print()" class="btn-primary" style="background-color:#6c757d;">Download PDF Report</button>
                </div>
                <table>
                    <thead>
                        <tr>
                            <th>Hall Name</th><th>Projectors</th><th>Mics</th><th>Speakers</th><th>Chairs</th><th>Amplifiers</th><th>LED Lights</th><th>Sofa Chairs</th><th>ACs</th><th>Podiums</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($inventory_rows as $row): ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($row['hall_name']); ?></strong></td>
                            <td><?php echo $row['projectors']; ?></td><td><?php echo $row['mics']; ?></td><td><?php echo $row['speakers']; ?></td><td><?php echo $row['chairs']; ?></td><td><?php echo $row['amplifiers']; ?></td><td><?php echo $row['led_lights']; ?></td><td><?php echo $row['sofa_chairs']; ?></td><td><?php echo $row['acs']; ?></td><td><?php echo $row['podiums']; ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div id="maintenance-complaints-tab" class="dashboard-section <?php echo $maintenance_success ? 'active' : ''; ?>">
            <h2>Maintenance Control Hub</h2>
            <div class="form-container-card">
                <h3 style="border-bottom: 2px solid #ef4444; padding-bottom: 8px; margin-bottom: 20px; color:#b91c1c;">Raise a Fault Complaint Request</h3>
                <form action="" method="POST">
                    <input type="hidden" name="raise_maintenance" value="1">
                    
                    <div class="form-grid-row">
                        <div class="form-group">
                            <label>Name</label>
                            <input type="text" name="maint_name" value="<?php echo htmlspecialchars($full_name); ?>" readonly style="background-color:#f1f5f9; color:#64748b;">
                        </div>
                        <div class="form-group">
                            <label>Department</label>
                            <input type="text" name="maint_dept" value="<?php echo htmlspecialchars($department); ?>" readonly style="background-color:#f1f5f9; color:#64748b;">
                        </div>
                    </div>

                    <div class="form-grid-row">
                        <div class="form-group">
                            <label>Select Hall Name</label>
                            <select name="fault_hall" required>
                                <option value="Sri Visveswaraya Hall (CSE)">Sri Visveswaraya Hall (CSE) - Ground Floor</option>
                                <option value="Thomas Alva Edison Hall (ECE)">Thomas Alva Edison Hall (ECE) - First Floor</option>
                                <option value="Sir Isaac Newton Hall (Civil)">Sir Isaac Newton Hall (Civil) - Second Floor</option>
                                <option value="Sir C.V. Raman Hall (AI&DS)">Sir C.V. Raman Hall (AI&DS) - Third Floor</option>
                                <option value="Kamarajar Auditorium (S&H)">Kamarajar Auditorium (S&H) - Oxford Block</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Faulty Equipment</label>
                            <select name="faulty_equipment" required>
                                <option value="" disabled selected>Select Component...</option>
                                <option value="Projector Screen / Lens">Projector Screen / Lens</option>
                                <option value="Microphone / Sound Mixer">Microphone / Sound Mixer</option>
                                <option value="Air Conditioning (AC) Unit">Air Conditioning (AC) Unit</option>
                                <option value="Chairs / Sofa Seating">Chairs / Sofa Seating</option>
                                <option value="Electrical / LED Lights">Electrical / LED Lights</option>
                                <option value="Podium / Cabling">Podium / Cabling</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-group" style="width:100%;">
                        <label>Issue Description</label>
                        <textarea name="issue_description" rows="4" placeholder="Describe the specific problem or breakdown context clearly..." required style="width:100%; resize:none;"></textarea>
                    </div>

                    <button type="submit" class="btn-primary" style="width:100%; background-color:#ef4444; margin-top:10px;">Log Maintenance Complaint</button>
                </form>
            </div>
        </div>

    </main>

    <script>
        const globalBookings = <?php echo json_encode($booked_dates_by_hall); ?>;
        let activeHallSelection = null;

        const stockFields = document.querySelectorAll('.stock-field');
        const stockSubmitBtn = document.getElementById('stock-submit-btn');

        stockFields.forEach(field => {
            field.addEventListener('input', () => {
                let formModified = false;
                stockFields.forEach(f => {
                    if (parseInt(f.value) > 0) {
                        formModified = true;
                    }
                });
                stockSubmitBtn.disabled = !formModified; 
            });
        });

        function loadHallCalendar(hallName, element) {
            const calendarCard = document.getElementById('interactive-calendar-card');
            if (activeHallSelection === hallName) { closeCalendarView(); return; }

            document.querySelectorAll('.hall-btn').forEach(btn => btn.classList.remove('selected'));
            if(element) element.classList.add('selected');

            activeHallSelection = hallName;
            document.getElementById('selected-hall-title').innerText = hallName;
            calendarCard.style.display = 'block';

            document.querySelectorAll('.day-node').forEach(cell => cell.classList.remove('booked'));
            const targetedDates = globalBookings[hallName] || [];
            targetedDates.forEach(dateStr => {
                const node = document.querySelector(`.day-node[data-date="${dateStr}"]`);
                if(node) node.classList.add('booked');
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

        document.addEventListener('DOMContentLoaded', () => {
            <?php if ($booking_success): ?>
                showPopupAlert('Booking Successful', 'Your HOD request has been generated.', 'nav-dashboard-node');
            <?php elseif ($stock_success): ?>
                showPopupAlert('Inventory Updated', 'Hall inventory stock logs updated successfully.', 'nav-stock-node');
            <?php elseif ($maintenance_success): ?>
                showPopupAlert('Complaint Logged', 'Fault request successfully filed to estate maintenance.', 'nav-maintenance-node');
            <?php endif; ?>
        });

        function showPopupAlert(title, message, navNodeId) {
            const popup = document.getElementById('success-blink-popup');
            document.getElementById('popup-heading-text').innerText = title;
            document.getElementById('popup-body-text').innerText = message;
            
            popup.style.display = 'flex';
            setTimeout(() => {
                popup.style.display = 'none';
                document.getElementById(navNodeId).click(); 
            }, 1000);
        }
    </script>
</body>
</html>