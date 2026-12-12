<?php
session_start();
require_once '../db.php';
require_once '../auth.php';
require_login('department');

$departmentId = (int)($_SESSION['department_id'] ?? 0);
if ($departmentId <= 0) {
    header('Location: dashboard.php');
    exit;
}
if (empty($_SESSION['csrf_department'])) $_SESSION['csrf_department'] = bin2hex(random_bytes(32));

$search = trim($_GET['search'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');
$categoryFilter = trim($_GET['category'] ?? '');
$dateFilter = trim($_GET['date'] ?? '');
$monthFilter = trim($_GET['month'] ?? '');
$yearFilter = trim($_GET['year'] ?? '');
$allowedMonths = ['', '01', '02', '03', '04', '05', '06', '07', '08', '09', '10', '11', '12'];
$allowedYears = preg_match('/^\d{4}$/', $yearFilter) ? $yearFilter : '';
$allowed = ['', 'Pending', 'Under Review', 'In Progress', 'Resolved', 'Rejected'];
if (!in_array($statusFilter, $allowed, true)) $statusFilter = '';
if (!in_array($monthFilter, $allowedMonths, true)) $monthFilter = '';

$sql = "SELECT c.*, u.full_name, u.student_number FROM complaints c LEFT JOIN users u ON u.id = c.user_id WHERE c.department_id = ? AND c.status <> 'Pending'";
$params = [$departmentId];
$types = 'i';
if ($statusFilter !== '') { $sql .= ' AND c.status = ?'; $types .= 's'; $params[] = $statusFilter; }
if ($categoryFilter !== '') { $sql .= ' AND c.category = ?'; $types .= 's'; $params[] = $categoryFilter; }
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFilter)) { $sql .= ' AND DATE(c.submitted_at) = ?'; $types .= 's'; $params[] = $dateFilter; }
if ($monthFilter !== '') { $sql .= ' AND MONTH(c.submitted_at) = ?'; $types .= 's'; $params[] = $monthFilter; }
if ($allowedYears !== '') { $sql .= ' AND YEAR(c.submitted_at) = ?'; $types .= 's'; $params[] = $allowedYears; }
if ($search !== '') { $sql .= ' AND (c.reference_number LIKE ? OR c.subject LIKE ? OR c.category LIKE ? OR u.full_name LIKE ? OR u.student_number LIKE ?)'; $like = "%{$search}%"; $types .= 'sssss'; array_push($params, $like, $like, $like, $like, $like); }
$sql .= ' ORDER BY c.updated_at DESC';
$statement = mysqli_prepare($db, $sql);
$bind = [$statement, $types];
foreach ($params as $key => $value) $bind[] = &$params[$key];
call_user_func_array('mysqli_stmt_bind_param', $bind);
mysqli_stmt_execute($statement);
$result = mysqli_stmt_get_result($statement);
$complaints = [];
while ($row = mysqli_fetch_assoc($result)) $complaints[] = $row;
mysqli_stmt_close($statement);

$categories = [];
$categoryResult = mysqli_query($db, "SELECT DISTINCT category FROM complaints WHERE department_id = " . $departmentId . " AND status <> 'Pending' AND category IS NOT NULL AND category <> '' ORDER BY category");
while ($row = mysqli_fetch_assoc($categoryResult)) $categories[] = $row['category'];
$years = [];
$yearResult = mysqli_query($db, "SELECT DISTINCT YEAR(submitted_at) year FROM complaints WHERE department_id = " . $departmentId . " AND status <> 'Pending' ORDER BY year DESC");
while ($row = mysqli_fetch_assoc($yearResult)) $years[] = (string)$row['year'];

