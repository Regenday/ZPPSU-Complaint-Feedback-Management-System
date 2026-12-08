<?php
session_start();
require_once '../db.php';
require_once '../auth.php';
require_once '../feedback_helper.php';
require_once '../department_helper.php';
require_login('admin');
ensureFeedbackSchema($db);

$departmentOptions = getDepartmentOptions($db);
$departments = array_column($departmentOptions, 'department_name');

$departmentInput = $_GET['department'] ?? '';
$departmentFilter = is_string($departmentInput) && in_array($departmentInput, $departments, true)
    ? $departmentInput
    : '';
$ratingFilter = filter_input(INPUT_GET, 'rating', FILTER_VALIDATE_INT);
if ($ratingFilter === false || $ratingFilter === null || $ratingFilter < 1 || $ratingFilter > 5) {
    $ratingFilter = 0;
}

function bindFeedbackStatement(mysqli_stmt $statement, string $types, array &$parameters): void
{
    if (!$parameters) return;
    $bind = [$statement, $types];
    foreach (array_keys($parameters) as $key) {
        $bind[] = &$parameters[$key];
    }
    call_user_func_array('mysqli_stmt_bind_param', $bind);
}

$departmentWhere = '';
$departmentParameters = [];
$departmentTypes = '';
if ($departmentFilter !== '') {
    $departmentWhere = ' WHERE subject = ?';
    $departmentParameters[] = $departmentFilter;
    $departmentTypes = 's';
}
$summaryStatement = mysqli_prepare(
    $db,
    'SELECT COUNT(*) AS total, AVG(rating) AS average_rating FROM feedback' . $departmentWhere
);
if (!$summaryStatement) {
    throw new RuntimeException('Unable to prepare department feedback summary: ' . mysqli_error($db));
}
bindFeedbackStatement($summaryStatement, $departmentTypes, $departmentParameters);
if (!mysqli_stmt_execute($summaryStatement)) {
    $error = mysqli_stmt_error($summaryStatement);
    mysqli_stmt_close($summaryStatement);
    throw new RuntimeException('Unable to load department feedback summary: ' . $error);
}
$feedbackSummary = mysqli_fetch_assoc(mysqli_stmt_get_result($summaryStatement));
mysqli_stmt_close($summaryStatement);
$totalFeedback = (int)($feedbackSummary['total'] ?? 0);

$ratingCounts = array_fill(1, 5, 0);
$ratingSql = 'SELECT rating, COUNT(*) AS total FROM feedback' . $departmentWhere . ' GROUP BY rating';
$ratingStatement = mysqli_prepare($db, $ratingSql);
if (!$ratingStatement) {
    throw new RuntimeException('Unable to prepare feedback ratings: ' . mysqli_error($db));
}
$ratingParameters = $departmentParameters;
bindFeedbackStatement($ratingStatement, $departmentTypes, $ratingParameters);
if (!mysqli_stmt_execute($ratingStatement)) {
    $error = mysqli_stmt_error($ratingStatement);
    mysqli_stmt_close($ratingStatement);
    throw new RuntimeException('Unable to load feedback ratings: ' . $error);
}
$ratingResult = mysqli_stmt_get_result($ratingStatement);
while ($row = mysqli_fetch_assoc($ratingResult)) {
    $rating = (int)$row['rating'];
    if ($rating >= 1 && $rating <= 5) {
        $ratingCounts[$rating] = (int)$row['total'];
    }
}
mysqli_stmt_close($ratingStatement);

$pageSize = 10;
$page = max(1, (int)($_GET['page'] ?? 1));
$feedback = [];
$conditions = [];
$parameters = [];
$types = '';
if ($departmentFilter !== '') {
    $conditions[] = 'f.subject = ?';
    $types .= 's';
    $parameters[] = $departmentFilter;
}
if ($ratingFilter) {
    $conditions[] = 'f.rating = ?';
    $types .= 'i';
    $parameters[] = $ratingFilter;
}
$whereSql = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
$countStatement = mysqli_prepare($db, 'SELECT COUNT(*) FROM feedback f' . $whereSql);
if (!$countStatement) {
    throw new RuntimeException('Unable to prepare feedback count: ' . mysqli_error($db));
}
$countParameters = $parameters;
bindFeedbackStatement($countStatement, $types, $countParameters);
if (!mysqli_stmt_execute($countStatement)) {
    $error = mysqli_stmt_error($countStatement);
    mysqli_stmt_close($countStatement);
    throw new RuntimeException('Unable to count filtered feedback: ' . $error);
}
$filteredFeedbackCount = (int)mysqli_fetch_row(mysqli_stmt_get_result($countStatement))[0];
mysqli_stmt_close($countStatement);
$totalPages = max(1, (int)ceil($filteredFeedbackCount / $pageSize));
$page = min($page, $totalPages);
$offset = ($page - 1) * $pageSize;
$feedbackSql = 'SELECT f.*, u.full_name FROM feedback f LEFT JOIN users u ON u.id=f.user_id'
    . $whereSql . ' ORDER BY f.submitted_at DESC LIMIT ? OFFSET ?';
