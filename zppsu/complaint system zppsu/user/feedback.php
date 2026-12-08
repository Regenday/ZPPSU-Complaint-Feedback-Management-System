
<?php
session_start();
require_once '../db.php';
require_once '../auth.php';

require_login('student');

$departmentResult = mysqli_query($db, 'SELECT department_name FROM departments ORDER BY department_name');
if (!$departmentResult) {
    throw new RuntimeException('Unable to load departments: ' . mysqli_error($db));
}
$departments = [];
while ($department = mysqli_fetch_assoc($departmentResult)) {
    $departments[] = $department;
}
mysqli_free_result($departmentResult);

$username = $_SESSION['username'] ?? 'Maria Santos';
$initials = strtoupper(substr($username, 0, 1) . substr(strrchr(' ' . $username, ' '), 1, 1));
$initials = preg_replace('/[^A-Z]/', '', $initials);
$initials = substr($initials, 0, 2);
if ($initials === '') $initials = 'MS';

$studentInfo = trim(($_SESSION['course'] ?? '') . ' ' . ($_SESSION['year_level'] ?? '')) ?: 'Student';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Feedback | Complaint and Feedback System</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="css/style1.css">
    <link rel="stylesheet" href="css/mobile-sidebar.css?v=<?= filemtime(__DIR__ . '/css/mobile-sidebar.css') ?>">
</head>

<body class="fb-page">