$countComplaints = count($complaints);
$pendingCount = 0;
$reviewCount = 0;
$progressCount = 0;
$resolvedCount = 0;
$rejectedCount = 0;
foreach ($complaints as $c) {
    if ($c['status'] === 'Pending') $pendingCount++;
    elseif ($c['status'] === 'Under Review') $reviewCount++;
    elseif ($c['status'] === 'In Progress') $progressCount++;
    elseif ($c['status'] === 'Resolved') $resolvedCount++;
    elseif ($c['status'] === 'Rejected') $rejectedCount++;
}

$departmentName = 'Department';
$dept = mysqli_prepare($db, 'SELECT department_name FROM departments WHERE id = ? LIMIT 1');
mysqli_stmt_bind_param($dept, 'i', $departmentId);
mysqli_stmt_execute($dept);
if ($row = mysqli_fetch_assoc(mysqli_stmt_get_result($dept))) $departmentName = $row['department_name'];
mysqli_stmt_close($dept);

function dh($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
$flash = $_SESSION['department_flash'] ?? null;
unset($_SESSION['department_flash']);
$departmentPendingCount = (int)mysqli_fetch_row(mysqli_query($db, "SELECT COUNT(*) FROM complaints WHERE department_id = {$departmentId} AND status = 'Under Review'"))[0];
$departmentOpenCount = (int)mysqli_fetch_row(mysqli_query($db, "SELECT COUNT(*) FROM complaints WHERE department_id = {$departmentId} AND status NOT IN ('Resolved','Rejected','Pending')"))[0];
?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width"><title>Complaints | Department</title><link rel="stylesheet" href="department.css"><style>.department-complaint-counts{display:grid;grid-template-columns:repeat(5,1fr);gap:12px;margin-bottom:16px}.department-complaint-counts .stat-card{min-width:0}.department-toolbar{display:grid!important;grid-template-columns:minmax(180px,1fr) repeat(5,minmax(105px,auto)) 80px 55px;align-items:center;gap:8px}.department-toolbar input,.department-toolbar select{width:100%;min-width:0}.department-toolbar .filter-button,.department-toolbar .clear-filter{height:38px;white-space:nowrap}@media(max-width:1100px){.department-toolbar{grid-template-columns:repeat(8,130px);overflow-x:auto}.department-complaint-counts{grid-template-columns:repeat(5,130px);overflow-x:auto}}</style></head>
<body class="department-page"><div class="dept-shell">
<div class="sidebar-overlay" id="sidebarOverlay"></div>
<aside class="dept-sidebar" id="deptSidebar"><a class="brand" href="dashboard.php"><img src="../user/img/logo.jpg" alt="ZPPSU logo"><span><strong>COMPLAINT AND FEEDBACK</strong><small>Your complaints and feedback are heard.</small></span></a><div class="nav-caption">WORKSPACE</div><nav class="side-nav" aria-label="Department navigation"><a class="nav-link" href="dashboard.php"><span class="nav-icon">▦</span><span>Overview</span></a><a class="nav-link active" href="assigned_complaints.php"><span class="nav-icon">▤</span><span>Complaints &amp; Inquiries</span><span class="nav-count"><?php echo $departmentOpenCount; ?></span></a><a class="nav-link" href="analytics.php"><span class="nav-icon">▥</span><span>Data Analytics</span></a><a class="nav-link" href="activity.php"><span class="nav-icon">◷</span><span>Activity history</span></a></nav><div class="nav-caption nav-caption-spaced">ACCOUNT</div><nav class="side-nav"><a class="nav-link" href="dashboard.php#department-info"><span class="nav-icon">▣</span><span>Department profile</span></a></nav><div class="sidebar-bottom"><div class="support-card"><div class="support-mark">?</div><strong>Department workspace</strong><p>Review assigned concerns and keep students informed with clear progress updates.</p></div><a class="logout-link" href="../logout.php"><span>↪</span> Sign out</a></div></aside>
<main class="dept-main"><header class="topbar"><div class="topbar-left"><button class="mobile-menu" id="mobileMenu" aria-label="Open navigation" aria-expanded="false">☰</button><div><span class="top-eyebrow">DEPARTMENT PORTAL</span><strong>Complaints</strong></div></div></header>
<div class="page-content"><?php if ($flash): ?><div class="flash-message <?php echo dh($flash['type']); ?>" role="status"><span><?php echo $flash['type'] === 'success' ? '✓' : '!'; ?></span><?php echo dh($flash['message']); ?><button type="button" class="flash-close" aria-label="Dismiss message">×</button></div><?php endif; ?><section class="welcome-row"><div><div class="eyebrow">COMPLAINT MANAGEMENT</div><h1>Complaints</h1><p>Review concerns routed to <?php echo dh($departmentName); ?>.</p></div></section>
<section class="department-complaint-counts"><article class="stat-card"><div class="stat-top"><span>Total</span></div><div class="stat-value"><?php echo $countComplaints; ?></div></article><article class="stat-card"><div class="stat-top"><span>Pending</span></div><div class="stat-value"><?php echo $pendingCount; ?></div></article><article class="stat-card"><div class="stat-top"><span>Under review</span></div><div class="stat-value"><?php echo $reviewCount; ?></div></article><article class="stat-card"><div class="stat-top"><span>In progress</span></div><div class="stat-value"><?php echo $progressCount; ?></div></article><article class="stat-card"><div class="stat-top"><span>Resolved / Rejected</span></div><div class="stat-value"><?php echo $resolvedCount . ' / ' . $rejectedCount; ?></div></article></section>
<section class="panel complaints-panel"><div class="panel-heading complaints-heading"><div><h2>Complaints</h2><p><?php echo $countComplaints; ?> complaint(s) found</p></div></div>
<form class="filter-bar department-toolbar" method="get"><label class="search-box"><span>⌕</span><input type="search" name="search" value="<?php echo dh($search); ?>" placeholder="Search complaints"></label><select name="status"><option value="">All statuses</option><?php foreach ($allowed as $status): if ($status !== ''): ?><option value="<?php echo dh($status); ?>" <?php echo $statusFilter === $status ? 'selected' : ''; ?>><?php echo dh($status); ?></option><?php endif; endforeach; ?></select><select name="category"><option value="">All categories</option><?php foreach ($categories as $category): ?><option value="<?php echo dh($category); ?>" <?php echo $categoryFilter === $category ? 'selected' : ''; ?>><?php echo dh($category); ?></option><?php endforeach; ?></select><input type="date" name="date" value="<?php echo dh($dateFilter); ?>" aria-label="Date"><select name="month"><option value="">All months</option><?php for ($m=1;$m<=12;$m++): $value=sprintf('%02d',$m); ?><option value="<?php echo $value; ?>" <?php echo $monthFilter === $value ? 'selected' : ''; ?>><?php echo date('F', mktime(0,0,0,$m,1)); ?></option><?php endfor; ?></select><select name="year"><option value="">All years</option><?php foreach ($years as $year): ?><option value="<?php echo dh($year); ?>" <?php echo $allowedYears === $year ? 'selected' : ''; ?>><?php echo dh($year); ?></option><?php endforeach; ?></select><button class="filter-button" type="submit">Apply</button><a class="clear-filter" href="assigned_complaints.php">Clear</a></form>
<?php if ($complaints): ?><div class="table-wrap"><table class="complaints-table"><thead><tr><th>Complaint</th><th>Submitted by</th><th>Category</th><th>Date</th><th>Status</th><th>Action</th></tr></thead><tbody><?php foreach ($complaints as $c): ?><tr class="department-complaint-row" tabindex="0" data-id="<?php echo (int)$c['id']; ?>" data-reference="<?php echo dh($c['reference_number']); ?>" data-subject="<?php echo dh($c['subject']); ?>" data-student="<?php echo !empty($c['is_anonymous']) ? 'Anonymous' : dh($c['full_name'] ?: 'Student'); ?>" data-category="<?php echo dh($c['category']); ?>" data-date="<?php echo dh(date('M j, Y', strtotime($c['submitted_at']))); ?>" data-status="<?php echo dh($c['status']); ?>" data-description="<?php echo dh($c['description']); ?>"><td><div class="complaint-title"><strong><?php echo dh($c['subject']); ?></strong><span><?php echo dh($c['reference_number']); ?></span></div></td><td><?php echo !empty($c['is_anonymous']) ? 'Anonymous' : dh($c['full_name'] ?: 'Student'); ?></td><td><?php echo dh($c['category']); ?></td><td><?php echo date('M j, Y', strtotime($c['submitted_at'])); ?></td><td><span class="status-badge"><?php echo dh($c['status']); ?></span></td><td><button type="button" class="complaint-view-button" aria-label="View complaint <?php echo dh($c['reference_number']); ?>">View complaint</button></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><div class="empty-state"><strong>No complaints found</strong><p>Change the filters or wait for complaints to be assigned.</p></div><?php endif; ?>
</section></div></main></div>
<div class="department-chat-modal" id="departmentChatModal" role="dialog" aria-modal="true" aria-labelledby="departmentChatTitle" aria-hidden="true">
    <div class="department-chat-dialog">
        <button type="button" class="department-chat-close" id="departmentChatClose" aria-label="Close">&times;</button>
        <div class="department-chat-heading">
            <span>FORWARDED COMPLAINT</span>
            <h2 id="departmentChatTitle"></h2>
            <p id="departmentChatReference"></p>
        </div>
        <div class="department-chat-actions"><button class="complaint-print-button" type="button" onclick="document.body.classList.add('print-complaint'); window.print()">Print complaint</button></div>
        <div class="department-chat-details">
            <div><span>Student</span><strong id="departmentChatStudent"></strong></div>
            <div><span>Category</span><strong id="departmentChatCategory"></strong></div>
            <div><span>Date</span><strong id="departmentChatDate"></strong></div>
            <div><span>Status</span><strong id="departmentChatStatus"></strong></div>
        </div>
        <form class="department-status-form" method="post" action="dashboard.php">
            <input type="hidden" name="csrf_token" value="<?php echo dh($_SESSION['csrf_department']); ?>">
            <input type="hidden" name="action" value="update_complaint">
            <input type="hidden" name="complaint_id" id="departmentStatusComplaintId">
            <input type="hidden" name="return_to" value="assigned_complaints.php">
            <label for="departmentNewStatus">Update complaint status</label>
            <div class="department-status-controls">
                <select name="new_status" id="departmentNewStatus" required>
                    <option value="Under Review">Under Review</option>
                    <option value="In Progress">In Progress</option>
                    <option value="Resolved">Resolved</option>
                    <option value="Rejected">Rejected</option>
                </select>
                <textarea name="remarks" maxlength="2000" placeholder="Add an update for the student..." required></textarea>
                <button type="submit">Save status</button>
            </div>
        </form>
        <div class="department-chat-description"><span>Description</span><p id="departmentChatDescription"></p></div>
        <div class="department-chat-description"><span>Supporting files</span><div class="department-chat-attachments" id="departmentChatAttachments">Loading attachments...</div></div>
        <div class="department-chat-conversation">
            <span>Conversation</span>
            <div class="department-chat-messages" id="departmentChatMessages"></div>
            <form class="department-chat-form" id="departmentChatForm"><?php echo csrf_field(); ?>
                <input type="hidden" name="complaint_id" id="departmentChatComplaintId">
                <textarea name="message" id="departmentChatText" maxlength="2000" placeholder="Respond to the student..." required></textarea>
                <button type="submit" id="departmentChatSubmit">Send response</button>
            </form>
            <p class="department-chat-status" id="departmentChatStatusMessage" aria-live="polite"></p>
        </div>
    </div>
</div>
<script src="department.js"></script></body></html>
