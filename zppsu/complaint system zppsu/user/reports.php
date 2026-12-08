
<?php
session_start();
require_once '../auth.php';
require_once '../db.php';

require_login('student');

$username = $_SESSION['username'];
$initials = strtoupper(substr($username, 0, 1)) . 'S';
$studentId = (int)$_SESSION['user_id'];

$selectedMonth = $_GET['month'] ?? date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $selectedMonth)) $selectedMonth = date('Y-m');
$monthStart = $selectedMonth . '-01';
$monthEnd = date('Y-m-d', strtotime('+1 month', strtotime($monthStart)));

$count = function (mysqli $db, $sql, $types = '', $parameters = []) {
    $statement = mysqli_prepare($db, $sql);
    if ($parameters) mysqli_stmt_bind_param($statement, $types, ...$parameters);
    mysqli_stmt_execute($statement);
    $value = (int)mysqli_fetch_row(mysqli_stmt_get_result($statement))[0];
    mysqli_stmt_close($statement);
    return $value;
};

$studentComplaintCount = $count($db, "SELECT COUNT(*) FROM complaints WHERE user_id = ?", 'i', [$studentId]);
$selectedTotal = $count($db, "SELECT COUNT(*) FROM complaints WHERE user_id = ? AND submitted_at >= ? AND submitted_at < ?", 'iss', [$studentId, $monthStart, $monthEnd]);
$selectedResolved = $count($db, "SELECT COUNT(*) FROM complaints WHERE user_id = ? AND status = 'Resolved' AND submitted_at >= ? AND submitted_at < ?", 'iss', [$studentId, $monthStart, $monthEnd]);
$resolvedRate = $selectedTotal ? round($selectedResolved / $selectedTotal * 100) : 0;

$feedback = mysqli_fetch_assoc(mysqli_query($db, "SELECT COUNT(*) total, AVG(rating) average FROM feedback WHERE user_id = {$studentId}"));
$satisfaction = $feedback && $feedback['total'] ? round(((float)$feedback['average'] / 5) * 100) : 0;

$categories = [];
$categoryResult = mysqli_query($db, "SELECT category, COUNT(*) total FROM complaints WHERE user_id = {$studentId} AND submitted_at >= '{$monthStart}' AND submitted_at < '{$monthEnd}' GROUP BY category ORDER BY total DESC");
while ($row = mysqli_fetch_assoc($categoryResult)) $categories[] = $row;

$monthlyLabels = [];
$monthlySubmitted = [];
$monthlyResolved = [];
for ($i = 5; $i >= 0; $i--) {
    $start = date('Y-m-01', strtotime("-{$i} month"));
    $end = date('Y-m-01', strtotime('+1 month', strtotime($start)));
    $monthlyLabels[] = date('M', strtotime($start));
    $monthlySubmitted[] = $count($db, "SELECT COUNT(*) FROM complaints WHERE user_id = ? AND submitted_at >= ? AND submitted_at < ?", 'iss', [$studentId, $start, $end]);
    $monthlyResolved[] = $count($db, "SELECT COUNT(*) FROM complaints WHERE user_id = ? AND status = 'Resolved' AND submitted_at >= ? AND submitted_at < ?", 'iss', [$studentId, $start, $end]);
}

$monthOptions = [];
$monthResult = mysqli_query($db, "SELECT DISTINCT DATE_FORMAT(submitted_at, '%Y-%m') period FROM complaints WHERE user_id = {$studentId} ORDER BY period DESC LIMIT 12");
while ($row = mysqli_fetch_assoc($monthResult)) $monthOptions[] = $row['period'];
if (!in_array($selectedMonth, $monthOptions, true)) array_unshift($monthOptions, $selectedMonth);

