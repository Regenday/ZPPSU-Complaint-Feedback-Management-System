<?php
session_start();
require_once '../db.php';
require_once '../auth.php';
require_login('admin');

$category = trim($_GET['category'] ?? '');
$status = trim($_GET['status'] ?? '');
$year = trim($_GET['year'] ?? '');
$month = trim($_GET['month'] ?? '');

$allowedStatuses = ['Pending', 'Under Review', 'In Progress', 'Resolved', 'Rejected'];

$categories = [];
$result = mysqli_query($db, "SELECT DISTINCT category FROM complaints WHERE category IS NOT NULL AND category <> '' ORDER BY category");
while ($row = mysqli_fetch_assoc($result)) $categories[] = $row['category'];

$years = [];
$result = mysqli_query($db, "SELECT DISTINCT YEAR(submitted_at) AS year FROM complaints WHERE submitted_at IS NOT NULL ORDER BY year DESC");
while ($row = mysqli_fetch_assoc($result)) $years[] = (string)$row['year'];

$conditions = [];
$types = '';
$parameters = [];
if ($category !== '') {
    $conditions[] = 'category = ?';
    $types .= 's';
    $parameters[] = $category;
}
if (in_array($status, $allowedStatuses, true)) {
    $conditions[] = 'status = ?';
    $types .= 's';
    $parameters[] = $status;
}
if (preg_match('/^\d{4}$/', $year)) {
    $conditions[] = 'YEAR(submitted_at) = ?';
    $types .= 's';
    $parameters[] = $year;
}
if (preg_match('/^(0?[1-9]|1[0-2])$/', $month)) {
    $conditions[] = 'MONTH(submitted_at) = ?';
    $types .= 'i';
    $parameters[] = (int)$month;
}
$where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';

$summarySql = "SELECT COUNT(*) AS total,
                      SUM(status = 'Resolved') AS resolved
               FROM complaints $where";
$statement = mysqli_prepare($db, $summarySql);
if ($parameters) {
    mysqli_stmt_bind_param($statement, $types, ...$parameters);
}
mysqli_stmt_execute($statement);
$summary = mysqli_fetch_assoc(mysqli_stmt_get_result($statement));
mysqli_stmt_close($statement);

$total = (int)($summary['total'] ?? 0);
$resolved = (int)($summary['resolved'] ?? 0);
$rate = $total ? round($resolved / $total * 100) : 0;

$statusSql = "SELECT status, COUNT(*) AS total FROM complaints $where GROUP BY status ORDER BY FIELD(status, 'Pending', 'Under Review', 'In Progress', 'Resolved', 'Rejected')";
$statement = mysqli_prepare($db, $statusSql);
if ($parameters) {
    mysqli_stmt_bind_param($statement, $types, ...$parameters);
}
mysqli_stmt_execute($statement);
$statusResult = mysqli_stmt_get_result($statement);
$statusRows = [];
while ($row = mysqli_fetch_assoc($statusResult)) $statusRows[] = $row;
mysqli_stmt_close($statement);

$maxStatusCount = 1;
foreach ($statusRows as $row) $maxStatusCount = max($maxStatusCount, (int)$row['total']);

$complaintSql = "SELECT reference_number, subject, category, status, submitted_at FROM complaints $where ORDER BY submitted_at DESC";
$statement = mysqli_prepare($db, $complaintSql);
if ($parameters) {
    mysqli_stmt_bind_param($statement, $types, ...$parameters);
}
mysqli_stmt_execute($statement);
$complaintResult = mysqli_stmt_get_result($statement);
$reportComplaints = [];
while ($row = mysqli_fetch_assoc($complaintResult)) $reportComplaints[] = $row;
mysqli_stmt_close($statement);

