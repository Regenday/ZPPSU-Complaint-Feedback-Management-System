<?php
session_start();
require_once '../db.php';
require_once '../auth.php';
require_login('department');
$departmentId = (int)($_SESSION['department_id'] ?? 0);
if ($departmentId <= 0) { header('Location: dashboard.php'); exit; }

$perPage = 10;
$page = max(1, (int)($_GET['page'] ?? 1));
$totalResult = mysqli_prepare($db, "SELECT COUNT(*) FROM complaint_updates cu INNER JOIN complaints c ON c.id = cu.complaint_id WHERE c.department_id = ? AND c.status <> 'Pending'");
mysqli_stmt_bind_param($totalResult, 'i', $departmentId);
mysqli_stmt_execute($totalResult);
$totalActivities = (int)mysqli_fetch_row(mysqli_stmt_get_result($totalResult))[0];
mysqli_stmt_close($totalResult);
$totalPages = max(1, (int)ceil($totalActivities / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$activities = [];
$statement = mysqli_prepare($db, "SELECT cu.old_status, cu.new_status, cu.remarks, cu.created_at, c.reference_number, c.subject FROM complaint_updates cu INNER JOIN complaints c ON c.id = cu.complaint_id WHERE c.department_id = ? AND c.status <> 'Pending' ORDER BY cu.created_at DESC LIMIT ? OFFSET ?");
mysqli_stmt_bind_param($statement, 'iii', $departmentId, $perPage, $offset);
mysqli_stmt_execute($statement);
$result = mysqli_stmt_get_result($statement);
while ($row = mysqli_fetch_assoc($result)) $activities[] = $row;
mysqli_stmt_close($statement);
$departmentPendingCount = (int)mysqli_fetch_row(mysqli_query($db, "SELECT COUNT(*) FROM complaints WHERE department_id = {$departmentId} AND status = 'Under Review'"))[0];
$departmentOpenCount = (int)mysqli_fetch_row(mysqli_query($db, "SELECT COUNT(*) FROM complaints WHERE department_id = {$departmentId} AND status NOT IN ('Resolved','Rejected','Pending')"))[0];
function dh($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width"><title>Activity History | Department</title><link rel="stylesheet" href="department.css"></head>
<body class="department-page"><div class="dept-shell">
<div class="sidebar-overlay" id="sidebarOverlay"></div>
<aside class="dept-sidebar" id="deptSidebar"><a class="brand" href="dashboard.php"><img src="../user/img/logo.jpg" alt="ZPPSU logo"><span><strong>COMPLAINT AND FEEDBACK</strong><small>Your complaints and feedback are heard.</small></span></a><div class="nav-caption">WORKSPACE</div><nav class="side-nav" aria-label="Department navigation"><a class="nav-link" href="dashboard.php"><span class="nav-icon">▦</span><span>Overview</span></a><a class="nav-link" href="assigned_complaints.php"><span class="nav-icon">▤</span><span>Complaints &amp; Inquiries</span><span class="nav-count"><?php echo $departmentOpenCount; ?></span></a><a class="nav-link" href="analytics.php"><span class="nav-icon">▥</span><span>Data Analytics</span></a><a class="nav-link active" href="activity.php"><span class="nav-icon">◷</span><span>Activity history</span></a></nav><div class="nav-caption nav-caption-spaced">ACCOUNT</div><nav class="side-nav"><a class="nav-link" href="dashboard.php#department-info"><span class="nav-icon">▣</span><span>Department profile</span></a></nav><div class="sidebar-bottom"><div class="support-card"><div class="support-mark">?</div><strong>Department workspace</strong><p>Review assigned concerns and keep students informed with clear progress updates.</p></div><a class="logout-link" href="../logout.php"><span>↪</span> Sign out</a></div></aside>
<main class="dept-main"><header class="topbar"><div class="topbar-left"><button class="mobile-menu" id="mobileMenu" aria-label="Open navigation" aria-expanded="false">☰</button><div><span class="top-eyebrow">DEPARTMENT PORTAL</span><strong>Activity History</strong></div></div></header>
<div class="page-content"><section class="welcome-row"><div><div class="eyebrow">COMPLAINT UPDATES</div><h1>Recent activity</h1><p>Latest status updates recorded for your department's complaints.</p></div></section>
<section class="panel activity-panel"><div class="panel-heading"><div><h2>Activity history</h2><p><?php echo count($activities); ?> update(s) recorded</p></div></div>
<?php if ($activities): ?><div class="activity-list"><?php foreach ($activities as $a): ?><div class="activity-item"><div class="activity-marker">✓</div><div class="activity-copy"><strong><?php echo dh($a['reference_number']); ?> · <?php echo dh($a['subject']); ?></strong><p><?php echo dh($a['remarks']); ?></p><span><?php echo dh($a['old_status'] ?: 'New'); ?> → <?php echo dh($a['new_status'] ?: 'Updated'); ?> · <?php echo date('M j, Y · g:i A', strtotime($a['created_at'])); ?></span></div><span class="status-badge"><?php echo dh($a['new_status'] ?: 'Updated'); ?></span></div><?php endforeach; ?></div>
<?php if ($totalPages > 1): ?><nav class="activity-pagination" aria-label="Activity pagination"><?php if ($page > 1): ?><a href="?page=<?php echo $page - 1; ?>">&laquo; Previous</a><?php endif; ?><?php for ($p = 1; $p <= $totalPages; $p++): ?><a class="<?php echo $p === $page ? 'active' : ''; ?>" href="?page=<?php echo $p; ?>"><?php echo $p; ?></a><?php endfor; ?><?php if ($page < $totalPages): ?><a href="?page=<?php echo $page + 1; ?>">Next &raquo;</a><?php endif; ?></nav><?php endif; ?>
<?php else: ?><div class="empty-inline">No department activity has been recorded yet.</div><?php endif; ?>
</section></div></main></div><script src="department.js"></script></body></html>
