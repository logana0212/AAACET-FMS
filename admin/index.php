<?php
session_start();
require_once '../config.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../index.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$full_name = $_SESSION['full_name'];

$message = "";
$booking_success = false;
$stock_success = false;

// 1. Handle Final Admin Approval / Rejection Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_type'])) {
    $booking_id = $_POST['booking_id'];
    $status_action = $_POST['action_type']; // 'Approved' or 'Rejected'
    
    $update_stmt = $pdo->prepare("UPDATE bookings SET admin_status = ? WHERE id = ?");
    $update_stmt->execute([$status_action, $booking_id]);
}

// 2. Handle Maintenance Fault Status Updates (e.g., marking a breakdown as "Resolved")
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_maintenance_status'])) {
    $fault_id = $_POST['fault_id'];
    $maint_status = $_POST['maint_status'];
    
    $m_stmt = $pdo->prepare("UPDATE maintenance_faults SET status = ? WHERE id = ?");
    $m_stmt->execute([$maint_status, $fault_id]);
}

// 3. Handle Direct Hall Booking Submission from Admin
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
        INSERT INTO bookings (user_id, coordinator_name, department, hall_name, floor, booking_date, start_time, end_time, reason, hod_status, admin_status) 
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Approved', 'Approved')
    ");
    if ($ins_stmt->execute([$user_id, $coordinator, $dept_raised, $hall, $floor, $date, $start, $end, $full_reason_desc])) {
        $booking_success = true;
    }
}

// 4. Handle Inventory Stock Updates from Admin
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

