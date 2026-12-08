
<?php
session_start();
require_once '../db.php';
require_once '../auth.php';
require_once '../complaint_category_helper.php';

require_login('student');

$categories = getComplaintCategories($db);

$departments = [];
$departmentResult = mysqli_query($db, "SELECT id, department_name FROM departments ORDER BY department_name");
while ($departmentRow = mysqli_fetch_assoc($departmentResult)) $departments[] = $departmentRow;

$studentName = $_SESSION['full_name'];
$studentCourse = trim(($_SESSION['course'] ?? '') . ' ' . ($_SESSION['year_level'] ?? '') . ' ' . ($_SESSION['section'] ?? ''));
$studentCourse = $studentCourse !== '' ? trim($studentCourse) : 'Student';

$complaints = [];
$stmt = mysqli_prepare(
    $db,
    "SELECT reference_number, subject, category, submitted_at, status
     FROM complaints WHERE user_id = ? ORDER BY submitted_at DESC LIMIT 10"
);
mysqli_stmt_bind_param($stmt, 'i', $_SESSION['user_id']);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
while ($row = mysqli_fetch_assoc($result)) {
    $statusLabels = [
        'Pending' => 'Pending',
        'Under Review' => 'In review',
        'In Progress' => 'Assigned',
        'Resolved' => 'Resolved',
        'Rejected' => 'Rejected'
    ];
    $complaints[] = [
        'ticket' => $row['reference_number'],
        'subject' => $row['subject'],
        'category' => $row['category'],
        'date' => date('F j, Y', strtotime($row['submitted_at'])),
        'status' => $statusLabels[$row['status']] ?? $row['status']
    ];
}
mysqli_stmt_close($stmt);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Dashboard | Complaint and Feedback System</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/style.css?v=<?= filemtime(__DIR__ . '/css/style.css') ?>">
    <link rel="stylesheet" href="css/mobile-sidebar.css?v=<?= filemtime(__DIR__ . '/css/mobile-sidebar.css') ?>">
</head>

<body>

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
        <a href="dashboard.php" class="active">
            <span class="menu-icon">▦</span>
            Overview
        </a>

        <a href="my_complaints.php">
            <span class="menu-icon">▤</span>
            My complaints
            <span class="menu-count"><?= count(array_filter($complaints, fn($c) => $c['status'] !== 'Resolved')) ?></span>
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

<!-- MAIN CONTENT -->
<main class="main">

    <!-- TOPBAR -->
    <header class="topbar">

        <button class="mobile-menu" id="studentMenuToggle" type="button" aria-label="Open navigation" aria-controls="sidebar" aria-expanded="false">☰</button>

        <div class="top-title">
            <small>STUDENT PORTAL</small>
            <h3>Overview</h3>
        </div>

        <div class="top-actions">

            <div class="search-box">
                <span>⌕</span>
                <input type="text" id="searchInput" placeholder="Search complaints...">
            </div>

            <button class="icon-button" title="Notifications">♧</button>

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

    <!-- PAGE CONTENT -->
    <section class="content">

        <div class="welcome">
            <div>
                <div class="date-label" id="currentDate"></div>
                <h1>Good day, <?= htmlspecialchars(explode(' ', trim($studentName))[0]) ?>.</h1>
                <p>Here's an overview of your concerns and feedback with the university.</p>
            </div>

            <button class="primary-btn" onclick="openModal()">
                ＋ &nbsp; Submit a concern
            </button>
        </div>

        <?php if (!empty($_SESSION['complaint_success'])): ?>
            <div class="alert success"><?= htmlspecialchars($_SESSION['complaint_success']) ?></div>
            <?php unset($_SESSION['complaint_success']); ?>
        <?php endif; ?>
        <?php if (!empty($_SESSION['complaint_error'])): ?>
            <div class="alert error"><?= htmlspecialchars($_SESSION['complaint_error']) ?></div>
            <?php unset($_SESSION['complaint_error']); ?>
        <?php endif; ?>

        <!-- STATISTICS -->
        <div class="stats">

            <div class="stat-card">
                <div class="stat-title">Active concerns</div>
                <div class="stat-content">
                    <div class="stat-icon blue">▤</div>
                    <div class="stat-number">
                        <?= count(array_filter($complaints, fn($c) => $c['status'] !== 'Resolved')) ?>
                        <div class="stat-note">Currently being processed</div>
                    </div>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-title">Average response</div>
                <div class="stat-content">
                    <div class="stat-icon yellow">◷</div>
                    <div class="stat-number">
                        1.8<small> days</small>
                        <div class="stat-note">Sample dashboard value</div>
                    </div>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-title">Resolved</div>
                <div class="stat-content">
                    <div class="stat-icon green">✓</div>
                    <div class="stat-number">
                        <?= count(array_filter($complaints, fn($c) => $c['status'] === 'Resolved')) ?>
                        <div class="stat-note">Sample complaint records</div>
                    </div>
                </div>
            </div>

            <div class="stat-card">
                <div class="satisfaction">
                    <span class="stat-title">Satisfaction</span>
                    <strong>4.6<small>/5</small></strong>
                </div>
                <div class="progress"><span></span></div>
                <div class="stat-note">Sample satisfaction rating</div>
            </div>

        </div>

        <!-- RECENT COMPLAINTS AND QUICK ACTIONS -->
        <div class="dashboard-grid">

            <section class="panel">

                <div class="panel-header">
                    <div>
                        <h3>Recent concerns</h3>
                        <p>Track updates and responses to your submissions.</p>
                    </div>

                    <a href="my_complaints.php" class="view-all">View all &nbsp; ›</a>
                </div>

                <div id="complaintList">

                    <?php foreach ($complaints as $complaint): ?>

                        <?php
                            $statusClass = strtolower(str_replace(' ', '-', $complaint['status']));
                        ?>

                        <div class="complaint-row"
                             data-search="<?= htmlspecialchars(strtolower($complaint['ticket'] . ' ' . $complaint['subject'] . ' ' . $complaint['category'] . ' ' . $complaint['status'])) ?>">

                            <div class="complaint-info">
                                <div class="ticket"><?= htmlspecialchars($complaint['ticket']) ?></div>
                                <h4><?= htmlspecialchars($complaint['subject']) ?></h4>
                                <p><?= htmlspecialchars($complaint['category']) ?></p>
                            </div>

                            <div class="complaint-date">
                                <?= htmlspecialchars($complaint['date']) ?>
                            </div>

                            <span class="status <?= htmlspecialchars($statusClass) ?>">
                                <?= htmlspecialchars($complaint['status']) ?>
                            </span>

                            <span class="arrow">›</span>

                        </div>

                    <?php endforeach; ?>

                </div>

            </section>

            <div class="quick-column">

                <section class="panel">

                    <div class="panel-header">
                        <div>
                            <h3>Quick actions</h3>
                            <p>What would you like to do?</p>
                        </div>
                    </div>

                    <div class="quick-list">

                        <a class="quick-action" onclick="openModal()">
                            <div class="quick-icon blue">▤</div>
                            <div class="quick-text">
                                <strong>File a complaint</strong>
                                <small>Report an issue or concern</small>
                            </div>
                            <span class="quick-arrow">›</span>
                        </a>

                        <a href="feedback.php" class="quick-action">
                            <div class="quick-icon yellow">▱</div>
                            <div class="quick-text">
                                <strong>Share feedback</strong>
                                <small>Help us improve our services</small>
                            </div>
                            <span class="quick-arrow">›</span>
                        </a>

                        <a href="track_complaint.php" class="quick-action">
                            <div class="quick-icon blue">⌕</div>
                            <div class="quick-text">
                                <strong>Track a concern</strong>
                                <small>Check status using a ticket ID</small>
                            </div>
                            <span class="quick-arrow">›</span>
                        </a>

                    </div>

                </section>

                <section class="service-card">
                    <div class="service-label">
                        <span>●</span> SERVICE STATUS
                    </div>

                    <h3>We're here to listen.</h3>

                    <p>
                        Your concerns matter. The university aims
                        to acknowledge and process submissions
                        through the appropriate offices.
                    </p>

                    <div class="response-time">
                        <span>Complaint assistance</span>
                        <strong>Available</strong>
                    </div>
                </section>

            </div>

        </div>

    </section>