$officePerformance = [];
$officeResult = mysqli_query($db, "SELECT d.department_name,
    COUNT(c.id) AS total,
    SUM(c.status = 'Resolved') AS resolved
    FROM complaints c
    LEFT JOIN departments d ON d.id = c.department_id
    WHERE c.user_id = {$studentId}
    GROUP BY d.id, d.department_name
    HAVING COUNT(c.id) > 0
    ORDER BY total DESC");
while ($row = mysqli_fetch_assoc($officeResult)) $officePerformance[] = $row;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports | Complaint and Feedback System</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="css/report.css">
    <link rel="stylesheet" href="css/mobile-sidebar.css?v=<?= filemtime(__DIR__ . '/css/mobile-sidebar.css') ?>">
</head>

<body class="rp-page">

<div class="rp-layout">

    <!-- SIDEBAR -->
    <aside class="rp-sidebar" id="rpSidebar">

        <div class="rp-brand">
            <img src="img/logo.jpg" alt="ZPPSU Logo" class="rp-logo">
            <div>
                <h2>COMPLAINT AND FEEDBACK</h2>
                <span>Your complaints and feedback are heard.</span>
            </div>
        </div>

        <div class="rp-menu-label">WORKSPACE</div>

        <nav class="rp-nav">
            <a href="dashboard.php">
                <span class="rp-nav-icon">▦</span> Overview
            </a>

            <a href="my_complaints.php">
                <span class="rp-nav-icon">▤</span> My complaints
                <span style="margin-left:auto;background:#e9b83d;color:#173452;border-radius:50%;width:22px;height:22px;display:grid;place-items:center;font-size:10px;"><?php echo $studentComplaintCount; ?></span>
            </a>

            <a href="feedback.php">
                <span class="rp-nav-icon">▢</span> Feedback
            </a>

            <a href="reports.php" class="active">
                <span class="rp-nav-icon">♧</span> Reports
            </a>
        </nav>

        <div class="rp-menu-label rp-support-label">SUPPORT</div>

        <nav class="rp-nav">
            <a href="help_center.php"><span class="rp-nav-icon">ⓘ</span> Help center</a>
            <a href="settings.php"><span class="rp-nav-icon">⚙</span> Settings</a>
        </nav>

        <div class="rp-help">
            <div class="rp-help-icon">▤</div>
            <h4>Need immediate help?</h4>
            <p>Contact the Student Affairs and Services office.</p>
        </div>

    </aside>

    <!-- MAIN -->
    <main class="rp-main">

        <header class="rp-topbar">
            <button class="rp-toggle" id="rpToggle" type="button" aria-label="Open navigation" aria-controls="rpSidebar" aria-expanded="false">☰</button>

            <div class="rp-top-title">
                <span>STUDENT PORTAL</span>
                <h3>Reports</h3>
            </div>

            <div class="rp-top-right">
                <div class="rp-search">
                    <span>⌕</span>
                    <input type="text" placeholder="Search complaints...">
                    <small>⌘ K</small>
                </div>

                <button class="rp-notify" type="button">♧</button>

                <div class="rp-avatar">
                    <?php echo htmlspecialchars($initials); ?>
                </div>

                <div class="rp-user-info">
                    <strong><?php echo htmlspecialchars($username); ?></strong>
                    <span>Student</span>
                </div>

                <span class="rp-arrow">›</span>
            </div>
        </header>

        <section class="rp-content">

            <!-- PAGE HEADING -->
            <div class="rp-heading">
                <div>
                    <div class="rp-eyebrow">TRANSPARENCY CENTER</div>
                    <h1>Reports</h1>
                    <p>See how concerns are handled across university offices.</p>
                </div>

                <form method="get">
                    <select class="rp-month" id="rpMonth" name="month" onchange="this.form.submit()">
                        <?php foreach ($monthOptions as $period): ?>
                        <option value="<?php echo htmlspecialchars($period); ?>" <?php echo $selectedMonth === $period ? 'selected' : ''; ?>><?php echo date('F Y', strtotime($period . '-01')); ?></option>
                        <?php endforeach; ?>
                    </select>
                </form>
            </div>

            <!-- SUMMARY -->
            <div class="rp-stats">
                <div class="rp-stat">
                    <div class="rp-stat-label">Total concerns</div>
                    <h2><?php echo $selectedTotal; ?></h2>
                    <small><?php echo date('F Y', strtotime($monthStart)); ?></small>
                </div>

                <div class="rp-stat">
                    <div class="rp-stat-label">Resolved this month</div>
                    <h2><?php echo $selectedResolved; ?></h2>
                    <small><?php echo $resolvedRate; ?>% resolution rate</small>
                </div>

                <div class="rp-stat">
                    <div class="rp-stat-label">Average resolution</div>
                    <h2><?php echo $resolvedRate; ?><span style="font-size:11px;">%</span></h2>
                    <small>Of concerns in selected month</small>
                </div>

                <div class="rp-stat">
                    <div class="rp-stat-label">Student satisfaction</div>
                    <h2><?php echo $satisfaction; ?>%</h2>
                    <small>Based on feedback ratings</small>
                </div>
            </div>

            <!-- CHARTS -->
            <div class="rp-charts">

                <div class="rp-card">
                    <div class="rp-card-heading">
                        <div>
                            <h2>Monthly concern volume</h2>
                            <p>Submitted and resolved concerns over six months</p>
                        </div>

                        <div class="rp-legend">
                            <span><i class="rp-dot rp-blue"></i> Submitted</span>
                            <span><i class="rp-dot rp-gold"></i> Resolved</span>
                        </div>
                    </div>

                    <div class="rp-chart-area">
                        <canvas id="rpMonthlyChart"></canvas>
                    </div>
                </div>

                <div class="rp-card">
                    <div class="rp-card-heading">
                        <div>
                            <h2>By category</h2>
                            <p>Distribution of submitted cases</p>
                        </div>
                    </div>

                    <div class="rp-donut-area">
                        <div class="rp-donut">
                            <canvas id="rpCategoryChart"></canvas>
                        </div>

                        <div class="rp-category-legend">
                            <?php foreach ($categories as $index => $category): ?>
                            <?php $percentage = $selectedTotal ? round(((int)$category['total'] / $selectedTotal) * 100) : 0; ?>
                            <div class="rp-category-item">
                                <span class="rp-category-name"><i class="rp-dot" style="background:<?php echo ['#214c78','#dfae38','#7899b7','#dce4ec','#70a69a','#a48bc4'][$index % 6]; ?>"></i> <?php echo htmlspecialchars($category['category']); ?></span>
                                <strong><?php echo $percentage; ?>%</strong>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

            </div>

            <!-- OFFICE PERFORMANCE -->
            <div class="rp-card rp-performance">
                <div class="rp-card-heading">
                    <div>
                        <h2>Office performance</h2>
                        <p>Resolution rates and average response time</p>
                    </div>
                </div>

                <div class="rp-office-list">

                    <?php foreach ($officePerformance as $office): ?>
                    <?php $officeRate = (int)$office['total'] ? round(((int)$office['resolved'] / (int)$office['total']) * 100) : 0; ?>
                    <div class="rp-office-row">
                        <span class="rp-office-name"><?php echo htmlspecialchars($office['department_name'] ?: 'Unassigned'); ?></span>
                        <div class="rp-progress"><div class="rp-progress-fill" style="width:<?php echo $officeRate; ?>%"></div></div>
                        <span class="rp-office-percent"><?php echo $officeRate; ?>%</span>
                        <span class="rp-office-days"><?php echo (int)$office['resolved']; ?> resolved</span>
                    </div>
                    <?php endforeach; ?>
                    <?php if (!$officePerformance): ?><div class="rp-office-row"><span>No office data yet.</span></div><?php endif; ?>

                </div>
            </div>

        </section>
    </main>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<script>
    // Sidebar for mobile
    // Monthly submitted and resolved chart
    new Chart(document.getElementById('rpMonthlyChart'), {
        type: 'bar',
        data: {
            labels: <?php echo json_encode($monthlyLabels); ?>,
            datasets: [
                {
                    label: 'Submitted',
                    data: <?php echo json_encode($monthlySubmitted); ?>,
                    backgroundColor: '#214c78',
                    borderRadius: 3,
                    barThickness: 12
                },
                {
                    label: 'Resolved',
                    data: <?php echo json_encode($monthlyResolved); ?>,
                    backgroundColor: '#dfae38',
                    borderRadius: 3,
                    barThickness: 12
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false }
            },
            scales: {
                x: {
                    grid: { display: false },
                    ticks: {
                        color: '#8293a9',
                        font: { size: 9 }
                    }
                },
                y: {
                    beginAtZero: true,
                    grid: { color: '#edf1f5' },
                    ticks: {
                        stepSize: 25,
                        color: '#8293a9',
                        font: { size: 9 }
                    }
                }
            }
        }
    });

    // Category doughnut chart
    new Chart(document.getElementById('rpCategoryChart'), {
        type: 'doughnut',
        data: {
            labels: <?php echo json_encode(array_column($categories, 'category')); ?>,
            datasets: [{
                data: <?php echo json_encode(array_map('intval', array_column($categories, 'total'))); ?>,
                backgroundColor: ['#214c78','#dfae38','#7899b7','#dce4ec','#70a69a','#a48bc4'],
                borderWidth: 0,
                hoverOffset: 5
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '62%',
            plugins: {
                legend: { display: false }
            }
        }
    });
</script>

<script src="../notifications.js"></script>
<script src="../mobile-sidebar.js?v=<?= filemtime(__DIR__ . '/../mobile-sidebar.js') ?>"></script>
</body>
</html>