// Fetch HOD Approved Bookings for Final Admin Approval Tracking List View
$admin_requests_stmt = $pdo->query("
    SELECT * FROM bookings 
    WHERE hod_status = 'Approved' 
    AND (admin_status = 'Pending' OR admin_status = 'Approved') 
    ORDER BY id DESC
");
$admin_requests = $admin_requests_stmt->fetchAll();

// Fetch Active Live Maintenance Request Complaints Table Logs
$maintenance_requests = $pdo->query("SELECT * FROM maintenance_faults ORDER BY id DESC")->fetchAll();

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
    <title>Admin Dashboard - AAA FMS</title>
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

        /* Workspace Panels */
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

        /* Calendar Styling */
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
        
        .btn-stock-save { background-color: #198754; color: white; padding: 12px 24px; font-weight: 700; border-radius: 6px; border: none; cursor: pointer; margin-top: 10px; text-transform: uppercase; font-size: 0.85rem; width: 100%; display: block; transition: all 0.2s; }
        .btn-stock-save:disabled { background-color: #cbd5e1; color: #94a3b8; cursor: not-allowed; }

        table { width: 100%; border-collapse: collapse; background: #ffffff; border-radius: 8px; overflow: hidden; border: 1px solid #e2e8f0; margin-top: 10px; }
        th, td { padding: 14px 18px; text-align: left; border-bottom: 1px solid #e2e8f0; font-size: 0.9rem; }
        th { background-color: #007fff; color: #ffffff; font-weight: 700; text-transform: uppercase; font-size: 0.8rem; letter-spacing: 0.5px; }
        
        .status-badge { padding: 6px 14px; border-radius: 50px; font-size: 0.75rem; font-weight: 700; text-transform: uppercase; display: inline-block; }

        /* Interactive Popups styling */
        .popup-success-overlay { display: none; position: fixed; inset: 0; background-color: rgba(15, 23, 42, 0.6); z-index: 9999; justify-content: center; align-items: center; backdrop-filter: blur(2px); }
        .popup-success-card { background-color: #ffffff; padding: 35px 40px; border-radius: 12px; text-align: center; max-width: 400px; width: 90%; box-shadow: 0 20px 25px -5px rgba(0,0,0,0.1); }
        .popup-icon-circle { width: 60px; height: 60px; background-color: #dcfce7; color: #16a34a; font-size: 2rem; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 15px auto; font-weight: bold; }
        .popup-success-card h4 { font-size: 1.25rem; color: #0f172a; margin-bottom: 5px; font-weight: 700; }
        .popup-success-card p { font-size: 0.9rem; color: #64748b; }
    </style>
</head>
<body>

    <!-- MASTER DYNAMIC POPUP ALERTS MODULE -->
    <div class="popup-success-overlay" id="success-blink-popup">
        <div class="popup-success-card">
            <div class="popup-icon-circle">✓</div>
            <h4 id="popup-heading-text">Action Successful</h4>
            <p id="popup-body-text">Processing configurations safely...</p>
        </div>
    </div>

    <!-- 1. SIDEBAR NAVIGATION -->
    <nav class="sidebar">
        <div class="sidebar-header">
            <img class="sidebar-logo" src="https://ik.imagekit.io/loganaimage/college%20logo.png" alt="AAACET Logo">
            <div class="logo-text">AAACET FMS</div>
            <div class="user-display-name">System Admin</div>
        </div>

        <ul class="menu-list">
            <li><button class="tab-btn <?php echo (!isset($_POST['generate_report']) && !$stock_success) ? 'active' : ''; ?>" id="nav-dashboard-node" onclick="switchTab(event, 'admin-dashboard-tab')">Dashboard</button></li>
            <li><button class="tab-btn" id="nav-booking-node" onclick="switchTab(event, 'make-booking')">Hall Booking</button></li>
            <li><button class="tab-btn <?php echo isset($_POST['generate_report']) ? 'active' : ''; ?>" id="reports-nav-node" onclick="switchTab(event, 'booking-reports-tab')">Booking Reports</button></li>
            <li><button class="tab-btn <?php echo $stock_success ? 'active' : ''; ?>" id="nav-stock-node" onclick="switchTab(event, 'stock-management-tab')">Stock Management</button></li>
            <li><button class="tab-btn" onclick="switchTab(event, 'admin-maintenance-tab')">Maintenance Requests</button></li>
        </ul>

        <div class="sidebar-footer-credit">
            Developed by Department of<br>Artificial Intelligence and Data Science
        </div>

        <a href="../logout.php" class="logout-btn">Log Out</a>
    </nav>

    <!-- 2. MAIN ACTIVE WORKSPACE MAIN COMPONENT DISPLAY -->
    <main class="workspace-viewport">

        <!-- PANEL A: MAIN ADMIN APPROVALS DASHBOARD -->
        <div id="admin-dashboard-tab" class="dashboard-section <?php echo (!isset($_POST['generate_report']) && !$stock_success) ? 'active' : ''; ?>">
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
                <h2>Hall Booking Requests (Passed HOD Endorsements)</h2>
                <table>
                    <thead>
                        <tr>
                            <th>Facility Venue</th>
                            <th>Department</th>
                            <th>Coordinator</th>
                            <th>Date</th>
                            <th>Timings Frame</th>
                            <th>Final Admin Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($admin_requests) > 0): ?>
                            <?php foreach($admin_requests as $a): ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($a['hall_name']); ?></strong></td>
                                <td><span style="font-weight:bold; color:#475569;"><?php echo htmlspecialchars($a['department']); ?></span></td>
                                <td><?php echo htmlspecialchars($a['coordinator_name']); ?></td>
                                <td><?php echo date('d-m-Y', strtotime($a['booking_date'])); ?></td>
                                <td><small><?php echo date('h:i A', strtotime($a['start_time'])) . " - " . date('h:i A', strtotime($a['end_time'])); ?></small></td>
                                <td>
                                    <?php if ($a['admin_status'] === 'Pending'): ?>
                                        <form action="" method="POST" style="display:inline;">
                                            <input type="hidden" name="booking_id" value="<?php echo $a['id']; ?>">
                                            <button type="submit" name="action_type" value="Approved" class="btn-action btn-approve">Approve</button>
                                            <button type="submit" name="action_type" value="Rejected" class="btn-action btn-reject">Reject</button>
                                        </form>
                                    <?php else: ?>
                                        <span class="status-badge" style="background-color: #dcfce7; color: #15803d;">
                                            Approved & Confirmed
                                        </span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" style="color: #64748b; text-align: center; padding: 25px;">No requests currently waiting for final admin allocation approval.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- PANEL B: ADMIN DIRECT BOOKING FORM -->
        <div id="make-booking" class="dashboard-section">
            <h2>Hall Booking (Direct Admin Override)</h2>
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
                            <input type="text" name="coordinator" value="<?php echo htmlspecialchars($full_name); ?>" required>
                        </div>
                    </div>
                    <div class="form-grid-row">
                        <div class="form-group">
                            <label>Issuing Department</label>
                            <select name="department" required>
                                <option value="ADMIN">System Administration</option>
                                <option value="AI&DS">AI&DS</option>
                                <option value="CSE">CSE</option>
                                <option value="ECE">ECE</option>
                                <option value="Civil">Civil</option>
                            </select>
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
                    <button type="submit" class="btn-primary" style="width:100%;">Instantly Reserve Venue</button>
                </form>
            </div>
        </div>

        <!-- PANEL C: AUDIT BOOKING REPORTS -->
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

        <!-- PANEL D: STOCK MANAGEMENT -->
        <div id="stock-management-tab" class="dashboard-section <?php echo $stock_success ? 'active' : ''; ?>">
            <h2>Stock Management Master</h2>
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

        <!-- PANEL E: ADMIN MAINTENANCE REQUESTS MONITOR HUB -->
        <div id="admin-maintenance-tab" class="dashboard-section">
            <h2>Maintenance Request Audit</h2>
            <h3 style="color:#b91c1c; margin-bottom:20px;">Incoming Fault Complaints from Departments</h3>
            
            <table>
                <thead>
                    <tr>
                        <th>Hall Location</th>
                        <th>Department</th>
                        <th>Reporter Name</th>
                        <th>Faulty Equipment</th>
                        <th>Issue Reason Description</th>
                        <th>Logged Frame</th>
                        <th>Operational Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($maintenance_requests) > 0): ?>
                        <?php foreach($maintenance_requests as $m): ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($m['hall_name']); ?></strong></td>
                            <td><small style="font-weight:700; color:#475569;"><?php echo htmlspecialchars($m['department']); ?></small></td>
                            <td><?php echo htmlspecialchars($m['reporter_name']); ?></td>
                            <td><span style="color:#e11d48; font-weight:600;"><?php echo htmlspecialchars($m['faulty_equipment']); ?></span></td>
                            <td><p style="font-size:0.85rem; color:#334155; max-width:250px;"><?php echo htmlspecialchars($m['issue_reason']); ?></p></td>
                            <td><small style="color:#64748b;"><?php echo date('d-m-Y', strtotime($m['log_date'])) . " " . $m['log_time']; ?></small></td>
                            <td>
                                <form action="" method="POST" style="display:flex; gap:6px; align-items:center;">
                                    <input type="hidden" name="fault_id" value="<?php echo $m['id']; ?>">
                                    <select name="maint_status" style="padding:4px; font-size:0.8rem; border-radius:4px;" onchange="this.form.submit()">
                                        <option value="Pending" <?php echo $m['status'] === 'Pending' ? 'selected' : ''; ?>>Pending</option>
                                        <option value="In Progress" <?php echo $m['status'] === 'In Progress' ? 'selected' : ''; ?>>In Progress</option>
                                        <option value="Resolved" <?php echo $m['status'] === 'Resolved' ? 'selected' : ''; ?>>Resolved</option>
                                    </select>
                                    <input type="hidden" name="update_maintenance_status" value="1">
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" style="color: #64748b; text-align: center; padding: 25px;">No maintenance fault logs have been recorded in the system.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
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
                showPopupAlert('Booking Confirmed', 'Reservation automatically applied across schedules.', 'nav-dashboard-node');
            <?php elseif ($stock_success): ?>
                showPopupAlert('Inventory Synchronized', 'Master asset metrics updated successfully.', 'nav-stock-node');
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