<div class="fb-layout">

    <!-- SIDEBAR -->
    <aside class="fb-sidebar" id="fbSidebar">

        <div class="fb-brand">
            <img src="img/logo.jpg" alt="ZPPSU Logo" class="fb-brand-logo" width="42" height="42">
            <div>
                <h2>COMPLAINT AND FEEDBACK</h2>
                <span>Your complaints and feedback are heard.</span>
            </div>
        </div>

        <div class="fb-menu-label">WORKSPACE</div>

        <nav class="fb-navigation">
            <a href="dashboard.php">
                <span class="fb-nav-icon">▦</span>
                <span>Overview</span>
            </a>

            <a href="my_complaints.php">
                <span class="fb-nav-icon">▤</span>
                <span>My complaints</span>
                <span class="fb-count">2</span>
            </a>

            <a href="feedback.php" class="active">
                <span class="fb-nav-icon">▤</span>
                <span>Feedback</span>
            </a>

            <a href="reports.php">
                <span class="fb-nav-icon">♧</span>
                <span>Reports</span>
            </a>
        </nav>

        <div class="fb-menu-label fb-support-label">SUPPORT</div>

        <nav class="fb-navigation">
            <a href="help_center.php">
                <span class="fb-nav-icon">ⓘ</span>
                <span>Help center</span>
            </a>

            <a href="settings.php">
                <span class="fb-nav-icon">⚙</span>
                <span>Settings</span>
            </a>
        </nav>

        <div class="fb-help-card">
            <div class="fb-help-icon">▤</div>
            <h4>Need immediate help?</h4>
            <p>Contact the Student Affairs and Services office.</p>
        </div>

    </aside>

    <!-- MAIN AREA -->
    <main class="fb-main">

        <!-- TOPBAR -->
        <header class="fb-topbar">

            <button class="fb-menu-toggle" id="fbMenuToggle" type="button" aria-label="Open navigation" aria-controls="fbSidebar" aria-expanded="false">☰</button>

            <div class="fb-topbar-title">
                <span>STUDENT PORTAL</span>
                <h3>Feedback</h3>
            </div>

            <div class="fb-topbar-right">

                <div class="fb-global-search">
                    <span>⌕</span>
                    <input type="search" placeholder="Search complaints...">
                    <small>⌘ K</small>
                </div>

                <button class="fb-notification" type="button">♧</button>

                <div class="fb-user-avatar">
                    <?php echo htmlspecialchars($initials); ?>
                </div>

                <div class="fb-user-info">
                    <strong><?php echo htmlspecialchars($username); ?></strong>
                    <span><?php echo htmlspecialchars($studentInfo); ?></span>
                </div>

                <span class="fb-user-arrow">›</span>
            </div>

        </header>

        <!-- PAGE CONTENT -->
        <section class="fb-content">

            <div class="fb-page-heading">
                <div>
                    <div class="fb-eyebrow">YOUR VOICE MATTERS</div>
                    <h1>Feedback</h1>
                    <p>Share your experience and help ZPPSU improve its services.</p>
                </div>
            </div>

            <div class="fb-grid">

                <!-- FEEDBACK FORM -->
                <section class="fb-form-card">

                    <div class="fb-card-heading">
                        <h2>Tell us about your experience</h2>
                        <p>Your feedback may be submitted anonymously.</p>
                    </div>

                    <form id="feedbackForm" action="submit_feedback.php" method="POST">

                        <div class="fb-form-body">

                            <div class="fb-field">
                                <label for="office">Service or office</label>

                                <select id="office" name="office" required>
                                    <option value="">Select an office</option>
                                    <?php foreach ($departments as $department): ?>
                                        <option value="<?= htmlspecialchars($department['department_name'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($department['department_name'], ENT_QUOTES, 'UTF-8') ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="fb-field">
                                <label>How would you rate your experience?</label>

                                <div class="fb-rating-area">
                                    <div class="fb-stars" id="fbStars">
                                        <button type="button" data-rating="1" aria-label="1 star">★</button>
                                        <button type="button" data-rating="2" aria-label="2 stars">★</button>
                                        <button type="button" data-rating="3" aria-label="3 stars">★</button>
                                        <button type="button" data-rating="4" aria-label="4 stars">★</button>
                                        <button type="button" data-rating="5" aria-label="5 stars">★</button>
                                    </div>

                                    <span id="fbRatingText">Select a rating</span>
                                </div>

                                <input type="hidden" name="rating" id="fbRating" required>
                            </div>

                            <div class="fb-field">
                                <label for="feedbackMessage">What went well or could be improved?</label>

                                <textarea
                                    id="feedbackMessage"
                                    name="message"
                                    placeholder="Share specific details about your experience..."
                                    required
                                ></textarea>
                            </div>

                            <label class="fb-anonymous">
                                <input type="checkbox" name="anonymous" value="1" id="anonymous">
                                <span>Submit this feedback anonymously</span>
                            </label>

                            <div class="fb-form-actions">
                                <button type="submit" class="fb-submit-btn">
                                    <span>➤</span> Submit feedback
                                </button>
                            </div>

                            <?php if (!empty($_SESSION['feedback_success'])): ?>
                                <p class="fb-form-notice success"><?= htmlspecialchars($_SESSION['feedback_success']) ?></p>
                                <?php unset($_SESSION['feedback_success']); ?>
                            <?php elseif (!empty($_SESSION['feedback_error'])): ?>
                                <p class="fb-form-notice error"><?= htmlspecialchars($_SESSION['feedback_error']) ?></p>
                                <?php unset($_SESSION['feedback_error']); ?>
                            <?php endif; ?>

                        </div>
                    </form>

                </section>

                <!-- RIGHT SIDE -->
                <aside class="fb-side-content">

                    <div class="fb-response-card">

                        <div class="fb-response-icon">▤</div>

                        <h2>Every response counts.</h2>

                        <p>
                            Feedback is reviewed weekly by the Quality Assurance
                            Office and shared with the relevant department.
                        </p>

                        <div class="fb-response-divider"></div>

                        <div class="fb-percentage">
                            <strong>94%</strong>
                            <span>of students say their feedback was acknowledged</span>
                        </div>

                    </div>

                    <div class="fb-recent-card">

                        <div class="fb-recent-heading">
                            <h2>Recent feedback</h2>
                            <p>Your latest submissions</p>
                        </div>

                        <div class="fb-recent-item">
                            <div>
                                <strong>Library Services</strong>
                                <span>May 12, 2025</span>
                            </div>
                            <div class="fb-small-stars">★★★★★</div>
                        </div>

                        <div class="fb-recent-item">
                            <div>
                                <strong>Registrar's Office</strong>
                                <span>April 28, 2025</span>
                            </div>
                            <div class="fb-small-stars">★★★★<span>★</span></div>
                        </div>

                    </div>

                </aside>

            </div>

        </section>

    </main>

</div>

<script>
/* STAR RATING */
const starButtons = document.querySelectorAll('#fbStars button');
const ratingInput = document.getElementById('fbRating');
const ratingText = document.getElementById('fbRatingText');

const ratingLabels = {
    1: 'Poor',
    2: 'Fair',
    3: 'Good',
    4: 'Very good',
    5: 'Excellent'
};

starButtons.forEach(button => {
    button.addEventListener('click', function () {
        const rating = Number(this.dataset.rating);

        ratingInput.value = rating;
        ratingText.textContent = ratingLabels[rating];

        starButtons.forEach(star => {
            star.classList.toggle(
                'selected',
                Number(star.dataset.rating) <= rating
            );
        });
    });
});

</script>

<script src="../notifications.js"></script>
<script src="../mobile-sidebar.js?v=<?= filemtime(__DIR__ . '/../mobile-sidebar.js') ?>"></script>
</body>
</html>
