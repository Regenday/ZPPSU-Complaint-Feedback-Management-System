<?php
session_start();
require_once '../db.php';
require_once '../auth.php';
require_once '../feedback_helper.php';
require_once '../notification_helper.php';
require_login('admin');
ensureFeedbackSchema($db);

$complaintMessage = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_complaint_status'])) {
    require_valid_csrf();
    $complaintId = (int)($_POST['complaint_id'] ?? 0);
    $allowedStatuses = ['Pending', 'Under Review', 'In Progress', 'Resolved', 'Rejected'];
    $status = $_POST['status'] ?? '';

    if ($complaintId > 0 && in_array($status, $allowedStatuses, true)) {
        mysqli_begin_transaction($db);
        try {
            $find = mysqli_prepare($db, 'SELECT status, user_id, reference_number FROM complaints WHERE id = ? LIMIT 1 FOR UPDATE');
            if (!$find) throw new RuntimeException('Unable to find the complaint.');
            mysqli_stmt_bind_param($find, 'i', $complaintId);
            if (!mysqli_stmt_execute($find)) throw new RuntimeException('Unable to load the complaint.');
            $current = mysqli_fetch_assoc(mysqli_stmt_get_result($find));
            mysqli_stmt_close($find);
            if (!$current) throw new RuntimeException('The complaint no longer exists.');

            $oldStatus = (string)$current['status'];
            if ($oldStatus !== $status) {
                $update = mysqli_prepare($db, 'UPDATE complaints SET status = ? WHERE id = ?');
                if (!$update) throw new RuntimeException('Unable to prepare the status update.');
                mysqli_stmt_bind_param($update, 'si', $status, $complaintId);
                if (!mysqli_stmt_execute($update)) throw new RuntimeException('Unable to update the complaint status.');
                mysqli_stmt_close($update);

                $history = mysqli_prepare($db, 'INSERT INTO complaint_updates (complaint_id, user_id, old_status, new_status, remarks) VALUES (?, ?, ?, ?, ?)');
                if (!$history) throw new RuntimeException('Unable to prepare complaint history.');
                $adminId = (int)$_SESSION['user_id'];
                $remarks = 'Status updated by admin from dashboard';
                mysqli_stmt_bind_param($history, 'iisss', $complaintId, $adminId, $oldStatus, $status, $remarks);
                if (!mysqli_stmt_execute($history)) throw new RuntimeException('Unable to save complaint history.');
                mysqli_stmt_close($history);
            }
            mysqli_commit($db);
            if ($oldStatus !== $status) {
                createNotification($db, (int)$current['user_id'], 'Complaint status updated', 'Your complaint ' . $current['reference_number'] . ' is now ' . $status . '.', 'Complaint Update');
            }
            $complaintMessage = 'Complaint status updated successfully.';
        } catch (Throwable $error) {
            mysqli_rollback($db);
            error_log('Dashboard complaint status update failed: ' . $error->getMessage());
            $complaintMessage = 'Unable to update the complaint status. Please try again.';
        }
    } else {
        $complaintMessage = 'Invalid complaint status selection.';
    }
}

$adminName = $_SESSION['full_name'] ?? 'Administrator';
$initials = '';
foreach (preg_split('/\s+/', trim($adminName)) as $part) {
    if ($part !== '') $initials .= strtoupper(substr($part, 0, 1));
}
$initials = substr($initials ?: 'AD', 0, 2);

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
function countValue(mysqli $db, string $sql): int {
    $result = mysqli_query($db, $sql);
    if (!$result) return 0;
    $row = mysqli_fetch_row($result);
    return (int)($row[0] ?? 0);
}

$totalComplaints = countValue($db, "SELECT COUNT(*) FROM complaints");
$pendingComplaints = countValue($db, "SELECT COUNT(*) FROM complaints WHERE status = 'Pending'");
$openComplaints = countValue($db, "SELECT COUNT(*) FROM complaints WHERE status NOT IN ('Resolved','Rejected')");
$activeComplaints = countValue($db, "SELECT COUNT(*) FROM complaints WHERE status IN ('Under Review','In Progress')");
$resolvedComplaints = countValue($db, "SELECT COUNT(*) FROM complaints WHERE status = 'Resolved'");
$totalStudents = countValue($db, "SELECT COUNT(*) FROM users WHERE role = 'student'");
$newFeedback = countValue($db, "SELECT COUNT(*) FROM feedback WHERE status = 'New'");
$resolutionRate = $totalComplaints > 0 ? round(($resolvedComplaints / $totalComplaints) * 100) : 0;