$monthNames = ['', 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
$appliedFilters = [];
if ($category !== '') $appliedFilters[] = 'Category: ' . $category;
if ($status !== '') $appliedFilters[] = 'Status: ' . $status;
if ($year !== '') $appliedFilters[] = 'Year: ' . $year;
if ($month !== '') $appliedFilters[] = 'Month: ' . $monthNames[(int)$month];
if (!$appliedFilters) $appliedFilters[] = 'All complaints';

function h($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Analytics | Admin</title>
    <link rel="stylesheet" href="admin.css">
    <style>
        .admin-actions{padding:28px 36px}.admin-actions h1{font-size:25px;margin:0}.admin-actions p{color:#8493a5;font-size:12px}
        .analytics-content{margin:0 36px 30px}.analytics-filter-bar{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));align-items:end;gap:10px;background:#fff;border:1px solid #e6ebf1;border-radius:12px;padding:16px;margin-bottom:16px}
        .analytics-filter{display:flex;flex-direction:column;gap:6px;min-width:0}.analytics-filter select{width:100%;min-width:0}.analytics-filter label{font-size:9px;font-weight:800;color:#8493a5;text-transform:uppercase}.analytics-filter select,.analytics-filter button{height:38px;border:1px solid #dce4ec;border-radius:8px;background:#fff;padding:0 11px;font:600 11px 'DM Sans',sans-serif;color:#526983}
        .analytics-filter button{border:0;background:#173b60;color:#fff;padding:0 16px;cursor:pointer}.analytics-filter .reset{background:#fff;border:1px solid #dce4ec;text-decoration:none;display:flex;align-items:center;color:#526983;padding:0 16px}
        .analytics-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;margin-bottom:16px}
        .bar-chart-card{grid-column:1/-1}.status-chart{height:260px;display:flex;align-items:flex-end;gap:18px;border-bottom:1px solid #dfe6ee;padding:20px 12px 30px;overflow-x:auto}
        .status-bar-column{min-width:90px;flex:1;height:100%;display:flex;flex-direction:column;align-items:center;justify-content:flex-end}.status-bar-value{font-size:11px;font-weight:800;color:#526983;margin-bottom:7px}.status-bar-track{width:min(54px,70%);height:190px;display:flex;align-items:flex-end}.status-bar{width:100%;min-height:4px;border-radius:8px 8px 2px 2px;background:linear-gradient(180deg,#6f99c2,#315d88)}.status-bar.pending{background:linear-gradient(180deg,#ecc266,#d6a43a)}.status-bar.resolved{background:linear-gradient(180deg,#6bc19e,#3d9d77)}.status-bar.rejected{background:linear-gradient(180deg,#d98b8b,#bd6262)}
        .status-bar-label{font-size:9px;color:#8493a5;margin-top:9px;text-align:center}.analytics-empty{text-align:center;color:#8493a5;font-size:12px;padding:70px 20px}
        @media(max-width:900px){.analytics-grid{grid-template-columns:1fr}.analytics-filter-bar{grid-template-columns:repeat(6,130px);overflow-x:auto}.analytics-filter select{width:130px}}
        .analytics-actions{display:flex;justify-content:flex-end;margin-bottom:16px}.print-report-button{height:38px;border:0;border-radius:8px;background:#287a59;color:#fff;padding:0 16px;font:700 11px 'DM Sans',sans-serif;cursor:pointer}.print-report-header{display:none}.print-report-table{width:100%;border-collapse:collapse;margin-top:18px;font-size:11px}.print-report-table th,.print-report-table td;border:1px solid #ccd5df;padding:8px;text-align:left}.print-report-table th{background:#eef3f8}
        @media print{
            @page{size:A4 portrait;margin:14mm}
            body{background:#fff!important;color:#000}.admin-sidebar,.topbar,.admin-actions,.analytics-filter-bar,.analytics-actions,.mobile-menu{display:none!important}.admin-main{margin:0!important}.analytics-content{margin:0!important}.print-report-header{display:block!important;margin-bottom:18px}.print-report-header h1{font-size:22px;margin:0 0 5px}.print-report-header p{font-size:11px;margin:3px 0}.analytics-grid{display:block}.panel{break-inside:avoid;margin-bottom:12px;box-shadow:none}.status-chart{height:220px}.print-report-table{break-inside:auto}.print-report-table tr{break-inside:avoid}
        }
    </style>
</head>
<body class="admin-page"><div class="admin-shell">
<aside class="admin-sidebar" id="adminSidebar">
    <a class="brand" href="dashboard.php"><img src="../user/img/logo.jpg" alt="ZPPSU logo"><span><strong>COMPLAINT AND FEEDBACK</strong><small>Your complaints and feedback are heard.</small></span></a>
    <div class="nav-caption">WORKSPACE</div>
    <nav class="side-nav"><a class="nav-link" href="dashboard.php"><span class="nav-icon">▦</span>Overview</a><a class="nav-link" href="complaints.php"><span class="nav-icon">▤</span>Complaints &amp; Inquiries</a><a class="nav-link" href="feedback.php"><span class="nav-icon">✳</span>Feedback</a>    <a class="nav-link active" href="analytics.php"><span class="nav-icon">▥</span>Analytics</a>
    <a class="nav-link" href="activity.php"><span class="nav-icon">◷</span>Recent Activity</a></nav>
    <div class="nav-caption nav-caption-spaced">SYSTEM</div>
    <nav class="side-nav"><a class="nav-link" href="people.php"><span class="nav-icon">♙</span>User Management</a>    <a class="nav-link" href="departments.php"><span class="nav-icon">▦</span>Departments</a><a class="nav-link" href="categories.php"><span class="nav-icon">▧</span>Complaint Categories</a><a class="nav-link" href="programs.php"><span class="nav-icon">▤</span>Academic Programs</a><a class="nav-link" href="settings.php"><span class="nav-icon">⚙</span>Settings</a></nav>
</aside>
<main class="admin-main">
<header class="topbar"><div class="topbar-left"><button class="mobile-menu" id="mobileMenu">☰</button><div><span class="top-eyebrow">ADMINISTRATION</span><strong>Analytics</strong></div></div></header>
<div class="admin-actions"><h1>Analytics</h1><p>Filter and review complaint totals and resolution performance.</p></div>
<div class="analytics-content">
    <div class="print-report-header">
        <h1>Complaint Analytics Report</h1>
        <p><strong>Filter:</strong> <?php echo h(implode(' | ', $appliedFilters)); ?></p>
        <p><strong>Generated:</strong> <?php echo date('F j, Y, g:i A'); ?></p>
    </div>
    <form class="analytics-filter-bar" method="get">
        <div class="analytics-filter"><label>Category</label><select name="category"><option value="">All categories</option><?php foreach ($categories as $item): ?><option value="<?php echo h($item); ?>" <?php echo $category === $item ? 'selected' : ''; ?>><?php echo h($item); ?></option><?php endforeach; ?></select></div>
        <div class="analytics-filter"><label>Status</label><select name="status"><option value="">All statuses</option><?php foreach ($allowedStatuses as $item): ?><option value="<?php echo h($item); ?>" <?php echo $status === $item ? 'selected' : ''; ?>><?php echo h($item); ?></option><?php endforeach; ?></select></div>
        <div class="analytics-filter"><label>Year</label><select name="year"><option value="">All years</option><?php foreach ($years as $item): ?><option value="<?php echo h($item); ?>" <?php echo $year === $item ? 'selected' : ''; ?>><?php echo h($item); ?></option><?php endforeach; ?></select></div>
        <div class="analytics-filter"><label>Month</label><select name="month"><option value="">All months</option><?php for ($i = 1; $i <= 12; $i++): ?><option value="<?php echo $i; ?>" <?php echo $month === (string)$i || $month === sprintf('%02d', $i) ? 'selected' : ''; ?>><?php echo date('F', mktime(0, 0, 0, $i, 1)); ?></option><?php endfor; ?></select></div>
        <div class="analytics-filter"><label>&nbsp;</label><button type="submit">Apply filters</button></div>
        <div class="analytics-filter"><label>&nbsp;</label><a class="reset" href="analytics.php">Reset</a></div>
    </form>
    <div class="analytics-actions"><button class="print-report-button" type="button" onclick="window.print()">Print / Save report</button></div>
    <section class="analytics-grid">
        <article class="panel"><div class="panel-heading"><div><h2>Total complaints</h2><p>Matching selected filters</p></div></div><div class="resolution-number"><?php echo number_format($total); ?></div></article>
        <article class="panel"><div class="panel-heading"><div><h2>Resolution rate</h2><p>Resolved complaints</p></div></div><div class="resolution-number"><?php echo $rate; ?><small>%</small></div></article>
        <article class="panel bar-chart-card"><div class="panel-heading"><div><h2>Complaint status bar graph</h2><p>Number of complaints by status</p></div></div>
            <?php if ($statusRows): ?>
            <div class="status-chart"><?php foreach ($statusRows as $row): $count=(int)$row['total']; $height=$count ? max(5,round($count/$maxStatusCount*100)) : 0; $class=strtolower(str_replace(' ', '-', $row['status'])); ?>
                <div class="status-bar-column"><div class="status-bar-value"><?php echo $count; ?></div><div class="status-bar-track"><div class="status-bar <?php echo $class; ?>" style="height:<?php echo $height; ?>%"></div></div><div class="status-bar-label"><?php echo h($row['status']); ?></div></div>
            <?php endforeach; ?></div>
            <?php else: ?><div class="analytics-empty">No complaints match the selected filters.</div><?php endif; ?>
        </article>
    </section>
    <section class="panel print-report-records">
        <div class="panel-heading"><div><h2>Complaints included in report</h2><p><?php echo number_format(count($reportComplaints)); ?> record(s) match the current filters</p></div></div>
        <?php if ($reportComplaints): ?>
        <div class="table-scroll">
            <table class="print-report-table">
                <thead><tr><th>Reference</th><th>Subject</th><th>Category</th><th>Status</th><th>Date submitted</th></tr></thead>
                <tbody>
                <?php foreach ($reportComplaints as $complaint): ?>
                    <tr><td><?php echo h($complaint['reference_number']); ?></td><td><?php echo h($complaint['subject']); ?></td><td><?php echo h($complaint['category']); ?></td><td><?php echo h($complaint['status']); ?></td><td><?php echo date('M j, Y', strtotime($complaint['submitted_at'])); ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
        <div class="analytics-empty">No complaint records match the selected filters.</div>
        <?php endif; ?>
    </section>
</div>
</main></div><script src="admin.js"></script></body></html>
