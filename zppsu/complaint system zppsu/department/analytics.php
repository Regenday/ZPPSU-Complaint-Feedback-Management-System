<?php
session_start();
require_once '../db.php';
require_once '../auth.php';
require_login('department');

$departmentId = (int)($_SESSION['department_id'] ?? 0);
if ($departmentId <= 0) {
    http_response_code(403);
    exit('Your account is not assigned to a department.');
}

function analyticsRows(mysqli $db, string $sql, int $departmentId): array
{
    $statement = mysqli_prepare($db, $sql);
    if (!$statement) {
        throw new RuntimeException('Unable to prepare department analytics query: ' . mysqli_error($db));
    }
    mysqli_stmt_bind_param($statement, 'i', $departmentId);
    if (!mysqli_stmt_execute($statement)) {
        $error = mysqli_stmt_error($statement);
        mysqli_stmt_close($statement);
        throw new RuntimeException('Unable to load department analytics: ' . $error);
    }
    $result = mysqli_stmt_get_result($statement);
    $rows = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $rows[] = $row;
    }
    mysqli_stmt_close($statement);
    return $rows;
}

function ah($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$departmentStatement = mysqli_prepare($db, 'SELECT department_name FROM departments WHERE id = ? LIMIT 1');
if (!$departmentStatement) {
    throw new RuntimeException('Unable to load department information.');
}
mysqli_stmt_bind_param($departmentStatement, 'i', $departmentId);
mysqli_stmt_execute($departmentStatement);
$department = mysqli_fetch_assoc(mysqli_stmt_get_result($departmentStatement));
mysqli_stmt_close($departmentStatement);
if (!$department) {
    http_response_code(403);
    exit('Your account is not assigned to an active department.');
}
$departmentName = $department['department_name'];

$statusRows = analyticsRows(
    $db,
    "SELECT status, COUNT(*) AS total FROM complaints
     WHERE department_id = ? GROUP BY status",
    $departmentId
);
$statusCounts = ['Pending' => 0, 'Under Review' => 0, 'In Progress' => 0, 'Resolved' => 0, 'Rejected' => 0];
foreach ($statusRows as $row) {
    if (isset($statusCounts[$row['status']])) {
        $statusCounts[$row['status']] = (int)$row['total'];
    }
}
$totalComplaints = array_sum($statusCounts);
$resolvedCount = $statusCounts['Resolved'];
$closedCount = $resolvedCount + $statusCounts['Rejected'];
$resolutionRate = $totalComplaints > 0 ? round($resolvedCount / $totalComplaints * 100) : 0;

$categoryRows = analyticsRows(
    $db,
    "SELECT category, COUNT(*) AS total FROM complaints
     WHERE department_id = ? AND category IS NOT NULL AND category <> ''
     GROUP BY category ORDER BY total DESC, category ASC",
    $departmentId
);
$maxCategoryCount = 1;
foreach ($categoryRows as $row) {
    $maxCategoryCount = max($maxCategoryCount, (int)$row['total']);
}

$monthlyRows = analyticsRows(
    $db,
    "SELECT DATE_FORMAT(submitted_at, '%Y-%m') AS month_key, COUNT(*) AS total
     FROM complaints
     WHERE department_id = ? AND submitted_at >= DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 11 MONTH), '%Y-%m-01')
     GROUP BY month_key ORDER BY month_key",
    $departmentId
);
$monthlyCounts = [];
foreach ($monthlyRows as $row) {
    $monthlyCounts[$row['month_key']] = (int)$row['total'];
}
$monthlyTrend = [];
for ($offset = 11; $offset >= 0; $offset--) {
    $monthDate = new DateTime('first day of this month');
    $monthDate->modify('-' . $offset . ' months');
    $monthKey = $monthDate->format('Y-m');
    $monthlyTrend[] = [
        'label' => $monthDate->format('M Y'),
        'total' => $monthlyCounts[$monthKey] ?? 0
    ];
}
$maxMonthlyCount = 1;
foreach ($monthlyTrend as $month) {
    $maxMonthlyCount = max($maxMonthlyCount, $month['total']);
}

$resolutionRows = analyticsRows(
    $db,
    "SELECT COUNT(*) AS resolved, AVG(TIMESTAMPDIFF(DAY, submitted_at, updated_at)) AS average_days
     FROM complaints
     WHERE department_id = ? AND status = 'Resolved'",
    $departmentId
);
$averageResolutionDays = $resolutionRows ? $resolutionRows[0]['average_days'] : null;

$recentComplaints = analyticsRows(
    $db,
    "SELECT reference_number, subject, category, status, submitted_at
     FROM complaints WHERE department_id = ?
     ORDER BY submitted_at DESC LIMIT 50",
    $departmentId
);