$recentComplaints = [];
$sql = "SELECT c.id, c.reference_number, c.subject, c.category, c.description, c.status, c.submitted_at,
               c.is_anonymous, u.full_name, u.username, d.department_name
        FROM complaints c
        LEFT JOIN users u ON u.id = c.user_id
        LEFT JOIN departments d ON d.id = c.department_id
        ORDER BY c.submitted_at DESC LIMIT 7";
$result = mysqli_query($db, $sql);
if ($result) {
    while ($row = mysqli_fetch_assoc($result)) $recentComplaints[] = $row;
}

$recentFeedback = [];
$sql = "SELECT f.id, f.subject, f.message, f.rating, f.status, f.submitted_at, f.is_anonymous, u.full_name
        FROM feedback f
        LEFT JOIN users u ON u.id = f.user_id
        ORDER BY f.submitted_at DESC LIMIT 4";
$result = mysqli_query($db, $sql);
if ($result) {
    while ($row = mysqli_fetch_assoc($result)) $recentFeedback[] = $row;
}

$monthly = [];
$sql = "SELECT DATE_FORMAT(submitted_at, '%b') AS month_label,
               DATE_FORMAT(submitted_at, '%Y-%m') AS month_key,
               COUNT(*) AS total
        FROM complaints
        WHERE submitted_at >= DATE_SUB(CURDATE(), INTERVAL 5 MONTH)
        GROUP BY month_key, month_label
        ORDER BY month_key";
$result = mysqli_query($db, $sql);
if ($result) {
    while ($row = mysqli_fetch_assoc($result)) $monthly[] = $row;
}
$maxMonthly = 1;
foreach ($monthly as $m) $maxMonthly = max($maxMonthly, (int)$m['total']);

