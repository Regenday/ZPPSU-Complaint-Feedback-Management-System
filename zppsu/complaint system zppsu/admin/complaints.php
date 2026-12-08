<?php
session_start();
require_once '../db.php';
require_once '../auth.php';
require_once '../complaint_category_helper.php';
require_once '../complaint_assignment_helper.php';
require_once '../department_helper.php';
require_once '../notification_helper.php';
require_login('admin');

$complaintMessage = '';
$complaintMessageType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf();
}

$forwardingMode = getComplaintForwardingMode($db);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['forward_complaint'])) {
    $id = filter_input(INPUT_POST, 'complaint_id', FILTER_VALIDATE_INT);
    $departmentId = filter_input(INPUT_POST, 'department_id', FILTER_VALIDATE_INT);
    if (!$id || !$departmentId) {
        $complaintMessage = 'Choose a valid complaint and department to forward.';
        $complaintMessageType = 'error';
    } else {
        mysqli_begin_transaction($db);
        try {
            $department = mysqli_prepare($db, 'SELECT department_name FROM departments WHERE id = ? LIMIT 1');
            if (!$department) throw new RuntimeException('Unable to verify the selected department.');
            mysqli_stmt_bind_param($department, 'i', $departmentId);
            mysqli_stmt_execute($department);
            $departmentRow = mysqli_fetch_assoc(mysqli_stmt_get_result($department));
            mysqli_stmt_close($department);
            if (!$departmentRow) throw new RuntimeException('The selected department no longer exists.');

            $complaint = mysqli_prepare(
                $db,
                "SELECT user_id, reference_number FROM complaints
                 WHERE id = ? AND status = 'Pending' LIMIT 1 FOR UPDATE"
            );
            if (!$complaint) throw new RuntimeException('Unable to verify the complaint.');
            mysqli_stmt_bind_param($complaint, 'i', $id);
            mysqli_stmt_execute($complaint);
            $complaintRow = mysqli_fetch_assoc(mysqli_stmt_get_result($complaint));
            mysqli_stmt_close($complaint);
            if (!$complaintRow) throw new RuntimeException('This complaint has already been forwarded or no longer exists.');

            $update = mysqli_prepare(
                $db,
                "UPDATE complaints SET department_id = ?, status = 'Under Review'
                 WHERE id = ? AND status = 'Pending'"
            );
            if (!$update) throw new RuntimeException('Unable to prepare complaint forwarding.');
            mysqli_stmt_bind_param($update, 'ii', $departmentId, $id);
            if (!mysqli_stmt_execute($update) || mysqli_stmt_affected_rows($update) !== 1) {
                throw new RuntimeException('Unable to forward this complaint.');
            }
            mysqli_stmt_close($update);

            $history = mysqli_prepare(
                $db,
                "INSERT INTO complaint_updates
                 (complaint_id, user_id, old_status, new_status, remarks)
                 VALUES (?, ?, 'Pending', 'Under Review', 'Forwarded to department by admin')"
            );
            if (!$history) throw new RuntimeException('Unable to prepare complaint forwarding history.');
            mysqli_stmt_bind_param($history, 'ii', $id, $_SESSION['user_id']);
            if (!mysqli_stmt_execute($history)) throw new RuntimeException('Unable to record complaint forwarding.');
            mysqli_stmt_close($history);

            mysqli_commit($db);
            notifyRole(
                $db,
                'department',
                'Complaint assigned',
                'Complaint ' . $complaintRow['reference_number'] . ' was forwarded to your department and requires review.',
                'Forwarded Complaint',
                $departmentId
            );
            $complaintMessage = 'Complaint forwarded to ' . $departmentRow['department_name'] . '.';
        } catch (Throwable $error) {
            mysqli_rollback($db);
            $complaintMessage = $error->getMessage();
            $complaintMessageType = 'error';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_complaint_status'])) {
    $id = (int)($_POST['complaint_id'] ?? 0);
    $status = $_POST['status'] ?? '';
    $allowed = ['Under Review', 'In Progress', 'Resolved', 'Rejected'];
    if ($id > 0 && in_array($status, $allowed, true)) {
        $find = mysqli_prepare($db, 'SELECT status FROM complaints WHERE id = ? LIMIT 1');
        mysqli_stmt_bind_param($find, 'i', $id);
        mysqli_stmt_execute($find);
        $current = mysqli_fetch_assoc(mysqli_stmt_get_result($find));
        mysqli_stmt_close($find);
        $oldStatus = $current['status'] ?? '';
        if ($oldStatus === 'Pending') {
            $complaintMessage = 'Forward the complaint to a department before updating its status.';
            $complaintMessageType = 'error';
        } else {
            $statement = mysqli_prepare($db, "UPDATE complaints SET status = ? WHERE id = ?");
            mysqli_stmt_bind_param($statement, "si", $status, $id);
            if (!mysqli_stmt_execute($statement)) {
                $complaintMessage = 'Unable to update the complaint status.';
                $complaintMessageType = 'error';
            } else {
                if ($oldStatus !== $status) {
                    $history = mysqli_prepare($db, "INSERT INTO complaint_updates (complaint_id, user_id, old_status, new_status, remarks) VALUES (?, ?, ?, ?, 'Status updated by admin')");
                    mysqli_stmt_bind_param($history, "iiss", $id, $_SESSION['user_id'], $oldStatus, $status);
                    mysqli_stmt_execute($history);
                    mysqli_stmt_close($history);
                }
                $complaintMessage = 'Complaint status updated successfully.';
            }
            mysqli_stmt_close($statement);
        }
    }
}

if ($forwardingMode === 'automatic') {
    autoAssignPendingComplaints($db, (int)$_SESSION['user_id']);
}

$totalComplaints = (int)mysqli_fetch_row(mysqli_query($db, "SELECT COUNT(*) FROM complaints"))[0];
$openComplaints = (int)mysqli_fetch_row(mysqli_query($db, "SELECT COUNT(*) FROM complaints WHERE status NOT IN ('Resolved','Rejected')"))[0];
$pendingComplaints = (int)mysqli_fetch_row(mysqli_query($db, "SELECT COUNT(*) FROM complaints WHERE status='Pending'"))[0];
$inProgressComplaints = (int)mysqli_fetch_row(mysqli_query($db, "SELECT COUNT(*) FROM complaints WHERE status IN ('Under Review','In Progress')"))[0];
$resolvedComplaints = (int)mysqli_fetch_row(mysqli_query($db, "SELECT COUNT(*) FROM complaints WHERE status='Resolved'"))[0];
$complaints = [];
$result = mysqli_query($db, "SELECT c.*, u.full_name, u.username, d.department_name
    FROM complaints c
    LEFT JOIN users u ON u.id = c.user_id
    LEFT JOIN departments d ON d.id = c.department_id
    ORDER BY c.submitted_at DESC");
while ($row = mysqli_fetch_assoc($result)) $complaints[] = $row;
$departments = getDepartmentOptions($db);
$categoryRows = getComplaintCategories($db);
$categories = array_map(function ($category) {
    return $category['category_name'];
}, $categoryRows);
$categories = array_values(array_unique(array_merge($categories, array_filter(array_map(function ($complaint) {
    return trim((string)($complaint['category'] ?? ''));
}, $complaints)))));
sort($categories);
$adminName = $_SESSION['full_name'] ?? 'Administrator';
function h($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Complaints | Admin</title>
    <link rel="stylesheet" href="admin.css">
    <style>
        .logout-link{width:100%;border:0;font-family:inherit;cursor:pointer;text-align:left}
        .admin-actions{padding:28px 36px}.admin-actions h1{font-size:25px;margin:0}.admin-actions>p{color:#8493a5;font-size:12px}
        .status-form{display:flex;gap:8px}.status-form select,.status-form button{height:42px;border-radius:7px;font-size:13px}

        .status-form select{border:1px solid #dce4ec;padding:0 8px}.status-form button{border:0;background:#173b60;color:#fff;padding:0 10px;cursor:pointer}
        .complaint-action-message{margin-top:10px;padding:9px 12px;border-radius:7px;font-size:12px;font-weight:700}
        .complaint-action-message.success{background:#edf7f1;color:#287a59}.complaint-action-message.error{background:#fff0ef;color:#a63e3e}
        .forward-complaint-form select{min-width:145px}.forward-complaint-form button{background:#287a59}
        .complaint-row{cursor:pointer}.complaint-row:hover{background:#f8fafc}.status-form{cursor:default}
        .complaint-detail-modal-backdrop{position:fixed;inset:0;background:rgba(8,24,43,.58);display:none;align-items:center;justify-content:center;padding:20px;z-index:1000}.complaint-detail-modal-backdrop.show{display:flex}
        .complaint-detail-modal{width:min(920px,100%);max-height:90vh;overflow:auto;background:#fff;border-radius:16px;box-shadow:0 24px 70px rgba(8,24,43,.28);padding:26px;color:#18324f}
        .complaint-detail-head{display:flex;justify-content:space-between;gap:20px;border-bottom:1px solid #edf0f4;padding-bottom:18px;margin-bottom:18px}.complaint-detail-head h2{margin:0 0 5px}.complaint-detail-close{width:42px;height:42px;border:1px solid #dce4ec;border-radius:8px;background:#fff;cursor:pointer}
        .complaint-detail-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px;margin-bottom:18px}.complaint-detail-item,.complaint-description{background:#f8fafc;border-radius:9px;padding:14px}.complaint-detail-item span,.complaint-description span{display:block;font-size:11px;color:#435a73;font-weight:800;text-transform:uppercase;margin-bottom:7px}.complaint-description p{margin:0;font-size:17px;line-height:1.85;white-space:pre-wrap;overflow-wrap:anywhere}
        .complaint-attachments{background:#f8fafc;border-radius:9px;padding:14px;margin-top:14px}.complaint-attachments span{display:block;font-size:8px;color:#8798aa;font-weight:800;text-transform:uppercase;margin-bottom:9px}.complaint-attachment-list{display:flex;flex-wrap:wrap;gap:8px}.complaint-attachment-list a{color:#173b60;text-decoration:none;background:#fff;border:1px solid #dce4ec;border-radius:7px;padding:8px 10px;font-size:11px;font-weight:700}
        .complaint-toolbar{display:grid;grid-template-columns:minmax(220px,1.6fr) repeat(5,minmax(115px,.75fr));align-items:center;gap:8px;padding:16px 20px;border-bottom:1px solid #edf0f4;overflow-x:auto}
        .complaint-toolbar input,.complaint-toolbar select{height:38px;border:1px solid #dce4ec;border-radius:8px;background:#fff;color:#526983;font:500 11px 'DM Sans',sans-serif;padding:0 12px}
        .complaint-toolbar input{width:100%;min-width:0}
        .complaint-toolbar select{width:100%;min-width:0}
        @media(max-width:900px){.complaint-toolbar{grid-template-columns:220px repeat(5,115px);min-width:max-content}}
        .complaint-no-results{display:none;text-align:center;padding:24px;color:#8493a5;font-size:12px}
        .admin-pagination{display:flex;justify-content:center;align-items:center;gap:5px;padding:16px;border-top:1px solid #edf0f4}.admin-pagination button{min-width:32px;height:32px;border:1px solid #dce4ec;border-radius:7px;background:#fff;color:#526983;font-size:11px;font-weight:700;cursor:pointer}.admin-pagination button.active{background:#173b60;border-color:#173b60;color:#fff}
        .complaint-toast{position:fixed;right:24px;bottom:24px;z-index:1100;padding:14px 18px;border-radius:10px;background:#287a59;color:#fff;font-size:12px;font-weight:700;box-shadow:0 12px 30px rgba(22,43,69,.18);opacity:0;transform:translateY(12px);pointer-events:none;transition:.25s}.complaint-toast.error{background:#a93226}
        .complaint-toast.show{opacity:1;transform:translateY(0)}
        .manage-options-button{height:40px;border:0;border-radius:8px;background:#173b60;color:#fff;padding:0 15px;font-size:11px;font-weight:700;cursor:pointer;display:inline-flex;align-items:center;text-decoration:none}
        .admin-actions{display:flex;justify-content:space-between;align-items:center;gap:16px}
        @media(max-width:700px){.admin-actions{padding-left:18px;padding-right:18px;align-items:flex-start;flex-direction:column}}
        .admin-conversation{margin-top:18px;background:#f8fafc;border-radius:9px;padding:14px}.admin-conversation>span{display:block;font-size:8px;color:#8798aa;font-weight:800;text-transform:uppercase;margin-bottom:10px}
        .admin-message-list{max-height:240px;overflow-y:auto;display:flex;flex-direction:column;gap:8px;margin-bottom:10px}.admin-chat-message{max-width:82%;padding:9px 11px;border-radius:10px;background:#eef2f7}.admin-chat-message.admin{align-self:flex-end;background:#173b60;color:#fff}.admin-chat-message strong,.admin-chat-message small{font-size:9px}.admin-chat-message p{margin:5px 0;font-size:12px;line-height:1.5;white-space:pre-wrap}.admin-message-form{display:flex;gap:8px}.admin-message-form textarea{flex:1;min-height:70px;resize:vertical;border:1px solid #dce4ec;border-radius:8px;padding:10px;font:inherit}.admin-message-form button{align-self:flex-end;height:36px;border:0;border-radius:8px;background:#287a59;color:#fff;padding:0 14px;font-size:11px;font-weight:700;cursor:pointer}
    </style>
</head>
<body class="admin-page"><div class="admin-shell">
<aside class="admin-sidebar" id="adminSidebar">
    <a class="brand" href="dashboard.php"><img src="../user/img/logo.jpg" alt="ZPPSU logo"><span><strong>COMPLAINT AND FEEDBACK</strong><small>Your complaints and feedback are heard.</small></span></a>
    <div class="nav-caption">WORKSPACE</div>
    <nav class="side-nav">
        <a class="nav-link" href="dashboard.php"><span class="nav-icon">▦</span>Overview</a>
        <a class="nav-link active" href="complaints.php"><span class="nav-icon">▤</span>Complaints &amp; Inquiries <span class="nav-count"><?php echo $openComplaints; ?></span></a>
        <a class="nav-link" href="feedback.php"><span class="nav-icon">✳</span>Feedback</a>
        <a class="nav-link" href="analytics.php"><span class="nav-icon">▥</span>Analytics</a>
        <a class="nav-link" href="activity.php"><span class="nav-icon">◷</span>Recent Activity</a>
    </nav>
    <div class="nav-caption nav-caption-spaced">SYSTEM</div>
    <nav class="side-nav">
        <a class="nav-link" href="people.php"><span class="nav-icon">♙</span>User Management</a>
        <a class="nav-link" href="departments.php"><span class="nav-icon">▦</span>Departments</a>
        <a class="nav-link" href="categories.php"><span class="nav-icon">▧</span>Complaint Categories</a>
        <a class="nav-link" href="programs.php"><span class="nav-icon">▤</span>Academic Programs</a>
        <a class="nav-link" href="settings.php"><span class="nav-icon">⚙</span>Settings</a>
    </nav>
</aside>
<main class="admin-main">
<header class="topbar"><div class="topbar-left"><button class="mobile-menu" id="mobileMenu">☰</button><div><span class="top-eyebrow">ADMINISTRATION</span><strong>Complaints</strong></div></div></header>
<div class="admin-actions">
    <div><h1>Complaints</h1><p>Review and update student complaints.</p>
        <?php if ($complaintMessage !== ''): ?><div class="complaint-action-message <?php echo h($complaintMessageType); ?>" role="status"><?php echo h($complaintMessage); ?></div><?php endif; ?>
    </div>
    <div><a class="manage-options-button" href="categories.php">Manage categories</a> <a class="manage-options-button" href="departments.php">Manage departments</a></div>
</div>
<section class="stats-grid" style="margin:0 36px 18px">
    <article class="stat-card">
        <div class="stat-top"><span>Total complaints</span><span class="stat-icon blue">▤</span></div>
        <div class="stat-value"><?php echo number_format($totalComplaints); ?></div>
        <div class="stat-foot"><span class="tiny-dot blue-dot"></span>All submitted concerns</div>
    </article>
    <article class="stat-card">
        <div class="stat-top"><span>Pending review</span><span class="stat-icon amber">◷</span></div>
        <div class="stat-value"><?php echo number_format($pendingComplaints); ?></div>
        <div class="stat-foot"><span class="tiny-dot amber-dot"></span>Awaiting initial action</div>
    </article>
    <article class="stat-card">
        <div class="stat-top"><span>In progress</span><span class="stat-icon violet">↗</span></div>
        <div class="stat-value"><?php echo number_format($inProgressComplaints); ?></div>
        <div class="stat-foot"><span class="tiny-dot violet-dot"></span>Under review or in progress</div>
    </article>
    <article class="stat-card">
        <div class="stat-top"><span>Resolved</span><span class="stat-icon green">✓</span></div>
        <div class="stat-value"><?php echo number_format($resolvedComplaints); ?></div>
        <div class="stat-foot"><span class="tiny-dot green-dot"></span><?php echo $totalComplaints ? round($resolvedComplaints / $totalComplaints * 100) : 0; ?>% resolution rate</div>
    </article>
</section>
<section class="panel table-panel" style="margin:0 36px 30px">
    <div class="complaint-toolbar">
        <input id="complaintSearch" type="search" placeholder="Search complaints..." aria-label="Search complaints">
        <select id="categoryFilter" aria-label="Filter by category">
            <option value="">All categories</option>
            <?php foreach ($categories as $category): ?><option value="<?php echo h($category); ?>"><?php echo h($category); ?></option><?php endforeach; ?>
        </select>
        <select id="statusFilter" aria-label="Filter by status">
            <option value="">All statuses</option>
            <option value="Pending">Pending</option>
            <option value="Under Review">Under Review</option>
            <option value="In Progress">In Progress</option>
            <option value="Resolved">Resolved</option>
            <option value="Rejected">Rejected</option>
        </select>
        <select id="monthFilter" aria-label="Filter by month">
            <option value="">All months</option>
            <option value="01">January</option>
            <option value="02">February</option>
            <option value="03">March</option>
            <option value="04">April</option>
            <option value="05">May</option>
            <option value="06">June</option>
            <option value="07">July</option>
            <option value="08">August</option>
            <option value="09">September</option>
            <option value="10">October</option>
            <option value="11">November</option>
            <option value="12">December</option>
        </select>
        <select id="yearFilter" aria-label="Filter by year">
            <option value="">All years</option>
            <?php
            $years = array_values(array_unique(array_filter(array_map(function ($complaint) {
                return date('Y', strtotime($complaint['submitted_at']));
            }, $complaints))));
            rsort($years, SORT_NUMERIC);
            foreach ($years as $year): ?><option value="<?php echo h($year); ?>"><?php echo h($year); ?></option><?php endforeach;
            ?>
        </select>
        <input id="dateFilter" type="date" aria-label="Filter by date">
    </div>
    <div class="table-scroll"><table><thead><tr><th>REFERENCE</th><th>COMPLAINT</th><th>SUBMITTED BY</th><th>DEPARTMENT</th><th>DATE</th><th>STATUS</th><th>ACTION</th></tr></thead><tbody>
    <?php foreach ($complaints as $c): ?>
    <tr class="complaint-row" data-id="<?php echo (int)$c['id']; ?>"
        data-reference="<?php echo h($c['reference_number']); ?>" data-subject="<?php echo h($c['subject']); ?>"
        data-category="<?php echo h($c['category']); ?>" data-submitted-by="<?php echo !empty($c['is_anonymous']) ? 'Anonymous' : h($c['full_name'] ?? 'Unknown user'); ?>"
        data-username="<?php echo h($c['username'] ?? ''); ?>" data-department="<?php echo h($c['department_name'] ?: 'Unassigned'); ?>"
        data-date="<?php echo h(date('M j, Y, g:i A', strtotime($c['submitted_at']))); ?>" data-status="<?php echo h($c['status']); ?>"
        data-submitted-date="<?php echo h(date('Y-m-d', strtotime($c['submitted_at']))); ?>"
        data-submitted-month="<?php echo h(date('m', strtotime($c['submitted_at']))); ?>" data-submitted-year="<?php echo h(date('Y', strtotime($c['submitted_at']))); ?>"
        data-description="<?php echo h($c['description'] ?? 'No description provided.'); ?>">
        <td><span class="reference"><?php echo h($c['reference_number']); ?></span></td>
        <td><strong><?php echo h($c['subject']); ?></strong><div class="muted-cell"><?php echo h($c['category']); ?></div></td>
        <td><?php echo !empty($c['is_anonymous']) ? 'Anonymous' : h($c['full_name'] ?? 'Unknown user'); ?></td>
        <td><?php echo h($c['department_name'] ?: 'Unassigned'); ?></td>
        <td><?php echo date('M j, Y', strtotime($c['submitted_at'])); ?></td>
        <td>
            <?php if ($c['status'] === 'Pending'): ?>
            <form class="status-form forward-complaint-form" method="post">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="complaint_id" value="<?php echo (int)$c['id']; ?>">
                <select name="department_id" aria-label="Select department to forward to" required>
                    <option value="">Select department</option>
                    <?php foreach ($departments as $department): ?><option value="<?php echo (int)$department['id']; ?>"><?php echo h($department['department_name']); ?></option><?php endforeach; ?>
                </select>
                <button type="submit" name="forward_complaint">Forward</button>
            </form>
            <?php else: ?>
            <form class="status-form" method="post">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="complaint_id" value="<?php echo (int)$c['id']; ?>">
                <select name="status" aria-label="Update complaint status"><?php foreach (['Under Review','In Progress','Resolved','Rejected'] as $option): ?><option <?php echo $c['status'] === $option ? 'selected' : ''; ?>><?php echo h($option); ?></option><?php endforeach; ?></select>
                <button type="submit" name="update_complaint_status">Update status</button>
            </form>
            <?php endif; ?>
        </td>
        <td><button class="complaint-view-button" type="button" aria-label="View complaint <?php echo h($c['reference_number']); ?>">View complaint</button></td>
    </tr>
    <?php endforeach; ?>
    </tbody></table></div>
    <div class="complaint-no-results" id="complaintNoResults">No complaints match the current filters.</div>
    <nav class="admin-pagination" id="complaintPagination" aria-label="Complaint pagination"></nav>
</section>
</main></div>

<div class="complaint-detail-modal-backdrop" id="complaintDetailModal" role="dialog" aria-modal="true" aria-labelledby="complaintDetailTitle">
    <div class="complaint-detail-modal">
        <div class="complaint-detail-head"><div><h2 id="complaintDetailTitle">Complaint details</h2><p id="complaintDetailReference"></p></div><div class="complaint-detail-actions"><button class="complaint-print-button" type="button" onclick="document.body.classList.add('print-complaint'); window.print()">Print complaint</button><button class="complaint-detail-close" type="button" aria-label="Close complaint details">×</button></div></div>
        <div class="complaint-detail-grid">
            <div class="complaint-detail-item"><span>Submitted by</span><strong id="complaintDetailSubmitter"></strong></div>
            <div class="complaint-detail-item"><span>Username</span><strong id="complaintDetailUsername"></strong></div>
            <div class="complaint-detail-item"><span>Category</span><strong id="complaintDetailCategory"></strong></div>
            <div class="complaint-detail-item"><span>Department</span><strong id="complaintDetailDepartment"></strong></div>
            <div class="complaint-detail-item"><span>Submitted</span><strong id="complaintDetailDate"></strong></div>
            <div class="complaint-detail-item"><span>Status</span><strong id="complaintDetailStatus"></strong></div>
        </div>
        <div class="complaint-description"><span>Description</span><p id="complaintDetailDescription"></p></div>
        <div class="complaint-attachments"><span>Supporting files</span><div class="complaint-attachment-list" id="adminComplaintAttachments">Loading attachments...</div></div>
        <div class="admin-conversation">
            <span>Conversation</span>
            <div class="admin-message-list" id="complaintMessageList"></div>
            <form class="admin-message-form" id="adminComplaintMessageForm">
                <input type="hidden" name="complaint_id" id="adminComplaintMessageId">
                <textarea name="message" id="adminComplaintMessageText" maxlength="2000" placeholder="Write a response..." required></textarea>
                <button type="submit">Send response</button>
            </form>
        </div>
    </div>
</div>
<?php if ($complaintMessage): ?><div class="complaint-toast show <?php echo h($complaintMessageType); ?>" id="complaintToast"><?php echo h($complaintMessage); ?></div><?php endif; ?>
<script src="admin.js"></script>
<script>
(() => {
    const search = document.getElementById('complaintSearch');
    const category = document.getElementById('categoryFilter');
    const status = document.getElementById('statusFilter');
    const month = document.getElementById('monthFilter');
    const year = document.getElementById('yearFilter');
    const date = document.getElementById('dateFilter');
    const rows = [...document.querySelectorAll('.complaint-row')];
    const noResults = document.getElementById('complaintNoResults');
    const pagination = document.getElementById('complaintPagination');
    const pageSize = 10;
    let currentPage = 1;

    const filterComplaints = () => {
        const query = search.value.trim().toLowerCase();
        const selectedCategory = category.value.toLowerCase();
        const selectedStatus = status.value.toLowerCase();
        const selectedMonth = month.value;
        const selectedYear = year.value;
        const selectedDate = date.value;
        const visibleRows = [];

        rows.forEach(row => {
            const matchesSearch = !query || Object.values(row.dataset).some(value => value.toLowerCase().includes(query));
            const matchesCategory = !selectedCategory || row.dataset.category.toLowerCase() === selectedCategory;
            const matchesStatus = !selectedStatus || row.dataset.status.toLowerCase() === selectedStatus;
            const matchesMonth = !selectedMonth || row.dataset.submittedMonth === selectedMonth;
            const matchesYear = !selectedYear || row.dataset.submittedYear === selectedYear;
            const matchesDate = !selectedDate || row.dataset.submittedDate === selectedDate;
            const visibleRow = matchesSearch && matchesCategory && matchesStatus && matchesMonth && matchesYear && matchesDate;
            if (visibleRow) visibleRows.push(row);
        });
        const totalPages = Math.max(1, Math.ceil(visibleRows.length / pageSize));
        currentPage = Math.min(currentPage, totalPages);
        rows.forEach(row => row.style.display = 'none');
        visibleRows.slice((currentPage - 1) * pageSize, currentPage * pageSize).forEach(row => row.style.display = '');
        noResults.style.display = visibleRows.length ? 'none' : 'block';
        pagination.innerHTML = '';
        if (visibleRows.length > pageSize) {
            for (let page = 1; page <= totalPages; page++) {
                const button = document.createElement('button');
                button.type = 'button';
                button.textContent = page;
                button.className = page === currentPage ? 'active' : '';
                button.addEventListener('click', () => { currentPage = page; filterComplaints(); });
                pagination.appendChild(button);
            }
        }
    };

    [search, category, status, month, year, date].forEach(control => control.addEventListener(control === search ? 'input' : 'change', () => { currentPage = 1; filterComplaints(); }));
    filterComplaints();

    const toast = document.getElementById('complaintToast');
    if (toast) setTimeout(() => toast.classList.remove('show'), 3500);
})();
</script>
</body></html>