$listTypes = $types . 'ii';
$listParameters = $parameters;
$listParameters[] = $pageSize;
$listParameters[] = $offset;
$statement = mysqli_prepare($db, $feedbackSql);
if (!$statement) {
    throw new RuntimeException('Unable to prepare feedback list: ' . mysqli_error($db));
}
bindFeedbackStatement($statement, $listTypes, $listParameters);
if (!mysqli_stmt_execute($statement)) {
    $error = mysqli_stmt_error($statement);
    mysqli_stmt_close($statement);
    throw new RuntimeException('Unable to load feedback list: ' . $error);
}
$result = mysqli_stmt_get_result($statement);
while ($row = mysqli_fetch_assoc($result)) $feedback[] = $row;
mysqli_stmt_close($statement);
function h($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width"><title>Feedback | Admin</title><link rel="stylesheet" href="admin.css"><style>
.logout-link{width:100%;border:0;font-family:inherit;text-align:left}.admin-actions{padding:28px 36px}.admin-actions h1{font-size:25px;margin:0}.admin-actions p{color:#8493a5;font-size:12px}.feedback-page{margin:0 36px 30px}.feedback-summary-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:16px;margin-bottom:16px}.feedback-summary-card,.rating-summary-card{background:#fff;border:1px solid #e6ebf1;border-radius:12px;padding:18px}.feedback-total{font-size:30px;font-weight:800;color:#173b60}.feedback-average{font-size:12px;color:#8493a5;margin-top:3px}.rating-breakdown{display:grid;gap:9px}.rating-summary-row{display:grid;grid-template-columns:65px 1fr 45px;align-items:center;gap:10px;font-size:11px}.rating-stars{color:#e5a832}.rating-progress{height:8px;border-radius:99px;background:#edf1f5;overflow:hidden}.rating-progress span{display:block;height:100%;background:#dcae45;border-radius:99px}.rating-percent{text-align:right;font-weight:700;color:#526983}.feedback-toolbar{display:flex;justify-content:flex-end;align-items:center;gap:10px;padding:16px 20px;border-bottom:1px solid #edf0f4}.feedback-toolbar select,.feedback-toolbar button{height:38px;border:1px solid #dce4ec;border-radius:8px;padding:0 12px;color:#526983;background:#fff}.feedback-toolbar button{border:0;background:#173b60;color:#fff;font-size:11px;font-weight:700;cursor:pointer}.feedback-page .panel-heading{padding-bottom:0}.feedback-empty{padding:25px;text-align:center;color:#8493a5}.feedback-list{padding:0 20px 20px}.admin-pagination{display:flex;justify-content:center;align-items:center;gap:5px;padding:16px;border-top:1px solid #edf0f4}.admin-pagination a,.admin-pagination span{min-width:32px;height:32px;display:flex;align-items:center;justify-content:center;border-radius:7px;border:1px solid #dce4ec;background:#fff;color:#526983;text-decoration:none;font-size:11px;font-weight:700}.admin-pagination a.active{background:#173b60;border-color:#173b60;color:#fff}@media(max-width:900px){.feedback-summary-grid{grid-template-columns:1fr}}@media(max-width:700px){.feedback-toolbar{align-items:stretch;flex-direction:column}.feedback-toolbar select,.feedback-toolbar button{width:100%}.feedback-page{margin-left:18px;margin-right:18px}}
</style></head>
<body class="admin-page"><div class="admin-shell">
<aside class="admin-sidebar"><a class="brand" href="dashboard.php"><img src="../user/img/logo.jpg" alt="ZPPSU logo"><span><strong>COMPLAINT AND FEEDBACK</strong><small>Your complaints and feedback are heard.</small></span></a><div class="nav-caption">WORKSPACE</div><nav class="side-nav">
<a class="nav-link" href="dashboard.php"><span class="nav-icon">▦</span>Overview</a><a class="nav-link" href="complaints.php"><span class="nav-icon">▤</span>Complaints &amp; Inquiries</a><a class="nav-link active" href="feedback.php"><span class="nav-icon">✳</span>Feedback</a><a class="nav-link" href="analytics.php"><span class="nav-icon">▥</span>Analytics</a><a class="nav-link" href="activity.php"><span class="nav-icon">◷</span>Recent Activity</a></nav><div class="nav-caption nav-caption-spaced">SYSTEM</div><nav class="side-nav"><a class="nav-link" href="people.php"><span class="nav-icon">♙</span>User Management</a><a class="nav-link" href="departments.php"><span class="nav-icon">▦</span>Departments</a><a class="nav-link" href="categories.php"><span class="nav-icon">▧</span>Complaint Categories</a><a class="nav-link" href="programs.php"><span class="nav-icon">▤</span>Academic Programs</a><a class="nav-link" href="settings.php"><span class="nav-icon">⚙</span>Settings</a></nav></aside>
<main class="admin-main"><header class="topbar"><div class="topbar-left"><button class="mobile-menu" id="mobileMenu">☰</button><div><span class="top-eyebrow">ADMINISTRATION</span><strong>Feedback</strong></div></div></header>
<div class="admin-actions"><h1>Feedback</h1><p>Review feedback submitted by students.</p></div>
<div class="feedback-page">
    <div class="feedback-summary-grid">
        <section class="feedback-summary-card"><div style="font-size:11px;color:#8493a5;font-weight:800;text-transform:uppercase"><?php echo $departmentFilter !== '' ? 'Feedback for ' . h($departmentFilter) : 'All feedback submissions'; ?></div><div class="feedback-total"><?php echo number_format($totalFeedback); ?></div></section>
        <section class="feedback-summary-card"><div style="font-size:11px;color:#8493a5;font-weight:800;text-transform:uppercase"><?php echo $departmentFilter !== '' ? 'Average rating for ' . h($departmentFilter) : 'Average rating across departments'; ?></div><div class="feedback-total"><?php echo $feedbackSummary['average_rating'] !== null ? number_format((float)$feedbackSummary['average_rating'], 1) : '—'; ?><small style="font-size:14px"> / 5</small></div></section>
        <section class="rating-summary-card"><div style="font-size:11px;color:#8493a5;font-weight:800;text-transform:uppercase;margin-bottom:12px">Rating percentage</div><div class="rating-breakdown">
            <?php for ($stars = 5; $stars >= 1; $stars--): ?>
                <?php $percentage = $totalFeedback ? round(($ratingCounts[$stars] / $totalFeedback) * 100) : 0; ?>
                <div class="rating-summary-row"><span class="rating-stars"><?php echo $stars; ?> ★</span><div class="rating-progress"><span style="width:<?php echo $percentage; ?>%"></span></div><span class="rating-percent"><?php echo $percentage; ?>%</span></div>
            <?php endfor; ?>
        </div></section>
    </div>
    <section class="panel">
        <form class="feedback-toolbar" method="get">
            <select name="department" aria-label="Filter feedback by department">
                <option value="">All departments</option>
                <?php foreach ($departments as $department): ?>
                    <option value="<?php echo h($department); ?>" <?php echo $departmentFilter === $department ? 'selected' : ''; ?>><?php echo h($department); ?></option>
                <?php endforeach; ?>
            </select>
            <select name="rating" aria-label="Filter feedback by rating">
                <option value="">All ratings</option>
                <?php for ($stars = 5; $stars >= 1; $stars--): ?>
                    <option value="<?php echo $stars; ?>" <?php echo $ratingFilter === $stars ? 'selected' : ''; ?>><?php echo $stars; ?> star<?php echo $stars === 1 ? '' : 's'; ?></option>
                <?php endfor; ?>
            </select>
            <button type="submit">Apply filters</button>
        </form>
        <div class="feedback-list">
        <?php foreach ($feedback as $f): ?><div class="feedback-item">
            <?php $feedbackAuthor = !empty($f['is_anonymous']) ? 'Anonymous' : ($f['full_name'] ?: 'Student'); ?>
            <div class="feedback-avatar"><?php echo h(strtoupper(substr($feedbackAuthor,0,1))); ?></div>
            <div class="feedback-copy"><strong><?php echo h($f['subject'] ?: 'General feedback'); ?></strong><p><?php echo h($f['message']); ?></p><span><?php echo h($feedbackAuthor); ?> · <?php echo date('M j, Y',strtotime($f['submitted_at'])); ?></span></div>
            <div class="rating"><?php echo $f['rating'] ? str_repeat('★',(int)$f['rating']) : '—'; ?></div>
        </div><?php endforeach; ?>
        <?php if (!$feedback): ?><div class="feedback-empty">No feedback matches the selected department and rating filters.</div><?php endif; ?>
        </div>
        <?php if ($totalPages > 1): ?><nav class="admin-pagination" aria-label="Feedback pagination">
            <?php $paginationFilters = ['department' => $departmentFilter, 'rating' => $ratingFilter ?: '']; ?>
            <?php if ($page > 1): ?><a href="?<?php echo h(http_build_query($paginationFilters + ['page' => $page - 1])); ?>">Prev</a><?php endif; ?>
            <?php for ($i = 1; $i <= $totalPages; $i++): ?><a class="<?php echo $i === $page ? 'active' : ''; ?>" href="?<?php echo h(http_build_query($paginationFilters + ['page' => $i])); ?>"><?php echo $i; ?></a><?php endfor; ?>
            <?php if ($page < $totalPages): ?><a href="?<?php echo h(http_build_query($paginationFilters + ['page' => $page + 1])); ?>">Next</a><?php endif; ?>
        </nav><?php endif; ?>
    </section>
</div>
</main></div><script src="admin.js"></script></body></html>