function statusClass($status) {
    switch ($status) {
        case 'Pending': return 'pending';
        case 'Under Review': return 'review';
        case 'In Progress': return 'progress';
        case 'Resolved': return 'resolved';
        case 'Rejected': return 'rejected';
        default: return 'neutral';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard | Complaint and Feedback System</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="admin.css">
    <style>
        .logout-link {width:100%;border:0;font-family:inherit;cursor:pointer;text-align:left}
        .complaint-status-form {display:flex;align-items:center;gap:8px}
        .complaint-status-select {height:42px;border:1px solid #dce4ec;border-radius:7px;background:#fff;color:#526983;font:600 13px 'DM Sans',sans-serif;padding:0 8px}
        .complaint-status-button {height:42px;border:0;border-radius:7px;background:#173b60;color:#fff;font:700 13px 'DM Sans',sans-serif;padding:0 10px;cursor:pointer}
        .complaint-message {margin-bottom:14px;padding:11px 14px;border-radius:8px;background:#edf7f1;color:#287a59;font-size:12px;font-weight:600}
        .complaint-detail-button {border:0;background:transparent;padding:0;text-align:left;font:700 12px 'DM Sans',sans-serif;color:#254d75;cursor:pointer}
        .complaint-detail-button:hover {text-decoration:underline}
        .complaint-row {cursor:pointer}
        .complaint-row:hover {background:#f8fafc}
        .complaint-row .complaint-status-form {cursor:default}
        .complaint-detail-modal-backdrop {position:fixed;inset:0;background:rgba(8,24,43,.58);display:none;align-items:center;justify-content:center;padding:20px;z-index:1000}
        .complaint-detail-modal-backdrop.show {display:flex}
        .complaint-detail-modal {width:min(920px,100%);max-height:90vh;overflow:auto;background:#fff;border-radius:16px;box-shadow:0 24px 70px rgba(8,24,43,.28);padding:26px;color:#18324f}
        .complaint-detail-head {display:flex;justify-content:space-between;align-items:flex-start;gap:20px;border-bottom:1px solid #edf0f4;padding-bottom:18px;margin-bottom:18px}
        .complaint-detail-head h2 {font:800 19px Manrope,sans-serif;margin:0 0 5px}
        .complaint-detail-head p {font-size:11px;color:#8493a5;margin:0}
        .complaint-detail-close {width:34px;height:34px;border:1px solid #dce4ec;border-radius:8px;background:#fff;color:#526983;font-size:18px;cursor:pointer}
        .complaint-detail-grid {display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px;margin-bottom:18px}
        .complaint-detail-item {background:#f8fafc;border-radius:9px;padding:12px 14px}
        .complaint-detail-item span {display:block;font-size:11px;color:#435a73;font-weight:800;text-transform:uppercase;letter-spacing:.7px;margin-bottom:6px}
        .complaint-detail-item strong {font-size:12px;color:#2a425d}
        .complaint-description {border-radius:9px;background:#f8fafc;padding:14px}
        .complaint-description span {display:block;font-size:11px;color:#435a73;font-weight:800;text-transform:uppercase;letter-spacing:.7px;margin-bottom:8px}
        .complaint-description p {font-size:17px;line-height:1.85;margin:0;white-space:pre-wrap;overflow-wrap:anywhere}
        @media(max-width:650px){.complaint-detail-grid{grid-template-columns:1fr}.complaint-detail-modal{padding:20px}}
        .logout-modal-backdrop {position:fixed;inset:0;background:rgba(8,24,43,.58);display:none;align-items:center;justify-content:center;padding:20px;z-index:1000}
        .logout-modal-backdrop.show {display:flex}
        .logout-modal {width:min(420px,100%);background:#fff;border-radius:16px;box-shadow:0 24px 70px rgba(8,24,43,.28);padding:26px;color:#18324f}
        .logout-modal-icon {width:44px;height:44px;border-radius:12px;background:#fff1f1;color:#b43b3b;display:grid;place-items:center;font-size:22px;margin-bottom:18px}
        .logout-modal h2 {font-family:'Manrope',sans-serif;font-size:18px;margin:0 0 9px}
        .logout-modal p {font-size:13px;color:#71839a;line-height:1.6;margin:0 0 22px}
        .logout-modal-actions {display:flex;justify-content:flex-end;gap:10px}
        .logout-modal-button {height:40px;padding:0 18px;border-radius:8px;border:0;background:#173b60;color:#fff;font:700 12px 'DM Sans',sans-serif;text-decoration:none;display:inline-flex;align-items:center;justify-content:center;cursor:pointer}
        .logout-modal-button.secondary {background:#fff;border:1px solid #dce4ec;color:#526983}
    </style>
</head>
<body class="admin-page">
<div class="admin-shell">
    <div class="sidebar-overlay" id="sidebarOverlay"></div>
    <aside class="admin-sidebar" id="adminSidebar">
        <a class="brand" href="dashboard.php">
            <img src="../user/img/logo.jpg" alt="ZPPSU logo">
            <span><strong>COMPLAINT AND FEEDBACK</strong><small>Your complaints and feedback are heard.</small></span>
        </a>

        <div class="nav-caption">WORKSPACE</div>
        <nav class="side-nav" aria-label="Admin navigation">
            <a class="nav-link active" href="dashboard.php"><span class="nav-icon">▦</span><span>Overview</span></a>
            <a class="nav-link" href="complaints.php"><span class="nav-icon">▤</span><span>Complaints &amp; Inquiries</span><span class="nav-count"><?php echo $openComplaints; ?></span></a>
            <a class="nav-link" href="feedback.php"><span class="nav-icon">✳</span><span>Feedback</span></a>
            <a class="nav-link" href="analytics.php"><span class="nav-icon">▥</span><span>Analytics</span></a>
            <a class="nav-link" href="activity.php"><span class="nav-icon">◷</span><span>Recent Activity</span></a>
        </nav>

        <div class="nav-caption nav-caption-spaced">SYSTEM</div>
        <nav class="side-nav">
            <a class="nav-link" href="people.php"><span class="nav-icon">♙</span><span>User Management</span></a>
            <a class="nav-link" href="departments.php"><span class="nav-icon">▦</span><span>Departments</span></a>
            <a class="nav-link" href="categories.php"><span class="nav-icon">▧</span><span>Complaint Categories</span></a>
            <a class="nav-link" href="programs.php"><span class="nav-icon">▤</span><span>Academic Programs</span></a>
            <a class="nav-link" href="settings.php"><span class="nav-icon">⚙</span><span>Settings</span></a>
        </nav>

        <div class="sidebar-bottom">
            <div class="support-card">
                <div class="support-mark">?</div>
                <strong>Need assistance?</strong>
                <p>Manage university concerns in one organized workspace.</p>
            </div>
        </div>
    </aside>

    <main class="admin-main" id="overview">
        <header class="topbar">
            <div class="topbar-left">
                <button class="mobile-menu" id="mobileMenu" aria-label="Open navigation" aria-expanded="false">☰</button>
                <div><span class="top-eyebrow">ADMINISTRATION</span><strong>Overview</strong></div>
            </div>
            <div class="topbar-right">
                <div class="top-date"><span class="date-dot"></span><?php echo date('l, F j, Y'); ?></div>
                <button class="notification-button" type="button" title="Notifications" aria-label="Notifications">♧</button>
                <div class="profile">
                    <div class="avatar"><?php echo h($initials); ?></div>
                    <div class="profile-copy"><strong><?php echo h($adminName); ?></strong><span>System Administrator</span></div>
                </div>
            </div>
        </header>

        <div class="page-content">
            <section class="welcome-row">
                <div>
                    <div class="eyebrow">COMPLAINT AND FEEDBACK SYSTEM</div>
                    <h1>Good day, <?php echo h(explode(' ', trim($adminName))[0]); ?> <span class="wave">✦</span></h1>
                    <p>Here's what's happening with complaints and feedback across the university.</p>
                </div>
                <a class="outline-button" href="#complaints"><span>＋</span> Review complaints</a>
            </section>

            <section class="stats-grid" aria-label="System summary">
                <article class="stat-card">
                    <div class="stat-top"><span>Total complaints</span><span class="stat-icon blue">▤</span></div>
                    <div class="stat-value"><?php echo number_format($totalComplaints); ?></div>
                    <div class="stat-foot"><span class="tiny-dot blue-dot"></span> All submitted concerns</div>
                </article>
                <article class="stat-card">
                    <div class="stat-top"><span>Pending review</span><span class="stat-icon amber">◷</span></div>
                    <div class="stat-value"><?php echo number_format($pendingComplaints); ?></div>
                    <div class="stat-foot"><span class="tiny-dot amber-dot"></span> Awaiting initial action</div>
                </article>
                <article class="stat-card">
                    <div class="stat-top"><span>In progress</span><span class="stat-icon violet">↗</span></div>
                    <div class="stat-value"><?php echo number_format($activeComplaints); ?></div>
                    <div class="stat-foot"><span class="tiny-dot violet-dot"></span> Under review or in progress</div>
                </article>
                <article class="stat-card">
                    <div class="stat-top"><span>Resolved</span><span class="stat-icon green">✓</span></div>
                    <div class="stat-value"><?php echo number_format($resolvedComplaints); ?></div>
                    <div class="stat-foot"><span class="tiny-dot green-dot"></span> <?php echo $resolutionRate; ?>% resolution rate</div>
                </article>
            </section>

            <section class="content-grid" id="analytics">
                <article class="panel chart-panel">
                    <div class="panel-heading">
                        <div><h2>Complaint activity</h2><p>Submissions over the last six months</p></div>
                        <span class="panel-tag">Monthly</span>
                    </div>
                    <div class="chart-area">
                        <div class="y-labels"><span><?php echo $maxMonthly; ?></span><span><?php echo (int)ceil($maxMonthly*.66); ?></span><span><?php echo (int)ceil($maxMonthly*.33); ?></span><span>0</span></div>
                        <div class="bar-chart">
                            <?php if (!$monthly): ?>
                                <div class="empty-chart">No complaint activity to display yet.</div>
                            <?php else: foreach ($monthly as $m): $height = max(5, (int)round(((int)$m['total'] / $maxMonthly) * 100)); ?>
                                <div class="bar-column" title="<?php echo h($m['month_label']); ?>: <?php echo (int)$m['total']; ?> complaints">
                                    <span class="bar-number"><?php echo (int)$m['total']; ?></span>
                                    <div class="bar-track"><div class="bar-fill" style="height:<?php echo $height; ?>%"></div></div>
                                    <span class="bar-month"><?php echo h($m['month_label']); ?></span>
                                </div>
                            <?php endforeach; endif; ?>
                        </div>
                    </div>
                    <div class="chart-legend"><span><i></i> Submitted complaints</span><span class="chart-note">Based on recorded submissions</span></div>
                </article>

                <article class="panel status-panel">
                    <div class="panel-heading"><div><h2>Resolution snapshot</h2><p>Current complaint status breakdown</p></div></div>
                    <div class="resolution-number"><?php echo $resolutionRate; ?><small>%</small></div>
                    <p class="resolution-caption">of all complaints are resolved</p>
                    <?php
                    $statusRows = [
                        ['Pending', $pendingComplaints, 'pending'],
                        ['Under review', countValue($db, "SELECT COUNT(*) FROM complaints WHERE status='Under Review'"), 'review'],
                        ['In progress', countValue($db, "SELECT COUNT(*) FROM complaints WHERE status='In Progress'"), 'progress'],
                        ['Resolved', $resolvedComplaints, 'resolved'],
                        ['Rejected', countValue($db, "SELECT COUNT(*) FROM complaints WHERE status='Rejected'"), 'rejected']
                    ];
                    foreach ($statusRows as $s):
                        $pct = $totalComplaints ? round(($s[1] / $totalComplaints) * 100) : 0;
                    ?>
                    <div class="status-line">
                        <div class="status-line-top"><span><i class="status-dot <?php echo $s[2]; ?>"></i><?php echo h($s[0]); ?></span><strong><?php echo $s[1]; ?></strong></div>
                        <div class="status-track"><span class="<?php echo $s[2]; ?>" style="width:<?php echo $pct; ?>%"></span></div>
                    </div>
                    <?php endforeach; ?>
                </article>
            </section>

            <section class="panel table-panel" id="complaints">
                <div class="panel-heading table-heading">
                    <div><h2>Recent complaints</h2><p>Latest concerns submitted by students</p></div>
                    <span class="record-count"><?php echo count($recentComplaints); ?> recent records</span>
                </div>
                <?php if ($recentComplaints): ?>
                <?php if ($complaintMessage): ?><div class="complaint-message"><?php echo h($complaintMessage); ?></div><?php endif; ?>
                <div class="table-scroll">
                    <table>
                        <thead><tr><th>REFERENCE</th><th>COMPLAINT</th><th>SUBMITTED BY</th><th>DEPARTMENT</th><th>DATE</th><th>STATUS</th></tr></thead>
                        <tbody>
                        <?php foreach ($recentComplaints as $c): ?>
                            <tr class="complaint-row"
                                data-reference="<?php echo h($c['reference_number']); ?>"
                                data-subject="<?php echo h($c['subject']); ?>"
                                data-category="<?php echo h($c['category']); ?>"
                                data-submitted-by="<?php echo !empty($c['is_anonymous']) ? 'Anonymous' : h($c['full_name'] ?? 'Unknown user'); ?>"
                                data-username="<?php echo h($c['username'] ?? ''); ?>"
                                data-department="<?php echo h($c['department_name'] ?: 'Unassigned'); ?>"
                                data-date="<?php echo h(date('M j, Y, g:i A', strtotime($c['submitted_at']))); ?>"
                                data-status="<?php echo h($c['status']); ?>"
                                data-description="<?php echo h($c['description'] ?? 'No description provided.'); ?>">
                                <td><span class="reference"><?php echo h($c['reference_number']); ?></span></td>
                                <td><button type="button" class="complaint-title complaint-detail-button"><?php echo h($c['subject']); ?></button><div class="muted-cell"><?php echo h($c['category']); ?></div></td>
                                <td><?php echo !empty($c['is_anonymous']) ? '<span class="muted-cell">Anonymous</span>' : h($c['full_name'] ?? 'Unknown user'); ?></td>
                                <td><?php echo h($c['department_name'] ?: 'Unassigned'); ?></td>
                                <td><?php echo date('M j, Y', strtotime($c['submitted_at'])); ?></td>
                                <td>
                                    <form class="complaint-status-form" method="post"><?php echo csrf_field(); ?>
                                        <input type="hidden" name="complaint_id" value="<?php echo (int)$c['id']; ?>">
                                        <select class="complaint-status-select" name="status" aria-label="Complaint status">
                                            <?php foreach (['Pending', 'Under Review', 'In Progress', 'Resolved', 'Rejected'] as $statusOption): ?>
                                            <option value="<?php echo h($statusOption); ?>" <?php echo $c['status'] === $statusOption ? 'selected' : ''; ?>><?php echo h($statusOption); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button class="complaint-status-button" type="submit" name="update_complaint_status">Update status</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                    <div class="empty-state"><span>▤</span><strong>No complaints yet</strong><p>New student submissions will appear here.</p></div>
                <?php endif; ?>
            </section>

            <section class="bottom-grid">
                <article class="panel feedback-panel" id="feedback">
                    <div class="panel-heading"><div><h2>Recent feedback</h2><p>Latest student feedback submissions</p></div><span class="small-counter"><?php echo $newFeedback; ?> new</span></div>
                    <?php if ($recentFeedback): foreach ($recentFeedback as $f): ?>
                    <div class="feedback-item">
                        <?php $feedbackAuthor = !empty($f['is_anonymous']) ? 'Anonymous' : ($f['full_name'] ?: 'Student'); ?>
                        <div class="feedback-avatar"><?php echo h(strtoupper(substr($feedbackAuthor, 0, 1))); ?></div>
                        <div class="feedback-copy"><strong><?php echo h($f['subject'] ?: 'General feedback'); ?></strong><p><?php echo h(mb_strimwidth($f['message'], 0, 100, '…')); ?></p><span><?php echo h($feedbackAuthor); ?> · <?php echo date('M j, Y', strtotime($f['submitted_at'])); ?></span></div>
                        <div class="rating"><?php echo $f['rating'] ? str_repeat('★', (int)$f['rating']) : '—'; ?></div>
                    </div>
                    <?php endforeach; else: ?>
                    <div class="empty-inline">No feedback submissions yet.</div>
                    <?php endif; ?>
                </article>

                <article class="panel people-panel" id="people">
                    <div class="panel-heading"><div><h2>System overview</h2><p>Registered users and incoming feedback</p></div><span class="system-icon">⌘</span></div>
                    <div class="overview-row"><span><i class="overview-icon people">♙</i>Registered students</span><strong><?php echo number_format($totalStudents); ?></strong></div>
                    <div class="overview-row"><span><i class="overview-icon feedback">✳</i>New feedback</span><strong><?php echo number_format($newFeedback); ?></strong></div>
                    <div class="overview-row"><span><i class="overview-icon dept">▦</i>Departments</span><strong><?php echo countValue($db, "SELECT COUNT(*) FROM departments"); ?></strong></div>
                    <div class="overview-foot">Figures update from your existing database when this page is refreshed.</div>
                </article>
            </section>

            <footer class="page-footer"><span>© <?php echo date('Y'); ?> Complaint and Feedback System</span><span>Your complaints and feedback are heard.</span></footer>
        </div>
    </main>
</div>
<div class="complaint-detail-modal-backdrop" id="complaintDetailModal" role="dialog" aria-modal="true" aria-labelledby="complaintDetailTitle">
    <div class="complaint-detail-modal">
        <div class="complaint-detail-head">
            <div><h2 id="complaintDetailTitle">Complaint details</h2><p id="complaintDetailReference"></p></div>
        <div class="complaint-detail-actions"><button class="complaint-print-button" type="button" onclick="document.body.classList.add('print-complaint'); window.print()">Print complaint</button><button class="complaint-detail-close" type="button" aria-label="Close complaint details">×</button></div>
        </div>
        <div class="complaint-detail-grid">
            <div class="complaint-detail-item"><span>Submitted by</span><strong id="complaintDetailSubmitter"></strong></div>
            <div class="complaint-detail-item"><span>Username</span><strong id="complaintDetailUsername"></strong></div>
            <div class="complaint-detail-item"><span>Category</span><strong id="complaintDetailCategory"></strong></div>
            <div class="complaint-detail-item"><span>Department</span><strong id="complaintDetailDepartment"></strong></div>
            <div class="complaint-detail-item"><span>Submitted</span><strong id="complaintDetailDate"></strong></div>
            <div class="complaint-detail-item"><span>Status</span><strong id="complaintDetailStatus"></strong></div>
        </div>
        <div class="complaint-description"><span>Description</span><p id="complaintDetailDescription"></p></div>
    </div>
</div>
<div class="logout-modal-backdrop" id="logoutModal" role="dialog" aria-modal="true" aria-labelledby="logoutModalTitle">
    <div class="logout-modal">
        <div class="logout-modal-icon">↪</div>
        <h2 id="logoutModalTitle">Log out of your account?</h2>
        <p>Choose whether to end your current admin session or stay signed in.</p>
        <div class="logout-modal-actions">
            <button class="logout-modal-button secondary" type="button" data-close-logout>Cancel</button>
            <a class="logout-modal-button" href="../logout.php">Log out</a>
        </div>
    </div>
</div>
<script src="admin.js"></script>
<script src="../notifications.js"></script>
</body>
</html>
