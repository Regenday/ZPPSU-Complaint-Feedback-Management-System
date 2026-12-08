
<?php
session_start();
require_once '../db.php';
require_once '../auth.php';
require_once '../complaint_category_helper.php';

require_login('student');
$categories = getComplaintCategories($db);

require_once 'complaint_attachment_helper.php';

$departments = [];
$departmentResult = mysqli_query($db, "SELECT id, department_name FROM departments ORDER BY department_name");
while ($departmentRow = mysqli_fetch_assoc($departmentResult)) $departments[] = $departmentRow;

$studentName = $_SESSION['full_name'];
$studentCourse = trim(($_SESSION['course'] ?? '') . ' ' . ($_SESSION['year_level'] ?? '') . ' ' . ($_SESSION['section'] ?? ''));
$studentCourse = $studentCourse !== '' ? trim($studentCourse) : 'Student';

$complaints = [];
$stmt = mysqli_prepare(
    $db,
    "SELECT c.id, c.reference_number, c.subject, c.category, c.description, c.department_id, c.submitted_at, c.updated_at,
            c.status, d.department_name
     FROM complaints c
     LEFT JOIN departments d ON d.id = c.department_id
     WHERE c.user_id = ? ORDER BY c.submitted_at DESC"
);
mysqli_stmt_bind_param($stmt, 'i', $_SESSION['user_id']);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$statusLabels = [
    'Pending' => 'Pending',
    'Under Review' => 'In review',
    'In Progress' => 'Assigned',
    'Resolved' => 'Resolved',
    'Rejected' => 'Closed'
];
while ($row = mysqli_fetch_assoc($result)) {
    $complaints[] = [
        'id' => (int)$row['id'],
        'ticket' => $row['reference_number'],
        'subject' => $row['subject'],
        'category' => $row['category'],
        'date' => date('Y-m-d', strtotime($row['submitted_at'])),
        'status' => $statusLabels[$row['status']] ?? $row['status'],
        'description' => $row['description'],
        'department' => $row['department_name'] ?: 'Unassigned',
        'updated' => date('M d, Y, g:i A', strtotime($row['updated_at'])),
        'department_id' => (int)$row['department_id'],
    ];
}

mysqli_stmt_close($stmt);

// SEARCH
$search = trim($_GET['search'] ?? '');

// STATUS FILTER
$statusFilter = $_GET['status'] ?? 'All statuses';

$allowedStatuses = [
    'All statuses',
    'In review',
    'Assigned',
    'Resolved',
    'Pending',
    'Closed'
];

if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = 'All statuses';
}

// SORTING
$sort = $_GET['sort'] ?? 'newest';

if (!in_array($sort, ['newest', 'oldest'], true)) {
    $sort = 'newest';
}

// FILTER COMPLAINTS
$filteredComplaints = array_filter($complaints, function ($complaint) use ($search, $statusFilter) {

    $matchesSearch = (
        $search === '' ||
        stripos($complaint['subject'], $search) !== false ||
        stripos($complaint['ticket'], $search) !== false
    );

    $matchesStatus = (
        $statusFilter === 'All statuses' ||
        $complaint['status'] === $statusFilter
    );

    return $matchesSearch && $matchesStatus;
});

// SORT COMPLAINTS
usort($filteredComplaints, function ($a, $b) use ($sort) {
    $comparison = strtotime($a['date']) <=> strtotime($b['date']);

    return $sort === 'newest' ? -$comparison : $comparison;
});

// SUMMARY COUNTS
$totalCases = count($complaints);

$openCases = count(array_filter($complaints, function ($c) {
    return in_array($c['status'], ['In review', 'Assigned', 'Pending']);
}));

$resolvedCases = count(array_filter($complaints, function ($c) {
    return $c['status'] === 'Resolved';
}));

$resolutionRate = $totalCases > 0
    ? round(($resolvedCases / $totalCases) * 100)
    : 0;

// PAGINATION
$perPage = 4;
$totalFiltered = count($filteredComplaints);
$totalPages = max(1, (int) ceil($totalFiltered / $perPage));

$currentPage = max(1, (int) ($_GET['page'] ?? 1));
$currentPage = min($currentPage, $totalPages);

$offset = ($currentPage - 1) * $perPage;

$displayComplaints = array_slice(
    $filteredComplaints,
    $offset,
    $perPage
);

$showingStart = $totalFiltered > 0 ? $offset + 1 : 0;
$showingEnd = min($offset + $perPage, $totalFiltered);

