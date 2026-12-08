<?php
session_start();
require_once '../db.php';
require_once '../auth.php';
require_login('department');

$departmentId = (int)($_SESSION['department_id'] ?? 0);
$departmentUserId = (int)($_SESSION['user_id'] ?? 0);
$departmentUserName = $_SESSION['full_name'] ?? 'Department Personnel';

if ($departmentId <= 0) {
    http_response_code(403);
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Department Account Not Assigned</title>
        <style>
            body{margin:0;min-height:100vh;display:grid;place-items:center;background:#f4f7fb;font-family:Arial,sans-serif;color:#18324f}
            .message{width:min(440px,calc(100% - 40px));box-sizing:border-box;background:#fff;border-radius:14px;padding:30px;text-align:center;box-shadow:0 18px 50px rgba(8,24,43,.12)}
            .message h1{font-size:20px;margin:0 0 10px}.message p{color:#8493a5;font-size:13px;line-height:1.6;margin:0 0 22px}.message a{display:inline-block;padding:11px 18px;border-radius:8px;background:#173b60;color:#fff;text-decoration:none;font-size:12px;font-weight:700}
        </style>
    </head>
    <body>
        <div class="message">
            <h1>Department Not Assigned</h1>
            <p>Your account is not linked to a department. Please contact the system administrator.</p>
            <a href="../logout.php">Log out</a>
        </div>
    </body>
    </html>
    <?php
    exit;
}

if (empty($_SESSION['csrf_department'])) {
    $_SESSION['csrf_department'] = bin2hex(random_bytes(32));
}

function dh($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
function dCount(mysqli $db, string $sql, int $departmentId): int {
    $stmt = mysqli_prepare($db, $sql);
    if (!$stmt) return 0;
    mysqli_stmt_bind_param($stmt, 'i', $departmentId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row = $result ? mysqli_fetch_row($result) : null;
    mysqli_stmt_close($stmt);
    return (int)($row[0] ?? 0);
}
function dStatusClass(string $status): string {
    return match ($status) {
        'Pending' => 'pending',
        'Under Review' => 'review',
        'In Progress' => 'progress',
        'Resolved' => 'resolved',
        'Rejected' => 'rejected',
        default => 'neutral'
    };
}

$flash = $_SESSION['department_flash'] ?? null;
unset($_SESSION['department_flash']);

// Department personnel may update only complaints assigned to their own department.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_complaint') {
    $returnTo = ($_POST['return_to'] ?? '') === 'assigned_complaints.php' ? 'assigned_complaints.php' : 'dashboard.php';
    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_department'], $token)) {
        $_SESSION['department_flash'] = ['type' => 'error', 'message' => 'Your session token expired. Please try again.'];
        header('Location: ' . $returnTo);
        exit;
    }

    $complaintId = filter_input(INPUT_POST, 'complaint_id', FILTER_VALIDATE_INT);
    $newStatus = trim($_POST['new_status'] ?? '');
    $remarks = trim($_POST['remarks'] ?? '');
    $allowedStatuses = ['Under Review', 'In Progress', 'Resolved', 'Rejected'];

    if (!$complaintId || !in_array($newStatus, $allowedStatuses, true) || $remarks === '') {
        $_SESSION['department_flash'] = ['type' => 'error', 'message' => 'Please choose a valid status and provide an update or remarks.'];
        header('Location: ' . $returnTo);
        exit;
    }

    if (mb_strlen($remarks) > 2000) {
        $_SESSION['department_flash'] = ['type' => 'error', 'message' => 'Remarks must not exceed 2,000 characters.'];
        header('Location: ' . $returnTo);
        exit;
    }

    mysqli_begin_transaction($db);
    try {
        $find = mysqli_prepare($db, "SELECT id, user_id, status, reference_number FROM complaints WHERE id = ? AND department_id = ? AND status <> 'Pending' LIMIT 1 FOR UPDATE");
        if (!$find) throw new Exception('Unable to verify complaint access.');
        mysqli_stmt_bind_param($find, 'ii', $complaintId, $departmentId);
        mysqli_stmt_execute($find);
        $complaint = mysqli_fetch_assoc(mysqli_stmt_get_result($find));
        mysqli_stmt_close($find);

        if (!$complaint) throw new Exception('This complaint is not assigned to your department or no longer exists.');

        $oldStatus = $complaint['status'];
        $update = mysqli_prepare($db, 'UPDATE complaints SET status = ? WHERE id = ? AND department_id = ?');
        if (!$update) throw new Exception('Unable to update complaint status.');
        mysqli_stmt_bind_param($update, 'sii', $newStatus, $complaintId, $departmentId);
        if (!mysqli_stmt_execute($update)) throw new Exception('Unable to save complaint status.');
        mysqli_stmt_close($update);

        $history = mysqli_prepare($db, 'INSERT INTO complaint_updates (complaint_id, user_id, old_status, new_status, remarks) VALUES (?, ?, ?, ?, ?)');
        if (!$history) throw new Exception('Unable to save complaint activity.');
        mysqli_stmt_bind_param($history, 'iisss', $complaintId, $departmentUserId, $oldStatus, $newStatus, $remarks);
        if (!mysqli_stmt_execute($history)) throw new Exception('Unable to save complaint activity.');
        mysqli_stmt_close($history);

        // Respect the student's complaint update notification preference when a settings row exists.
        $notify = true;
        $settings = mysqli_prepare($db, 'SELECT complaint_updates FROM user_settings WHERE user_id = ? LIMIT 1');
        if ($settings) {
            mysqli_stmt_bind_param($settings, 'i', $complaint['user_id']);
            mysqli_stmt_execute($settings);
            $settingRow = mysqli_fetch_assoc(mysqli_stmt_get_result($settings));
            mysqli_stmt_close($settings);
            if ($settingRow) $notify = ((int)$settingRow['complaint_updates'] === 1);
        }

        if ($notify) {
            $title = 'Complaint status updated';
            $message = 'Your complaint ' . $complaint['reference_number'] . ' is now marked as ' . $newStatus . '. Department update: ' . $remarks;
            $notificationType = 'Complaint Update';
            $notification = mysqli_prepare($db, 'INSERT INTO notifications (user_id, title, message, notification_type) VALUES (?, ?, ?, ?)');
            if ($notification) {
                mysqli_stmt_bind_param($notification, 'isss', $complaint['user_id'], $title, $message, $notificationType);
                if (!mysqli_stmt_execute($notification)) throw new Exception('Unable to create student notification.');
                mysqli_stmt_close($notification);
            }
        }

        mysqli_commit($db);
        $_SESSION['department_flash'] = ['type' => 'success', 'message' => 'Complaint ' . $complaint['reference_number'] . ' was updated successfully.'];
    } catch (Throwable $e) {
        mysqli_rollback($db);
        $_SESSION['department_flash'] = ['type' => 'error', 'message' => $e->getMessage()];
    }

    header('Location: ' . $returnTo);
    exit;
}

$departmentName = 'Department Workspace';
$deptStmt = mysqli_prepare($db, 'SELECT department_name FROM departments WHERE id = ? LIMIT 1');
if ($deptStmt) {
    mysqli_stmt_bind_param($deptStmt, 'i', $departmentId);
    mysqli_stmt_execute($deptStmt);
    $deptRow = mysqli_fetch_assoc(mysqli_stmt_get_result($deptStmt));
    if ($deptRow) $departmentName = $deptRow['department_name'];
    mysqli_stmt_close($deptStmt);
}

$totalAssigned = dCount($db, "SELECT COUNT(*) FROM complaints WHERE department_id = ? AND status <> 'Pending'", $departmentId);
$pendingCount = dCount($db, "SELECT COUNT(*) FROM complaints WHERE department_id = ? AND status = 'Under Review'", $departmentId);
$openCount = dCount($db, "SELECT COUNT(*) FROM complaints WHERE department_id = ? AND status NOT IN ('Resolved','Rejected','Pending')", $departmentId);
$activeCount = dCount($db, "SELECT COUNT(*) FROM complaints WHERE department_id = ? AND status IN ('Under Review','In Progress')", $departmentId);
$resolvedCount = dCount($db, "SELECT COUNT(*) FROM complaints WHERE department_id = ? AND status = 'Resolved'", $departmentId);
$rejectedCount = dCount($db, "SELECT COUNT(*) FROM complaints WHERE department_id = ? AND status = 'Rejected'", $departmentId);
$resolutionRate = $totalAssigned > 0 ? round(($resolvedCount / $totalAssigned) * 100) : 0;

$search = trim($_GET['search'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');
$validFilters = ['', 'Pending', 'Under Review', 'In Progress', 'Resolved', 'Rejected'];
if (!in_array($statusFilter, $validFilters, true)) $statusFilter = '';

$complaints = [];
$sql = "SELECT c.id, c.reference_number, c.subject, c.category, c.description, c.is_anonymous, c.status, c.submitted_at, c.updated_at, u.full_name, u.student_number
        FROM complaints c
        LEFT JOIN users u ON u.id = c.user_id
        WHERE c.department_id = ? AND c.status <> 'Pending'";
$params = [$departmentId];
$types = 'i';
if ($statusFilter !== '') { $sql .= ' AND c.status = ?'; $types .= 's'; $params[] = $statusFilter; }
if ($search !== '') {
    $sql .= ' AND (c.reference_number LIKE ? OR c.subject LIKE ? OR c.category LIKE ? OR u.full_name LIKE ? OR u.student_number LIKE ?)';
    $like = '%' . $search . '%';
    $types .= 'sssss';
    array_push($params, $like, $like, $like, $like, $like);
}
$sql .= ' ORDER BY c.updated_at DESC LIMIT 100';
$listStmt = mysqli_prepare($db, $sql);
if ($listStmt) {
    $bindArgs = [$listStmt, $types];
    foreach ($params as $key => $value) $bindArgs[] = &$params[$key];
    call_user_func_array('mysqli_stmt_bind_param', $bindArgs);
    mysqli_stmt_execute($listStmt);
    $listResult = mysqli_stmt_get_result($listStmt);
    while ($listResult && ($row = mysqli_fetch_assoc($listResult))) $complaints[] = $row;
    mysqli_stmt_close($listStmt);
}

$activities = [];
$activitySql = "SELECT cu.old_status, cu.new_status, cu.remarks, cu.created_at, c.reference_number, c.subject
                FROM complaint_updates cu
                INNER JOIN complaints c ON c.id = cu.complaint_id
                WHERE c.department_id = ? AND c.status <> 'Pending'
                ORDER BY cu.created_at DESC LIMIT 6";
$activityStmt = mysqli_prepare($db, $activitySql);
if ($activityStmt) {
    mysqli_stmt_bind_param($activityStmt, 'i', $departmentId);
    mysqli_stmt_execute($activityStmt);
    $activityResult = mysqli_stmt_get_result($activityStmt);
    while ($activityResult && ($row = mysqli_fetch_assoc($activityResult))) $activities[] = $row;
    mysqli_stmt_close($activityStmt);
}

$initials = '';
foreach (preg_split('/\s+/', trim($departmentUserName)) as $part) if ($part !== '') $initials .= strtoupper(substr($part, 0, 1));
$initials = substr($initials ?: 'DP', 0, 2);
$firstName = explode(' ', trim($departmentUserName))[0] ?: 'there';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Department Workspace | Complaint and Feedback System</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="department.css">
</head>
<body class="department-page">
<div class="dept-shell">
    <div class="sidebar-overlay" id="sidebarOverlay"></div>
    <aside class="dept-sidebar" id="deptSidebar">
        <a class="brand" href="dashboard.php">
            <img src="../user/img/logo.jpg" alt="ZPPSU logo">
            <span><strong>COMPLAINT AND FEEDBACK</strong><small>Your complaints and feedback are heard.</small></span>
        </a>
        <div class="nav-caption">WORKSPACE</div>
        <nav class="side-nav" aria-label="Department navigation">
            <a class="nav-link active" href="dashboard.php"><span class="nav-icon">▦</span><span>Overview</span></a>
            <a class="nav-link" href="assigned_complaints.php"><span class="nav-icon">▤</span><span>Complaints &amp; Inquiries</span><span class="nav-count"><?php echo $openCount; ?></span></a>
            <a class="nav-link" href="analytics.php"><span class="nav-icon">▥</span><span>Data Analytics</span></a>
            <a class="nav-link" href="activity.php"><span class="nav-icon">◷</span><span>Activity history</span></a>
        </nav>
        <div class="nav-caption nav-caption-spaced">ACCOUNT</div>
        <nav class="side-nav">
            <a class="nav-link" href="#department-info"><span class="nav-icon">▣</span><span>Department profile</span></a>
        </nav>
        <div class="sidebar-bottom">
            <div class="support-card"><div class="support-mark">?</div><strong>Department workspace</strong><p>Review assigned concerns and keep students informed with clear progress updates.</p></div>
            <a class="logout-link" href="../logout.php"><span>↪</span> Sign out</a>
        </div>
    </aside>

    <main class="dept-main" id="overview">
        <header class="topbar">
            <div class="topbar-left">
                <button class="mobile-menu" id="mobileMenu" aria-label="Open navigation" aria-expanded="false">☰</button>
                <div><span class="top-eyebrow">DEPARTMENT PORTAL</span><strong>Overview</strong></div>
            </div>
            <div class="topbar-right">
                <div class="top-date"><span class="date-dot"></span><?php echo date('l, F j, Y'); ?></div>
                <button class="notification-button" type="button" title="Notifications" aria-label="Notifications">♧</button>
                <div class="profile"><div class="avatar"><?php echo dh($initials); ?></div><div class="profile-copy"><strong><?php echo dh($departmentUserName); ?></strong><span>Department Personnel</span></div></div>
            </div>
        </header>

        <div class="page-content">
            <?php if ($flash): ?>
                <div class="flash-message <?php echo dh($flash['type']); ?>" role="status"><span><?php echo $flash['type'] === 'success' ? '✓' : '!'; ?></span><?php echo dh($flash['message']); ?><button type="button" class="flash-close" aria-label="Dismiss message">×</button></div>
            <?php endif; ?>

            <section class="welcome-row">
                <div><div class="eyebrow">COMPLAINT AND FEEDBACK SYSTEM</div><h1>Welcome back, <?php echo dh($firstName); ?> <span class="wave">✦</span></h1><p>Here's an overview of the concerns assigned to your department.</p><div class="department-chip"><span></span><?php echo dh($departmentName); ?></div></div>
                <a class="outline-button" href="assigned_complaints.php"><span>＋</span> Review assigned concerns</a>
            </section>

            <section class="stats-grid" aria-label="Department complaint summary">
                <article class="stat-card"><div class="stat-top"><span>Assigned complaints</span><span class="stat-icon blue">▤</span></div><div class="stat-value"><?php echo number_format($totalAssigned); ?></div><div class="stat-foot"><span class="tiny-dot blue-dot"></span> Total assigned to your department</div></article>
                <article class="stat-card"><div class="stat-top"><span>Pending review</span><span class="stat-icon amber">◷</span></div><div class="stat-value"><?php echo number_format($pendingCount); ?></div><div class="stat-foot"><span class="tiny-dot amber-dot"></span> Awaiting department action</div></article>
                <article class="stat-card"><div class="stat-top"><span>In progress</span><span class="stat-icon violet">↗</span></div><div class="stat-value"><?php echo number_format($activeCount); ?></div><div class="stat-foot"><span class="tiny-dot violet-dot"></span> Under review or being handled</div></article>
                <article class="stat-card"><div class="stat-top"><span>Resolved</span><span class="stat-icon green">✓</span></div><div class="stat-value"><?php echo number_format($resolvedCount); ?></div><div class="stat-foot"><span class="tiny-dot green-dot"></span> <?php echo $resolutionRate; ?>% of assigned complaints</div></article>
            </section>

            <section class="content-grid">
                <article class="panel focus-panel">
                    <div class="panel-heading"><div><h2>Department workload</h2><p>Current status of complaints assigned to you</p></div><span class="panel-tag">Live summary</span></div>
                    <div class="workload-list">
                        <div class="workload-row"><span class="workload-label"><i class="status-dot pending-dot"></i>Pending</span><strong><?php echo $pendingCount; ?></strong><div class="workload-track"><span class="pending-fill" style="width:<?php echo $totalAssigned ? round($pendingCount/$totalAssigned*100) : 0; ?>%"></span></div></div>
                        <div class="workload-row"><span class="workload-label"><i class="status-dot review-dot"></i>Under review</span><strong><?php echo dCount($db, "SELECT COUNT(*) FROM complaints WHERE department_id = ? AND status = 'Under Review'", $departmentId); ?></strong><div class="workload-track"><span class="review-fill" style="width:<?php echo $totalAssigned ? round(dCount($db, "SELECT COUNT(*) FROM complaints WHERE department_id = ? AND status = 'Under Review'", $departmentId)/$totalAssigned*100) : 0; ?>%"></span></div></div>
                        <div class="workload-row"><span class="workload-label"><i class="status-dot progress-dot"></i>In progress</span><strong><?php echo dCount($db, "SELECT COUNT(*) FROM complaints WHERE department_id = ? AND status = 'In Progress'", $departmentId); ?></strong><div class="workload-track"><span class="progress-fill" style="width:<?php echo $totalAssigned ? round(dCount($db, "SELECT COUNT(*) FROM complaints WHERE department_id = ? AND status = 'In Progress'", $departmentId)/$totalAssigned*100) : 0; ?>%"></span></div></div>
                        <div class="workload-row"><span class="workload-label"><i class="status-dot resolved-dot"></i>Resolved</span><strong><?php echo $resolvedCount; ?></strong><div class="workload-track"><span class="resolved-fill" style="width:<?php echo $totalAssigned ? round($resolvedCount/$totalAssigned*100) : 0; ?>%"></span></div></div>
                        <div class="workload-row"><span class="workload-label"><i class="status-dot rejected-dot"></i>Rejected</span><strong><?php echo $rejectedCount; ?></strong><div class="workload-track"><span class="rejected-fill" style="width:<?php echo $totalAssigned ? round($rejectedCount/$totalAssigned*100) : 0; ?>%"></span></div></div>
                    </div>
                </article>
                <article class="panel department-panel" id="department-info"><div class="panel-heading"><div><h2>Department profile</h2><p>Your assigned workspace</p></div><span class="profile-icon">▣</span></div><div class="department-emblem">▦</div><h3><?php echo dh($departmentName); ?></h3><p class="department-description">This account can review and update complaints routed to this department.</p><div class="department-meta"><span>Account</span><strong><?php echo dh($departmentUserName); ?></strong></div><div class="department-meta"><span>Access level</span><strong>Department personnel</strong></div><div class="department-meta"><span>Assigned complaints</span><strong><?php echo $totalAssigned; ?></strong></div></article>
            </section>

            <footer class="page-footer"><span>© <?php echo date('Y'); ?> Complaint and Feedback System</span><span>Department Complaint Workspace</span></footer>
        </div>
    </main>
</div>

<script src="department.js"></script>
<script src="../notifications.js"></script>
</body>
</html>
