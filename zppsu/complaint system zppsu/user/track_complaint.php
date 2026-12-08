<?php
session_start();
require_once '../db.php';
require_once '../auth.php';
require_login('student');

$studentId = (int)$_SESSION['user_id'];
$studentName = $_SESSION['full_name'] ?? 'Student';
$studentCourse = trim(($_SESSION['course'] ?? '') . ' ' . ($_SESSION['year_level'] ?? '') . ' ' . ($_SESSION['section'] ?? ''));
$studentCourse = $studentCourse !== '' ? $studentCourse : 'Student';
$reference = trim($_GET['reference'] ?? '');
$complaint = null;
$history = [];
$recentComplaints = [];

function trackEscape($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$statusLabels = [
    'Pending' => 'Awaiting forwarding',
    'Under Review' => 'Under review',
    'In Progress' => 'In progress',
    'Resolved' => 'Resolved',
    'Rejected' => 'Rejected'
];

if ($reference !== '') {
    $statement = mysqli_prepare(
        $db,
        "SELECT c.id, c.reference_number, c.subject, c.category, c.description, c.status,
                c.submitted_at, c.updated_at, d.department_name
         FROM complaints c
         LEFT JOIN departments d ON d.id = c.department_id
         WHERE c.reference_number = ? AND c.user_id = ?
         LIMIT 1"
    );
    if (!$statement) {
        throw new RuntimeException('Unable to prepare complaint tracking lookup: ' . mysqli_error($db));
    }
    mysqli_stmt_bind_param($statement, 'si', $reference, $studentId);
    if (!mysqli_stmt_execute($statement)) {
        $error = mysqli_stmt_error($statement);
        mysqli_stmt_close($statement);
        throw new RuntimeException('Unable to search for this complaint: ' . $error);
    }
    $complaint = mysqli_fetch_assoc(mysqli_stmt_get_result($statement)) ?: null;
    mysqli_stmt_close($statement);

    if ($complaint) {
        $historyStatement = mysqli_prepare(
            $db,
            'SELECT old_status, new_status, remarks, created_at
             FROM complaint_updates
             WHERE complaint_id = ?
             ORDER BY created_at ASC, id ASC'
        );
        if (!$historyStatement) {
            throw new RuntimeException('Unable to prepare complaint history lookup: ' . mysqli_error($db));
        }
        mysqli_stmt_bind_param($historyStatement, 'i', $complaint['id']);
        if (!mysqli_stmt_execute($historyStatement)) {
            $error = mysqli_stmt_error($historyStatement);
            mysqli_stmt_close($historyStatement);
            throw new RuntimeException('Unable to load complaint history: ' . $error);
        }
        $historyResult = mysqli_stmt_get_result($historyStatement);
        while ($row = mysqli_fetch_assoc($historyResult)) {
            $history[] = $row;
        }
        mysqli_stmt_close($historyStatement);
    }
}

$recentStatement = mysqli_prepare(
    $db,
    'SELECT reference_number, subject, status, submitted_at
     FROM complaints
     WHERE user_id = ?
     ORDER BY submitted_at DESC
     LIMIT 10'
);
if (!$recentStatement) {
    throw new RuntimeException('Unable to prepare recent complaints lookup: ' . mysqli_error($db));
}
mysqli_stmt_bind_param($recentStatement, 'i', $studentId);
if (!mysqli_stmt_execute($recentStatement)) {
    $error = mysqli_stmt_error($recentStatement);
    mysqli_stmt_close($recentStatement);
    throw new RuntimeException('Unable to load your complaints: ' . $error);
}
$recentResult = mysqli_stmt_get_result($recentStatement);
while ($row = mysqli_fetch_assoc($recentResult)) {
    $recentComplaints[] = $row;
}
mysqli_stmt_close($recentStatement);

$statusDescription = [
    'Pending' => 'Your complaint has been received and is waiting to be forwarded to a department.',
    'Under Review' => 'The assigned department is reviewing your complaint.',
    'In Progress' => 'The assigned department is working on your complaint.',
    'Resolved' => 'The complaint has been marked as resolved.',
    'Rejected' => 'The complaint has been closed by the assigned department.'
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Track a Complaint | Complaint and Feedback System</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/style.css?v=<?= filemtime(__DIR__ . '/css/style.css') ?>">
    <link rel="stylesheet" href="css/mobile-sidebar.css?v=<?= filemtime(__DIR__ . '/css/mobile-sidebar.css') ?>">
    <style>
        .tracking-content{max-width:1100px}
        .tracking-search{display:flex;gap:10px;padding:20px 22px}
        .tracking-search .sr-only{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}
        .tracking-search input{flex:1;min-width:0;height:44px;padding:0 13px;border:1px solid #dce4ec;border-radius:8px;font:inherit;font-size:13px}
        .tracking-search button{height:44px;padding:0 18px;border:0;border-radius:8px;background:#122f52;color:#fff;font:700 12px Inter,sans-serif;cursor:pointer}
        .tracking-message{margin:0 22px 18px;padding:12px 14px;border-radius:8px;background:#fff5e5;color:#8b6420;font-size:12px}
        .tracking-overview{padding:22px}
        .tracking-reference{color:#8091a6;font-size:11px;font-weight:800;letter-spacing:.8px}
        .tracking-overview h2{margin:8px 0;color:#173451;font-size:21px}
        .tracking-overview>p{color:#73859a;font-size:13px;line-height:1.6}
        .tracking-facts{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;margin-top:18px}
        .tracking-fact{padding:13px;background:#f8fafc;border-radius:8px}
        .tracking-fact span{display:block;color:#8798aa;font-size:9px;font-weight:800;text-transform:uppercase;margin-bottom:5px}
        .tracking-fact strong{font-size:12px;color:#294766}
        .tracking-status{display:inline-flex;padding:7px 11px;border-radius:30px;background:#edf4fd;color:#315d88;font-size:11px;font-weight:800}
        .tracking-status.resolved{background:#eaf7ef;color:#287a59}.tracking-status.rejected{background:#fff0ef;color:#a63e3e}
        .tracking-timeline{padding:0 22px 22px}
        .tracking-timeline h3{margin:0 0 16px;font-size:14px;color:#173451}
        .tracking-event{position:relative;display:grid;grid-template-columns:17px minmax(0,1fr) auto;gap:12px;padding:0 0 19px}
        .tracking-event:not(:last-child):before{content:"";position:absolute;left:6px;top:15px;bottom:0;width:2px;background:#dce4ec}
        .tracking-event-dot{z-index:1;width:14px;height:14px;margin-top:2px;border-radius:50%;background:#315d88;border:3px solid #e8f0f8}
        .tracking-event-copy strong{display:block;color:#294766;font-size:12px}
        .tracking-event-copy p{margin:5px 0 0;color:#73859a;font-size:11px;line-height:1.6;white-space:pre-wrap}
        .tracking-event time{color:#8798aa;font-size:10px;white-space:nowrap}
        .tracking-empty{padding:24px;text-align:center;color:#8798aa;font-size:12px}
        .tracking-list{margin-top:20px}
        .tracking-list .panel-header{padding:18px 22px}
        .tracking-complaint-link{display:grid;grid-template-columns:minmax(0,1fr) auto auto;gap:15px;align-items:center;padding:15px 22px;border-bottom:1px solid #edf0f3;color:inherit;text-decoration:none}
        .tracking-complaint-link:last-child{border-bottom:0}
        .tracking-complaint-link:hover{background:#f8fafc}
        .tracking-complaint-title strong{display:block;color:#173451;font-size:12px;margin-bottom:5px}
        .tracking-complaint-title span{color:#8798aa;font-size:10px}
        .tracking-complaint-date{color:#8798aa;font-size:10px}
        @media(max-width:650px){.tracking-content{padding:24px 16px}.tracking-search{padding:15px;flex-direction:column}.tracking-search button{width:100%}.tracking-overview,.tracking-timeline{padding-left:16px;padding-right:16px}.tracking-facts{grid-template-columns:1fr}.tracking-event{grid-template-columns:17px minmax(0,1fr)}.tracking-event time{grid-column:2}.tracking-complaint-link{grid-template-columns:minmax(0,1fr) auto;gap:8px;padding:14px}.tracking-complaint-date{grid-column:1}}
    </style>
</head>
<body>
<aside class="sidebar" id="sidebar">
    <div class="brand">
        <img src="img/logo.jpg" alt="ZPPSU Logo" class="brand-logo">
        <div><h2>COMPLAINT AND FEEDBACK</h2><p>Your complaints and feedback are heard.</p></div>
    </div>
    <div class="menu-label">WORKSPACE</div>
    <nav class="menu" aria-label="Student navigation">
        <a href="dashboard.php"><span class="menu-icon">▦</span>Overview</a>
        <a href="my_complaints.php" class="active"><span class="menu-icon">▤</span>My complaints</a>
        <a href="feedback.php"><span class="menu-icon">▱</span>Feedback</a>
        <a href="reports.php"><span class="menu-icon">♧</span>Reports</a>
    </nav>
    <div class="menu-label support-label">SUPPORT</div>
    <nav class="menu">
        <a href="help_center.php"><span class="menu-icon">ⓘ</span>Help center</a>
        <a href="settings.php"><span class="menu-icon">⚙</span>Settings</a>
    </nav>
    <div class="help-card"><div class="help-icon">▤</div><h4>Need immediate help?</h4><p>Contact the Student Affairs and Services office.</p></div>
</aside>
<div class="sidebar-backdrop" id="sidebarBackdrop" aria-hidden="true"></div>
<main class="main">
    <header class="topbar">
        <button class="mobile-menu" id="studentMenuToggle" type="button" aria-label="Open navigation" aria-controls="sidebar" aria-expanded="false">☰</button>
        <div class="top-title"><small>STUDENT PORTAL</small><h3>Track a complaint</h3></div>
        <div class="top-actions">
            <button class="icon-button" type="button" title="Notifications" aria-label="Notifications">♧</button>
            <div class="profile"><div class="avatar"><?= trackEscape(strtoupper(substr($studentName, 0, 1)) . 'S') ?></div><div class="profile-info"><strong><?= trackEscape($studentName) ?></strong><small><?= trackEscape($studentCourse) ?></small></div></div>
        </div>
    </header>
    <section class="content tracking-content">
        <div class="welcome">
            <div><div class="date-label">COMPLAINT TRACKING</div><h1>Track your concern</h1><p>Enter your ticket ID to see the latest status and update history.</p></div>
        </div>
        <section class="panel" aria-label="Search for a complaint">
            <form class="tracking-search" method="get">
                <label class="sr-only" for="trackingReference">Ticket ID</label>
                <input id="trackingReference" name="reference" value="<?= trackEscape($reference) ?>" placeholder="Ticket ID (for example, ZP-2026-ABC123)" maxlength="64" required>
                <button type="submit">Track complaint</button>
            </form>
            <?php if ($reference !== '' && !$complaint): ?>
                <p class="tracking-message" role="status">No complaint with that ticket ID was found in your account. Check the ID and try again.</p>
            <?php endif; ?>
            <?php if ($complaint): ?>
                <?php
                $currentStatus = $complaint['status'];
                $statusClass = strtolower(str_replace(' ', '-', $currentStatus));
                ?>
                <div class="tracking-overview">
                    <span class="tracking-reference"><?= trackEscape($complaint['reference_number']) ?></span>
                    <h2><?= trackEscape($complaint['subject']) ?></h2>
                    <p><?= trackEscape($statusDescription[$currentStatus] ?? 'Your complaint status has been updated.') ?></p>
                    <div class="tracking-facts">
                        <div class="tracking-fact"><span>Current status</span><strong><span class="tracking-status <?= trackEscape($statusClass) ?>"><?= trackEscape($statusLabels[$currentStatus] ?? $currentStatus) ?></span></strong></div>
                        <div class="tracking-fact"><span>Department</span><strong><?= trackEscape($currentStatus === 'Pending' ? 'Not assigned yet' : ($complaint['department_name'] ?: 'Not assigned yet')) ?></strong></div>
                        <div class="tracking-fact"><span>Submitted</span><strong><?= trackEscape(date('M j, Y, g:i A', strtotime($complaint['submitted_at']))) ?></strong></div>
                    </div>
                </div>
                <div class="tracking-timeline">
                    <h3>Status history</h3>
                    <div class="tracking-event">
                        <span class="tracking-event-dot" aria-hidden="true"></span>
                        <div class="tracking-event-copy"><strong>Complaint submitted</strong><p><?= trackEscape($complaint['category']) ?></p></div>
                        <time datetime="<?= trackEscape(date(DATE_ATOM, strtotime($complaint['submitted_at']))) ?>"><?= trackEscape(date('M j, Y, g:i A', strtotime($complaint['submitted_at']))) ?></time>
                    </div>
                    <?php foreach ($history as $event): ?>
                        <div class="tracking-event">
                            <span class="tracking-event-dot" aria-hidden="true"></span>
                            <div class="tracking-event-copy">
                                <strong><?= trackEscape($statusLabels[$event['new_status']] ?? $event['new_status']) ?></strong>
                                <p><?= trackEscape($event['remarks'] ?: (($statusLabels[$event['old_status']] ?? $event['old_status']) . ' → ' . ($statusLabels[$event['new_status']] ?? $event['new_status']))) ?></p>
                            </div>
                            <time datetime="<?= trackEscape(date(DATE_ATOM, strtotime($event['created_at']))) ?>"><?= trackEscape(date('M j, Y, g:i A', strtotime($event['created_at']))) ?></time>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <?php if ($recentComplaints): ?>
            <section class="panel tracking-list">
                <div class="panel-header"><div><h3>Your recent complaints</h3><p>Select one to view its tracking details.</p></div><a class="view-all" href="my_complaints.php">My complaints ›</a></div>
                <?php foreach ($recentComplaints as $recent): ?>
                    <a class="tracking-complaint-link" href="track_complaint.php?reference=<?= rawurlencode($recent['reference_number']) ?>">
                        <span class="tracking-complaint-title"><strong><?= trackEscape($recent['subject']) ?></strong><span><?= trackEscape($recent['reference_number']) ?></span></span>
                        <span class="tracking-status <?= trackEscape(strtolower(str_replace(' ', '-', $recent['status']))) ?>"><?= trackEscape($statusLabels[$recent['status']] ?? $recent['status']) ?></span>
                        <span class="tracking-complaint-date"><?= trackEscape(date('M j, Y', strtotime($recent['submitted_at']))) ?></span>
                    </a>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>
    </section>
</main>
<script src="../mobile-sidebar.js?v=<?= filemtime(__DIR__ . '/../mobile-sidebar.js') ?>"></script>
<script src="../notifications.js"></script>
</body>
</html>