$statusColors = [
    'Pending' => 'pending',
    'Under Review' => 'review',
    'In Progress' => 'progress',
    'Resolved' => 'resolved',
    'Rejected' => 'rejected'
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Analytics | Department</title>
    <link rel="stylesheet" href="department.css">
    <style>
        .analytics-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;margin-bottom:17px}
        .analytics-card{background:#fff;border:1px solid var(--line);border-radius:11px;padding:20px;box-shadow:var(--shadow);min-width:0}
        .analytics-card h2{font:800 13px Manrope,sans-serif;color:#243d59;margin:0 0 5px}
        .analytics-card>p{font-size:10px;color:#96a3b2;margin:0 0 18px}
        .analytics-stat-grid{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:12px;margin-bottom:17px}
        .analytics-stat{background:#fff;border:1px solid var(--line);border-radius:11px;padding:16px}
        .analytics-stat span{display:block;color:#8191a4;font-size:10px}
        .analytics-stat strong{display:block;margin-top:8px;color:#1d3855;font:800 24px Manrope,sans-serif}
        .analytics-bars{display:grid;gap:12px}
        .analytics-bar-row{display:grid;grid-template-columns:minmax(90px,1fr) minmax(100px,2fr) 35px;align-items:center;gap:10px}
        .analytics-bar-label{font-size:10px;color:#657b91;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
        .analytics-track{height:9px;border-radius:10px;background:#f0f3f7;overflow:hidden}
        .analytics-track span{height:100%;display:block;border-radius:10px;background:#6c98ce}
        .analytics-bar-row strong{text-align:right;font-size:10px;color:#334b65}
        .analytics-months{display:flex;align-items:flex-end;gap:8px;height:190px;padding:10px 0 0;border-bottom:1px solid #e8edf3;overflow-x:auto}
        .analytics-month{height:100%;min-width:40px;flex:1;display:flex;flex-direction:column;justify-content:flex-end;align-items:center;gap:6px}
        .analytics-month strong{font-size:9px;color:#536a82}
        .analytics-month-bar{width:min(28px,75%);min-height:3px;border-radius:6px 6px 2px 2px;background:linear-gradient(180deg,#7fa6d3,#315d88)}
        .analytics-month small{height:25px;font-size:8px;color:#8999ac;white-space:nowrap;writing-mode:vertical-rl;transform:rotate(180deg)}
        .analytics-table-wrap{overflow-x:auto}
        .analytics-table{width:100%;border-collapse:collapse;min-width:650px}
        .analytics-table th{background:#f8fafc;color:#93a1b0;font-size:9px;letter-spacing:.7px;text-align:left;padding:11px}
        .analytics-table td{padding:12px 11px;border-top:1px solid #f0f2f5;color:#61768c;font-size:11px}
        .analytics-table td strong{color:#344c66}
        .analytics-status{display:inline-block;padding:5px 8px;border-radius:20px;background:#edf4fd;color:#527fb5;font-size:9px;font-weight:800;white-space:nowrap}
        .analytics-status.pending{background:#fff6e7;color:#b78531}.analytics-status.progress{background:#f1effb;color:#8071b7}.analytics-status.resolved{background:#eaf7ef;color:#4c9a70}.analytics-status.rejected{background:#fff0ef;color:#c16f6b}
        .analytics-empty{padding:25px;text-align:center;color:#96a3b2;font-size:11px}
        @media(max-width:1050px){.analytics-stat-grid{grid-template-columns:repeat(3,minmax(0,1fr))}}
        @media(max-width:760px){.analytics-grid{grid-template-columns:1fr}.analytics-stat-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
    </style>
</head>
<body class="department-page">
<div class="dept-shell">
    <div class="sidebar-overlay" id="sidebarOverlay"></div>
    <aside class="dept-sidebar" id="deptSidebar">
        <a class="brand" href="dashboard.php"><img src="../user/img/logo.jpg" alt="ZPPSU logo"><span><strong>COMPLAINT AND FEEDBACK</strong><small>Your complaints and feedback are heard.</small></span></a>
        <div class="nav-caption">WORKSPACE</div>
        <nav class="side-nav" aria-label="Department navigation">
            <a class="nav-link" href="dashboard.php"><span class="nav-icon">▦</span><span>Overview</span></a>
            <a class="nav-link" href="assigned_complaints.php"><span class="nav-icon">▤</span><span>Complaints &amp; Inquiries</span></a>
            <a class="nav-link active" href="analytics.php"><span class="nav-icon">▥</span><span>Data Analytics</span></a>
            <a class="nav-link" href="activity.php"><span class="nav-icon">◷</span><span>Activity history</span></a>
        </nav>
        <div class="sidebar-bottom">
            <div class="support-card"><div class="support-mark">?</div><strong>Department workspace</strong><p>Analytics are limited to complaints assigned to <?php echo ah($departmentName); ?>.</p></div>
            <a class="logout-link" href="../logout.php"><span>↪</span> Sign out</a>
        </div>
    </aside>
    <main class="dept-main">
        <header class="topbar"><div class="topbar-left"><button class="mobile-menu" id="mobileMenu" aria-label="Open navigation" aria-expanded="false">☰</button><div><span class="top-eyebrow">DEPARTMENT PORTAL</span><strong>Data Analytics</strong></div></div></header>
        <div class="page-content">
            <section class="welcome-row"><div><div class="eyebrow">COMPLAINT PERFORMANCE</div><h1>Data Analytics</h1><p>Complaint statistics and records for <?php echo ah($departmentName); ?> only.</p></div></section>
            <section class="analytics-stat-grid" aria-label="Complaint summary">
                <article class="analytics-stat"><span>Total complaints received</span><strong><?php echo number_format($totalComplaints); ?></strong></article>
                <article class="analytics-stat"><span>Pending</span><strong><?php echo number_format($statusCounts['Pending']); ?></strong></article>
                <article class="analytics-stat"><span>In progress</span><strong><?php echo number_format($statusCounts['In Progress'] + $statusCounts['Under Review']); ?></strong></article>
                <article class="analytics-stat"><span>Resolved</span><strong><?php echo number_format($resolvedCount); ?></strong></article>
                <article class="analytics-stat"><span>Rejected</span><strong><?php echo number_format($statusCounts['Rejected']); ?></strong></article>
            </section>
            <section class="analytics-grid">
                <article class="analytics-card">
                    <h2>Complaint status</h2><p>Current status of complaints assigned to this department.</p>
                    <div class="analytics-bars">
                        <?php foreach ($statusCounts as $status => $count): ?>
                            <div class="analytics-bar-row"><span class="analytics-bar-label"><?php echo ah($status); ?></span><div class="analytics-track"><span style="width:<?php echo $totalComplaints ? round($count / $totalComplaints * 100) : 0; ?>%;background:<?php echo $status === 'Resolved' ? '#65b187' : ($status === 'Rejected' ? '#d68181' : ($status === 'Pending' ? '#e5b35d' : '#6c98ce')); ?>"></span></div><strong><?php echo number_format($count); ?></strong></div>
                        <?php endforeach; ?>
                    </div>
                </article>
                <article class="analytics-card">
                    <h2>Resolution statistics</h2><p>Resolution performance for all department complaints.</p>
                    <div class="analytics-stat-grid" style="grid-template-columns:repeat(2,minmax(0,1fr));margin:0">
                        <div class="analytics-stat"><span>Resolved</span><strong><?php echo number_format($resolvedCount); ?></strong></div>
                        <div class="analytics-stat"><span>Resolution rate</span><strong><?php echo $resolutionRate; ?>%</strong></div>
                        <div class="analytics-stat"><span>Rejected / closed</span><strong><?php echo number_format($closedCount); ?></strong></div>
                        <div class="analytics-stat"><span>Average days to resolve</span><strong><?php echo $averageResolutionDays === null ? '—' : number_format((float)$averageResolutionDays, 1); ?></strong></div>
                    </div>
                </article>
                <article class="analytics-card">
                    <h2>Complaint categories</h2><p>Frequency by category from actual complaint records.</p>
                    <?php if ($categoryRows): ?><div class="analytics-bars"><?php foreach ($categoryRows as $row): ?><div class="analytics-bar-row"><span class="analytics-bar-label" title="<?php echo ah($row['category']); ?>"><?php echo ah($row['category']); ?></span><div class="analytics-track"><span style="width:<?php echo round((int)$row['total'] / $maxCategoryCount * 100); ?>%"></span></div><strong><?php echo number_format((int)$row['total']); ?></strong></div><?php endforeach; ?></div><?php else: ?><div class="analytics-empty">No categorized complaints are assigned yet.</div><?php endif; ?>
                </article>
                <article class="analytics-card">
                    <h2>Monthly complaint trend</h2><p>Complaints received over the last 12 months.</p>
                    <div class="analytics-months"><?php foreach ($monthlyTrend as $month): ?><div class="analytics-month" title="<?php echo ah($month['label'] . ': ' . $month['total']); ?>"><strong><?php echo number_format($month['total']); ?></strong><div class="analytics-month-bar" style="height:<?php echo $month['total'] ? max(4, round($month['total'] / $maxMonthlyCount * 100)) : 2; ?>%"></div><small><?php echo ah($month['label']); ?></small></div><?php endforeach; ?></div>
                </article>
            </section>
            <section class="analytics-card">
                <h2>Complaint records</h2><p>Most recent records assigned to <?php echo ah($departmentName); ?> (up to 50).</p>
                <?php if ($recentComplaints): ?><div class="analytics-table-wrap"><table class="analytics-table"><thead><tr><th>REFERENCE</th><th>COMPLAINT</th><th>CATEGORY</th><th>SUBMITTED</th><th>STATUS</th></tr></thead><tbody><?php foreach ($recentComplaints as $complaint): ?><tr><td><?php echo ah($complaint['reference_number']); ?></td><td><strong><?php echo ah($complaint['subject']); ?></strong></td><td><?php echo ah($complaint['category']); ?></td><td><?php echo ah(date('M j, Y', strtotime($complaint['submitted_at']))); ?></td><td><span class="analytics-status <?php echo ah($statusColors[$complaint['status']] ?? ''); ?>"><?php echo ah($complaint['status']); ?></span></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><div class="analytics-empty">No complaints have been assigned to this department.</div><?php endif; ?>
            </section>
            <footer class="page-footer"><span>© <?php echo date('Y'); ?> Complaint and Feedback System</span><span>Department Complaint Analytics</span></footer>
        </div>
    </main>
</div>
<script src="department.js"></script>
</body>
</html>
