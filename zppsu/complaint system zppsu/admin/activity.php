<?php
session_start();
require_once '../db.php';
require_once '../auth.php';
require_login('admin');

$adminId = (int)$_SESSION['user_id'];
$perPage = 10;
$page = max(1, (int)($_GET['page'] ?? 1));

$countStatement = mysqli_prepare($db, "SELECT COUNT(*) FROM complaint_updates WHERE user_id = ?");
mysqli_stmt_bind_param($countStatement, 'i', $adminId);
mysqli_stmt_execute($countStatement);
$totalActivities = (int)mysqli_fetch_row(mysqli_stmt_get_result($countStatement))[0];
mysqli_stmt_close($countStatement);
$totalPages = max(1, (int)ceil($totalActivities / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$activities = [];
$statement = mysqli_prepare($db, "SELECT cu.old_status, cu.new_status, cu.remarks, cu.created_at, c.reference_number, c.subject
    FROM complaint_updates cu
    INNER JOIN complaints c ON c.id = cu.complaint_id
    WHERE cu.user_id = ?
    ORDER BY cu.created_at DESC LIMIT ? OFFSET ?");
mysqli_stmt_bind_param($statement, 'iii', $adminId, $perPage, $offset);
mysqli_stmt_execute($statement);
$result = mysqli_stmt_get_result($statement);
while ($row = mysqli_fetch_assoc($result)) $activities[] = $row;
mysqli_stmt_close($statement);

$adminName = $_SESSION['full_name'] ?? 'Administrator';
function ah($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Recent Activity | Admin</title><link rel="stylesheet" href="admin.css"><style>
.activity-page{padding:28px 36px}.activity-page h1{margin:0;font-size:25px;color:#203650}.activity-page>p{margin:6px 0 22px;color:#8493a5;font-size:12px}.activity-panel{background:#fff;border:1px solid #e6ebf1;border-radius:12px;padding:0;overflow:hidden}.activity-item{display:grid;grid-template-columns:35px 1fr auto;gap:12px;align-items:center;padding:16px 20px;border-bottom:1px solid #edf0f4}.activity-marker{width:32px;height:32px;border-radius:50%;display:grid;place-items:center;background:#eaf7f1;color:#287a59;font-weight:800}.activity-copy strong{font-size:12px;color:#263d58}.activity-copy p{margin:5px 0;color:#657990;font-size:11px}.activity-copy span{font-size:9px;color:#98a5b3}.activity-status{font-size:9px;font-weight:800;color:#526d8b;background:#edf3f9;padding:6px 9px;border-radius:20px}.activity-pagination{display:flex;justify-content:center;gap:6px;padding:16px}.activity-pagination a{height:32px;min-width:32px;padding:0 9px;display:grid;place-items:center;border:1px solid #dce4ec;border-radius:7px;color:#526983;text-decoration:none;font-size:11px;font-weight:700}.activity-pagination a.active{background:#173b60;color:#fff;border-color:#173b60}.activity-empty{text-align:center;padding:35px;color:#8493a5}
@media(max-width:700px){.activity-page{padding:22px 18px}.activity-item{grid-template-columns:32px 1fr}.activity-status{grid-column:2}}
</style></head>
<body class="admin-page"><div class="admin-shell">
<div class="sidebar-overlay" id="sidebarOverlay"></div>
<aside class="admin-sidebar" id="adminSidebar"><a class="brand" href="dashboard.php"><img src="../user/img/logo.jpg" alt="ZPPSU logo"><span><strong>COMPLAINT AND FEEDBACK</strong><small>Your complaints and feedback are heard.</small></span></a><div class="nav-caption">WORKSPACE</div><nav class="side-nav"><a class="nav-link" href="dashboard.php"><span class="nav-icon">▦</span><span>Overview</span></a><a class="nav-link" href="complaints.php"><span class="nav-icon">▤</span><span>Complaints &amp; Inquiries</span></a><a class="nav-link" href="feedback.php"><span class="nav-icon">✳</span><span>Feedback</span></a><a class="nav-link" href="analytics.php"><span class="nav-icon">▥</span><span>Analytics</span></a><a class="nav-link active" href="activity.php"><span class="nav-icon">◷</span><span>Recent Activity</span></a></nav><div class="nav-caption nav-caption-spaced">SYSTEM</div><nav class="side-nav"><a class="nav-link" href="people.php"><span class="nav-icon">♙</span><span>User Management</span></a><a class="nav-link" href="departments.php"><span class="nav-icon">▦</span><span>Departments</span></a><a class="nav-link" href="categories.php"><span class="nav-icon">▧</span><span>Complaint Categories</span></a><a class="nav-link" href="programs.php"><span class="nav-icon">▤</span><span>Academic Programs</span></a></nav></aside>
<main class="admin-main"><header class="topbar"><div class="topbar-left"><button class="mobile-menu" id="mobileMenu" aria-label="Open navigation" aria-expanded="false">☰</button><div><span class="top-eyebrow">ADMINISTRATION</span><strong>Recent Activity</strong></div></div></header><div class="activity-page"><h1>Recent activity</h1><p>Actions and status updates recorded by you.</p>
<section class="activity-panel">
<?php if ($activities): foreach ($activities as $activity): ?><div class="activity-item"><div class="activity-marker">✓</div><div class="activity-copy"><strong><?php echo ah($activity['reference_number']); ?> · <?php echo ah($activity['subject']); ?></strong><p><?php echo ah($activity['remarks']); ?></p><span><?php echo ah($activity['old_status'] ?: 'New'); ?> → <?php echo ah($activity['new_status'] ?: 'Updated'); ?> · <?php echo date('M j, Y · g:i A', strtotime($activity['created_at'])); ?></span></div><span class="activity-status"><?php echo ah($activity['new_status'] ?: 'Updated'); ?></span></div><?php endforeach; ?>
<?php if ($totalPages > 1): ?><nav class="activity-pagination"><?php if ($page > 1): ?><a href="?page=<?php echo $page - 1; ?>">&laquo; Previous</a><?php endif; ?><?php for ($p=1; $p <= $totalPages; $p++): ?><a class="<?php echo $p === $page ? 'active' : ''; ?>" href="?page=<?php echo $p; ?>"><?php echo $p; ?></a><?php endfor; ?><?php if ($page < $totalPages): ?><a href="?page=<?php echo $page + 1; ?>">Next &raquo;</a><?php endif; ?></nav><?php endif; ?>
<?php else: ?><div class="activity-empty">No recent activity recorded by you.</div><?php endif; ?>
</section></div></main></div><script src="admin.js"></script></body></html>