// PRESERVE FILTERS IN PAGINATION LINKS
function pageUrl($page)
{
    $params = $_GET;
    $params['page'] = $page;

    return '?' . http_build_query($params);
}

// STATUS CSS
function statusClass($status)
{
    switch ($status) {
        case 'In review':
            return 'mc-review';

        case 'Assigned':
            return 'mc-assigned';

        case 'Resolved':
            return 'mc-resolved';

        case 'Pending':
            return 'mc-pending';

        case 'Closed':
            return 'mc-closed';

        default:
            return '';
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>My Complaints | Complaint and Feedback System</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="css/style.css?v=<?= filemtime(__DIR__ . '/css/style.css') ?>">
<link rel="stylesheet" href="css/mobile-sidebar.css?v=<?= filemtime(__DIR__ . '/css/mobile-sidebar.css') ?>">
</head>

<body class="mc-page">

<!-- SIDEBAR -->
<aside class="sidebar" id="sidebar">

    <div class="brand">
        <img src="img/logo.jpg" alt="ZPPSU Logo" class="brand-logo">

        <div>
            <h2>COMPLAINT AND FEEDBACK</h2>
            <p>Your complaints and feedback are heard.</p>
        </div>
    </div>

    <div class="menu-label">WORKSPACE</div>

    <nav class="menu">

        <a href="dashboard.php">
            <span class="menu-icon">▦</span>
            Overview
        </a>

        <a href="my_complaints.php" class="active">
            <span class="menu-icon">▤</span>
            My complaints
            <span class="menu-count"><?= $openCases ?></span>
        </a>

        <a href="feedback.php">
            <span class="menu-icon">▱</span>
            Feedback
        </a>

        <a href="reports.php">
            <span class="menu-icon">♧</span>
            Reports
        </a>

    </nav>

    <div class="menu-label support-label">SUPPORT</div>

    <nav class="menu">

        <a href="help_center.php">
            <span class="menu-icon">ⓘ</span>
            Help center
        </a>

        <a href="settings.php">
            <span class="menu-icon">⚙</span>
            Settings
        </a>

    </nav>

    <div class="help-card">
        <div class="help-icon">▤</div>
        <h4>Need immediate help?</h4>
        <p>Contact the Student Affairs and Services office.</p>
    </div>

</aside>

<div class="sidebar-backdrop" id="sidebarBackdrop" aria-hidden="true"></div>

<!-- MAIN -->
<main class="main">

    <!-- TOPBAR -->
    <header class="topbar">

        <button class="mobile-menu" id="studentMenuToggle" type="button" aria-label="Open navigation" aria-controls="sidebar" aria-expanded="false">☰</button>

        <div class="top-title">
            <small>STUDENT PORTAL</small>
            <h3>My complaints</h3>
        </div>

        <div class="top-actions">

            <div class="search-box">
                <span>⌕</span>

                <input
                    type="text"
                    id="topSearch"
                    placeholder="Search complaints..."
                    value="<?= htmlspecialchars($search) ?>"
                >

            </div>

            <button class="icon-button" type="button" title="Notifications">
                ♧
            </button>

            <div class="profile">

                <div class="avatar">
                    <?= strtoupper(substr($studentName, 0, 1)) . 'S' ?>
                </div>

                <div class="profile-info">
                    <strong><?= htmlspecialchars($studentName) ?></strong>
                    <small><?= htmlspecialchars($studentCourse) ?></small>
                </div>

                <span>›</span>

            </div>

        </div>

    </header>

    <!-- CONTENT -->
    <section class="content mc-content">

        <!-- PAGE HEADING -->
        <div class="mc-heading">

            <div>
                <div class="mc-eyebrow">CASE MANAGEMENT</div>

                <h1>My complaints</h1>

                <p>
                    Review every concern you've submitted and follow its progress.
                </p>
            </div>

            <button class="primary-btn" onclick="openComplaintModal()">
                ＋ &nbsp; New complaint
            </button>

        </div>

        <!-- SUMMARY -->
        <section class="mc-summary">

            <div class="mc-summary-item">
                <span>All cases</span>
                <strong><?= $totalCases ?></strong>
            </div>

            <div class="mc-summary-item">
                <span>Open</span>
                <strong><?= $openCases ?></strong>
            </div>

            <div class="mc-summary-item">
                <span>Resolved</span>
                <strong><?= $resolvedCases ?></strong>
            </div>

            <div class="mc-summary-item">
                <span>Resolution rate</span>
                <strong><?= $resolutionRate ?>%</strong>
            </div>

        </section>

        <!-- COMPLAINT TABLE PANEL -->
        <section class="panel mc-table-panel">

            <!-- FILTERS -->
            <form method="GET" action="my_complaints.php" class="mc-filter-bar">

                <div class="mc-search">
                    <span>⌕</span>

                    <input
                        type="text"
                        name="search"
                        id="tableSearch"
                        placeholder="Search by title or ticket ID"
                        value="<?= htmlspecialchars($search) ?>"
                    >
                </div>

                <select name="status" onchange="this.form.submit()">

                    <?php foreach ($allowedStatuses as $status): ?>
                        <option
                            value="<?= htmlspecialchars($status) ?>"
                            <?= $statusFilter === $status ? 'selected' : '' ?>
                        >
                            <?= htmlspecialchars($status) ?>
                        </option>
                    <?php endforeach; ?>

                </select>

                <select name="sort" onchange="this.form.submit()">

                    <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>
                        Newest first
                    </option>

                    <option value="oldest" <?= $sort === 'oldest' ? 'selected' : '' ?>>
                        Oldest first
                    </option>

                </select>

                <input type="hidden" name="page" value="1">

            </form>

            <!-- TABLE HEADER -->
            <div class="mc-table-header">

                <div>CONCERN DETAILS</div>
                <div>DATE SUBMITTED</div>
                <div>STATUS</div>
                <div></div>

            </div>

            <!-- COMPLAINT ROWS -->
            <div class="mc-complaint-list">

                <?php if (!empty($displayComplaints)): ?>

                    <?php foreach ($displayComplaints as $complaint): ?>

                        <a
                            href="#"
                            class="mc-complaint-row"
                            onclick="openComplaintDetails(this); return false;"
                            data-id="<?= (int)$complaint['id'] ?>"
                            data-ticket="<?= htmlspecialchars($complaint['ticket'], ENT_QUOTES, 'UTF-8') ?>"
                            data-subject="<?= htmlspecialchars($complaint['subject'], ENT_QUOTES, 'UTF-8') ?>"
                            data-category="<?= htmlspecialchars($complaint['category'], ENT_QUOTES, 'UTF-8') ?>"
                            data-description="<?= htmlspecialchars($complaint['description'], ENT_QUOTES, 'UTF-8') ?>"
                            data-department="<?= htmlspecialchars($complaint['department'], ENT_QUOTES, 'UTF-8') ?>"
                            data-date="<?= htmlspecialchars(date('M d, Y, g:i A', strtotime($complaint['date'])), ENT_QUOTES, 'UTF-8') ?>"
                            data-status="<?= htmlspecialchars($complaint['status'], ENT_QUOTES, 'UTF-8') ?>"
                            data-updated="<?= htmlspecialchars($complaint['updated'], ENT_QUOTES, 'UTF-8') ?>"
                            data-editable="<?= in_array($complaint['status'], ['Pending'], true) ? '1' : '0' ?>"
                            data-category-value="<?= htmlspecialchars($complaint['category'], ENT_QUOTES, 'UTF-8') ?>"
                            data-department-id="<?= (int)$complaint['department_id'] ?>"
                        >

                            <div class="mc-details">

                                <div class="mc-ticket">
                                    <?= htmlspecialchars($complaint['ticket']) ?>
                                </div>

                                <h4>
                                    <?= htmlspecialchars($complaint['subject']) ?>
                                </h4>

                                <p>
                                    <?= htmlspecialchars($complaint['category']) ?>
                                </p>

                            </div>

                            <div class="mc-date">
                                <?= date('M d, Y', strtotime($complaint['date'])) ?>
                            </div>

                            <div>
                                <span class="mc-status <?= statusClass($complaint['status']) ?>">
                                    <?= htmlspecialchars($complaint['status']) ?>
                                </span>
                            </div>

                            <div class="mc-arrow">›</div>

                        </a>

                    <?php endforeach; ?>

                <?php else: ?>

                    <div class="mc-empty">
                        <div>▤</div>
                        <h3>No complaints found</h3>
                        <p>Try changing your search or status filter.</p>
                    </div>

                <?php endif; ?>

            </div>

            <!-- TABLE FOOTER -->
            <div class="mc-footer">

                <span>
                    Showing <?= $showingStart ?>–<?= $showingEnd ?>
                    of <?= $totalFiltered ?> concerns
                </span>

                <div class="mc-pagination">

                    <span>Page <?= $currentPage ?> of <?= $totalPages ?></span>

                    <a
                        href="<?= pageUrl(max(1, $currentPage - 1)) ?>"
                        class="<?= $currentPage <= 1 ? 'disabled' : '' ?>"
                        aria-label="Previous page"
                    >‹</a>

                    <a
                        href="<?= pageUrl(min($totalPages, $currentPage + 1)) ?>"
                        class="<?= $currentPage >= $totalPages ? 'disabled' : '' ?>"
                        aria-label="Next page"
                    >›</a>

                </div>

            </div>

        </section>

    </section>

</main>

<!-- COMPLAINT DETAILS MODAL -->
<div class="mc-modal-overlay" id="complaintDetailsModal">
    <div class="mc-modal" role="dialog" aria-modal="true" aria-labelledby="complaintDetailsTitle">
        <button type="button" class="mc-modal-close" onclick="closeComplaintDetails()" aria-label="Close">×</button>
        <div class="mc-modal-label">COMPLAINT DETAILS</div>
        <h2 id="complaintDetailsTitle"></h2>
        <p class="mc-modal-description" id="complaintDetailsTicket"></p>

        <div class="mc-detail-grid">
            <div><span>Status</span><strong id="complaintDetailsStatus"></strong></div>
            <div><span>Category</span><strong id="complaintDetailsCategory"></strong></div>
            <div><span>Department</span><strong id="complaintDetailsDepartment"></strong></div>
            <div><span>Submitted</span><strong id="complaintDetailsDate"></strong></div>
            <div><span>Last updated</span><strong id="complaintDetailsUpdated"></strong></div>
        </div>

        <div class="mc-detail-description">
            <span>Details</span>
            <p id="complaintDetailsDescription"></p>
        </div>

        <div class="mc-conversation">
            <div class="mc-conversation-heading">
                <span>Conversation</span>
                <small>Ask for an update or provide more information</small>
            </div>
            <div class="mc-message-list" id="complaintMessageList"></div>
            <form class="mc-message-form" id="complaintMessageForm">
                <input type="hidden" name="complaint_id" id="complaintMessageId">
                <textarea name="message" id="complaintMessageText" placeholder="Type your message to the admin..." maxlength="2000" required></textarea>
                <button type="submit" id="complaintMessageSubmit">Send</button>
            </form>
            <p class="mc-message-status" id="complaintMessageStatus" aria-live="polite"></p>
        </div>

        <div class="mc-modal-buttons">
            <button type="button" class="mc-print-button" onclick="document.body.classList.add('print-complaint'); window.print()">Print complaint</button>
            <button type="button" class="mc-cancel-btn" onclick="closeComplaintDetails()">Close</button>
            <button type="button" class="primary-btn" id="editComplaintButton" onclick="openEditComplaint()">Edit complaint</button>
        </div>
    </div>
</div>

<!-- NEW COMPLAINT MODAL -->
<div class="mc-modal-overlay" id="complaintModal">

    <div class="mc-modal">

        <button class="mc-modal-close" onclick="closeComplaintModal()">×</button>

        <div class="mc-modal-label">NEW SUBMISSION</div>

        <h2>Tell us what happened.</h2>

        <p class="mc-modal-description">
            Provide a few details so we can route your concern to the right office.
        </p>

        <form action="submit_complaint.php" method="POST" enctype="multipart/form-data">

            <div class="mc-form-group">

                <label for="category">Concern category</label>

                <select name="category" id="category" required>
                    <?php if ($categories): ?>
                    <option value="">Select a category</option>
                    <?php foreach ($categories as $category): ?>
                    <option value="<?= htmlspecialchars($category['category_name'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($category['category_name'], ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                    <?php else: ?>
                    <option value="">No categories available. Please contact an administrator.</option>
                    <?php endif; ?>
                </select>

            </div>

            <div class="mc-form-group">
                <label for="department_id">Department</label>
                <select name="department_id" id="department_id" required>
                    <option value="">Select a department</option>
                    <?php foreach ($departments as $department): ?>
                    <option value="<?php echo (int)$department['id']; ?>"><?php echo htmlspecialchars($department['department_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="mc-form-group">

                <label for="subject">Subject</label>

                <input
                    type="text"
                    name="subject"
                    id="subject"
                    placeholder="Briefly describe your concern"
                    maxlength="150"
                    required
                >

            </div>

            <div class="mc-form-group">

                <label for="details">Details</label>

                <textarea
                    name="details"
                    id="details"
                    placeholder="Include relevant dates, locations, or people involved."
                    required
                ></textarea>

            </div>

            <div class="mc-form-group">
                <label for="newAttachments">Supporting files <small>(optional, up to 10 MB each)</small></label>
                <input type="file" name="attachments[]" id="newAttachments" accept=".jpg,.jpeg,.png,.gif,.webp,.doc,.docx" multiple>
                <small>Photos and Word documents: JPG, PNG, GIF, WEBP, DOC, DOCX.</small>
            </div>

            <div class="mc-modal-buttons">

                <button
                    type="button"
                    class="mc-cancel-btn"
                    onclick="closeComplaintModal()"
                >
                    Cancel
                </button>

                <button type="submit" class="primary-btn">
                    ➤ &nbsp; Submit concern
                </button>

            </div>

        </form>

    </div>

</div>

<!-- EDIT COMPLAINT MODAL -->
<div class="mc-modal-overlay" id="editComplaintModal">
    <div class="mc-modal">
        <button type="button" class="mc-modal-close" onclick="closeEditComplaint()">×</button>
        <div class="mc-modal-label">EDIT COMPLAINT</div>
        <h2>Edit complaint</h2>
        <p class="mc-modal-description">Available only while the complaint is Pending. Supporting files are optional.</p>
        <form action="edit_complaint.php" method="POST" enctype="multipart/form-data">
            <input type="hidden" name="complaint_id" id="editComplaintId">
            <div class="mc-form-group"><label for="editCategory">Concern category</label><select name="category" id="editCategory" required>
                <?php if (!$categories): ?><option value="">No categories available</option><?php endif; ?>
                <?php foreach ($categories as $category): ?>
                <option value="<?= htmlspecialchars($category['category_name'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($category['category_name'], ENT_QUOTES, 'UTF-8') ?></option>
                <?php endforeach; ?>
            </select></div>
            <div class="mc-form-group"><label for="editDepartmentId">Department</label><select name="department_id" id="editDepartmentId" required>
                <?php foreach ($departments as $department): ?>
                <option value="<?= (int)$department['id'] ?>"><?= htmlspecialchars($department['department_name']) ?></option>
                <?php endforeach; ?>
            </select></div>
            <div class="mc-form-group"><label for="editSubject">Subject</label><input type="text" name="subject" id="editSubject" maxlength="150" required></div>
            <div class="mc-form-group"><label for="editDetails">Details</label><textarea name="details" id="editDetails" required></textarea></div>
            <div class="mc-form-group"><label for="editAttachments">Add supporting files <small>(optional, up to 10 MB each)</small></label><input type="file" name="attachments[]" id="editAttachments" accept=".jpg,.jpeg,.png,.gif,.webp,.doc,.docx" multiple></div>
            <div class="mc-modal-buttons"><button type="button" class="mc-cancel-btn" onclick="closeEditComplaint()">Cancel</button><button type="submit" class="primary-btn">Save changes</button></div>
        </form>
    </div>
</div>

<script>
    // COMPLAINT MODAL
    function openComplaintModal() {
        document.getElementById('complaintModal').classList.add('show');
    }

    function closeComplaintModal() {
        document.getElementById('complaintModal').classList.remove('show');
    }

    document.getElementById('complaintModal').addEventListener('click', function(e) {
        if (e.target === this) {
            closeComplaintModal();
        }
    });

    const complaintDetailsModal = document.getElementById('complaintDetailsModal');
    let activeComplaintRow = null;

    function openComplaintDetails(row) {
        activeComplaintRow = row;
        document.getElementById('complaintMessageId').value = row.dataset.id;
        document.getElementById('complaintDetailsTitle').textContent = row.dataset.subject;
        document.getElementById('complaintDetailsTicket').textContent = row.dataset.ticket;
        document.getElementById('complaintDetailsStatus').textContent = row.dataset.status;
        document.getElementById('complaintDetailsCategory').textContent = row.dataset.category;
        document.getElementById('complaintDetailsDepartment').textContent = row.dataset.department;
        document.getElementById('complaintDetailsDate').textContent = row.dataset.date;
        document.getElementById('complaintDetailsUpdated').textContent = row.dataset.updated;
        document.getElementById('complaintDetailsDescription').textContent = row.dataset.description || 'No description provided.';
        document.getElementById('editComplaintButton').hidden = row.dataset.editable !== '1';
        complaintDetailsModal.classList.add('show');
        loadComplaintMessages(row.dataset.id);
        startStudentChatPolling(row.dataset.id);
    }

    function openEditComplaint() {
        if (!activeComplaintRow || activeComplaintRow.dataset.editable !== '1') return;
        document.getElementById('editComplaintId').value = activeComplaintRow.dataset.id;
        document.getElementById('editCategory').value = activeComplaintRow.dataset.categoryValue;
        document.getElementById('editDepartmentId').value = activeComplaintRow.dataset.departmentId;
        document.getElementById('editSubject').value = activeComplaintRow.dataset.subject;
        document.getElementById('editDetails').value = activeComplaintRow.dataset.description;
        closeComplaintDetails();
        document.getElementById('editComplaintModal').classList.add('show');
    }

    function closeEditComplaint() {
        document.getElementById('editComplaintModal').classList.remove('show');
    }

    function closeComplaintDetails() {
        complaintDetailsModal.classList.remove('show');
        if (studentChatPollId) {
            clearInterval(studentChatPollId);
            studentChatPollId = null;
        }
    }

    complaintDetailsModal.addEventListener('click', function(e) {
        if (e.target === this) closeComplaintDetails();
    });

    async function loadComplaintMessages(complaintId) {
        const list = document.getElementById('complaintMessageList');
        const previousHtml = list.innerHTML;
        if (!previousHtml) list.textContent = 'Loading messages...';
        try {
            const response = await fetch('complaint_messages.php?complaint_id=' + encodeURIComponent(complaintId));
            const data = await response.json();
            if (!response.ok) throw new Error(data.error || 'Unable to load messages.');
            if (!data.messages.length) {
                list.textContent = 'No messages yet.';
                return;
            }
            list.innerHTML = data.messages.map(message => {
                const isStudent = message.sender_role === 'student';
                const senderClass = isStudent ? 'student' : (message.sender_role === 'department' ? 'department' : 'admin');
                const senderName = isStudent ? 'You' : (message.sender_role === 'department' ? 'Department' : 'Admin');
                return '<div class="mc-message ' + senderClass + '"><strong>' + escapeComplaintHtml(senderName) + '</strong><p>' + escapeComplaintHtml(message.message) + '</p><small>' + escapeComplaintHtml(message.created_at) + '</small></div>';
            }).join('');
            list.scrollTop = list.scrollHeight;
        } catch (error) {
            list.textContent = error.message;
        }
    }

    function escapeComplaintHtml(value) {
        const element = document.createElement('div');
        element.textContent = value;
        return element.innerHTML;
    }

    let studentChatPollId = null;
    function startStudentChatPolling(complaintId) {
        if (studentChatPollId) clearInterval(studentChatPollId);
        studentChatPollId = setInterval(() => {
            if (complaintDetailsModal.classList.contains('show')) {
                loadComplaintMessages(complaintId);
            }
        }, 3000);
    }

    document.getElementById('complaintMessageForm').addEventListener('submit', async function(event) {
        event.preventDefault();
        const formData = new FormData(this);
        const submitButton = document.getElementById('complaintMessageSubmit');
        const status = document.getElementById('complaintMessageStatus');
        submitButton.disabled = true;
        submitButton.textContent = 'Sending...';
        status.textContent = '';
        let response;
        try {
            response = await fetch('complaint_messages.php', { method: 'POST', body: formData });
        } catch (error) {
            status.textContent = 'Unable to connect. Please try again.';
            submitButton.disabled = false;
            submitButton.textContent = 'Send';
            return;
        }
        const data = await response.json();
        if (!response.ok) {
            status.textContent = data.error || 'Unable to send reply.';
            submitButton.disabled = false;
            submitButton.textContent = 'Send';
            return;
        }
        document.getElementById('complaintMessageText').value = '';
        status.textContent = 'Message sent.';
        loadComplaintMessages(formData.get('complaint_id'));
        submitButton.disabled = false;
        submitButton.textContent = 'Send';
    });

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            closeComplaintModal();
            closeComplaintDetails();
        }
    });

    // TOP SEARCH: copies search text into table search and submits
    const topSearch = document.getElementById('topSearch');
    const tableSearch = document.getElementById('tableSearch');

    topSearch.addEventListener('keydown', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            tableSearch.value = this.value;
            tableSearch.form.submit();
        }
    });
</script>

<script src="../mobile-sidebar.js?v=<?= filemtime(__DIR__ . '/../mobile-sidebar.js') ?>"></script>
<script src="../notifications.js"></script>
</body>
</html>