</main>

<!-- SUBMIT CONCERN MODAL -->
<div class="modal-overlay" id="complaintModal">

    <div class="modal">

        <button class="modal-close" onclick="closeModal()">×</button>

        <div class="modal-label">NEW SUBMISSION</div>

        <h2>Tell us what happened.</h2>

        <p class="modal-description">
            Provide a few details so we can route your concern to the right office.
        </p>

        <form action="submit_complaint.php" method="POST" enctype="multipart/form-data">

            <div class="form-group">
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

            <div class="form-group">
                <label for="department_id">Department</label>
                <select name="department_id" id="department_id" required>
                    <option value="">Select a department</option>
                    <?php foreach ($departments as $department): ?>
                    <option value="<?php echo (int)$department['id']; ?>"><?php echo htmlspecialchars($department['department_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="subject">Subject</label>

                <input type="text"
                       name="subject"
                       id="subject"
                       placeholder="Briefly describe your concern"
                       maxlength="150"
                       required>
            </div>

            <div class="form-group">
                <label for="details">Details</label>

                <textarea name="details"
                          id="details"
                          placeholder="Include relevant dates, locations, or people involved."
                          required></textarea>
            </div>

            <div class="form-group">
                <label for="attachments">Supporting files <small>(optional, up to 10 MB each)</small></label>
                <input type="file" name="attachments[]" id="attachments" accept=".jpg,.jpeg,.png,.gif,.webp,.doc,.docx,image/jpeg,image/png,image/gif,image/webp,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document" multiple>
                <small>Photos and Word documents only: JPG, PNG, GIF, WEBP, DOC, DOCX.</small>
            </div>

            <div class="modal-buttons">
                <button type="button" class="cancel-btn" onclick="closeModal()">
                    Cancel
                </button>

                <button type="submit" class="primary-btn">
                    ➤ &nbsp; Submit concern
                </button>
            </div>

        </form>

    </div>

</div>

<script>
    // CURRENT DATE
    const currentDate = document.getElementById('currentDate');

    currentDate.textContent = new Date().toLocaleDateString('en-US', {
        weekday: 'long',
        month: 'long',
        day: 'numeric'
    }).toUpperCase();

    // COMPLAINT MODAL
    const modal = document.getElementById('complaintModal');

    function openModal() {
        modal.classList.add('show');
    }

    function closeModal() {
        modal.classList.remove('show');
    }

    modal.addEventListener('click', function(event) {
        if (event.target === modal) {
            closeModal();
        }
    });

    document.addEventListener('keydown', function(event) {
        if (event.key === 'Escape') {
            closeModal();
        }
    });

    // SEARCH SAMPLE COMPLAINTS
    document.getElementById('searchInput').addEventListener('input', function() {
        const search = this.value.toLowerCase();

        document.querySelectorAll('.complaint-row').forEach(function(row) {
            const content = row.dataset.search;
            row.style.display = content.includes(search) ? 'grid' : 'none';
        });
    });
</script>

<script src="../mobile-sidebar.js?v=<?= filemtime(__DIR__ . '/../mobile-sidebar.js') ?>"></script>
<script src="../notifications.js"></script>
</body>
</html>
