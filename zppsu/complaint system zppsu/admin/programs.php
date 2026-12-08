<?php
session_start();
require_once '../db.php';
require_once '../auth.php';
require_once '../student_program_helper.php';
require_login('admin');
ensureStudentProgramsTable($db);

$message = '';
$messageType = 'success';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf();
    $action = $_POST['action'] ?? '';
    $yearCount = filter_input(INPUT_POST, 'year_count', FILTER_VALIDATE_INT);

    if (!in_array($yearCount, [3, 4, 5], true)) {
        $message = 'Choose a program duration of 3, 4, or 5 years.';
        $messageType = 'error';
    } elseif ($action === 'add') {
        $programName = trim($_POST['program_name'] ?? '');
        if ($programName === '' || mb_strlen($programName) > 100) {
            $message = 'Enter a program name of 1 to 100 characters.';
            $messageType = 'error';
        } elseif (studentProgramIsFixedThreeYear($programName) && $yearCount !== 3) {
            $message = 'DT and Diploma in Technology programs are three years.';
            $messageType = 'error';
        } else {
            $statement = mysqli_prepare($db, 'INSERT INTO academic_programs (program_name, year_count) VALUES (?, ?)');
            mysqli_stmt_bind_param($statement, 'si', $programName, $yearCount);
            if (mysqli_stmt_execute($statement)) {
                $message = 'Program added successfully.';
            } else {
                $message = mysqli_stmt_errno($statement) === 1062
                    ? 'A program with that name already exists.'
                    : 'Unable to add the program. Please try again.';
                $messageType = 'error';
            }
            mysqli_stmt_close($statement);
        }
    } elseif ($action === 'update') {
        $programId = filter_input(INPUT_POST, 'program_id', FILTER_VALIDATE_INT);
        if (!$programId) {
            $message = 'Select a valid program.';
            $messageType = 'error';
        } else {
            $programCheck = mysqli_prepare($db, 'SELECT program_name FROM academic_programs WHERE id = ? LIMIT 1');
            mysqli_stmt_bind_param($programCheck, 'i', $programId);
            mysqli_stmt_execute($programCheck);
            $selectedProgram = mysqli_fetch_assoc(mysqli_stmt_get_result($programCheck));
            mysqli_stmt_close($programCheck);

            if (!$selectedProgram) {
                $message = 'The selected program no longer exists.';
                $messageType = 'error';
            } elseif (studentProgramIsFixedThreeYear($selectedProgram['program_name']) && $yearCount !== 3) {
                $message = 'DT and Diploma in Technology programs are three years.';
                $messageType = 'error';
            } else {
                $studentsAtInvalidLevel = false;
                for ($year = $yearCount + 1; $year <= 5; $year++) {
                    $yearLevel = $year . 'th Year';
                    $studentCheck = mysqli_prepare($db, 'SELECT COUNT(*) FROM users WHERE course = ? AND year_level = ?');
                    mysqli_stmt_bind_param($studentCheck, 'ss', $selectedProgram['program_name'], $yearLevel);
                    mysqli_stmt_execute($studentCheck);
                    $studentCount = (int)mysqli_fetch_row(mysqli_stmt_get_result($studentCheck))[0];
                    mysqli_stmt_close($studentCheck);
                    if ($studentCount > 0) {
                        $studentsAtInvalidLevel = true;
                        break;
                    }
                }
                if ($studentsAtInvalidLevel) {
                    $message = 'The duration cannot be reduced while students are registered above the new year limit.';
                    $messageType = 'error';
                } else {
                    $statement = mysqli_prepare($db, 'UPDATE academic_programs SET year_count = ? WHERE id = ?');
                    mysqli_stmt_bind_param($statement, 'ii', $yearCount, $programId);
                    if (mysqli_stmt_execute($statement)) {
                        $message = 'Program duration saved successfully.';
                    } else {
                        $message = 'Unable to update the program duration. Please try again.';
                        $messageType = 'error';
                    }
                    mysqli_stmt_close($statement);
                }
            }
        }
    } else {
        $message = 'Choose a valid program action.';
        $messageType = 'error';
    }
}

$programs = getStudentPrograms($db);
function ph($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Academic Programs | Admin</title>
    <link rel="stylesheet" href="admin.css">
    <style>
        .program-actions{padding:28px 36px}.program-actions h1{font-size:25px;margin:0}.program-actions p{font-size:12px;color:#8493a5}
        .program-card{margin:0 36px 22px;background:#fff;border:1px solid #e6ebf1;border-radius:12px;overflow:hidden}
        .program-card-head{padding:19px 22px;border-bottom:1px solid #edf0f4}.program-card-head h2{font-size:14px;margin:0 0 5px}.program-card-head p{font-size:11px;color:#8493a5;margin:0}
        .program-card-body{padding:20px 22px}.program-add-form{display:grid;grid-template-columns:minmax(200px,1fr) 170px auto;gap:10px;align-items:end}
        .program-field label{display:block;font-size:10px;color:#526983;font-weight:700;margin-bottom:7px}.program-field input,.program-field select{width:100%;height:39px;border:1px solid #dce4ec;border-radius:8px;padding:0 10px;background:#fff;color:#29415d;font:inherit;font-size:11px}
        .program-button{height:39px;border:0;border-radius:8px;background:#173b60;color:#fff;padding:0 15px;font-size:11px;font-weight:700;cursor:pointer}
        .program-message{margin:0 36px 16px;padding:11px 14px;border-radius:8px;font-size:12px}.program-message.success{background:#eef9f3;color:#287a59}.program-message.error{background:#fff0ef;color:#a93226}
        .program-table{width:100%;border-collapse:collapse}.program-table th,.program-table td{padding:12px 14px;text-align:left;border-bottom:1px solid #edf0f4;font-size:11px}.program-table th{color:#8493a5;background:#f8fafc;font-size:9px;letter-spacing:.7px}.program-table td{color:#526983}.program-update-form{display:flex;gap:8px;align-items:center}.program-update-form select{height:34px;border:1px solid #dce4ec;border-radius:7px;padding:0 8px;color:#526983}
        @media(max-width:700px){.program-actions{padding:23px 18px}.program-card,.program-message{margin-left:18px;margin-right:18px}.program-add-form{grid-template-columns:1fr}.program-card-body{padding:16px}.program-update-form{align-items:flex-start;flex-direction:column}}
    </style>
</head>
<body class="admin-page">
<div class="admin-shell">
    <aside class="admin-sidebar" id="adminSidebar">
        <a class="brand" href="dashboard.php"><img src="../user/img/logo.jpg" alt="ZPPSU logo"><span><strong>COMPLAINT AND FEEDBACK</strong><small>Your complaints and feedback are heard.</small></span></a>
        <div class="nav-caption">WORKSPACE</div>
        <nav class="side-nav">
            <a class="nav-link" href="dashboard.php"><span class="nav-icon">▦</span>Overview</a>
            <a class="nav-link" href="complaints.php"><span class="nav-icon">▤</span>Complaints &amp; Inquiries</a>
            <a class="nav-link" href="feedback.php"><span class="nav-icon">✳</span>Feedback</a>
            <a class="nav-link" href="analytics.php"><span class="nav-icon">▥</span>Analytics</a>
            <a class="nav-link" href="activity.php"><span class="nav-icon">◷</span>Recent Activity</a>
        </nav>
        <div class="nav-caption nav-caption-spaced">SYSTEM</div>
        <nav class="side-nav">
            <a class="nav-link" href="people.php"><span class="nav-icon">♙</span>User Management</a>
            <a class="nav-link" href="departments.php"><span class="nav-icon">▦</span>Departments</a>
            <a class="nav-link" href="categories.php"><span class="nav-icon">▧</span>Complaint Categories</a>
            <a class="nav-link active" href="programs.php"><span class="nav-icon">▤</span>Academic Programs</a>
            <a class="nav-link" href="settings.php"><span class="nav-icon">⚙</span>Settings</a>
        </nav>
    </aside>
    <main class="admin-main">
        <header class="topbar"><div class="topbar-left"><button class="mobile-menu" id="mobileMenu" type="button" aria-label="Open navigation">☰</button><div><span class="top-eyebrow">ADMINISTRATION</span><strong>Academic Programs</strong></div></div></header>
        <div class="program-actions"><h1>Academic Programs</h1><p>Manage the programs and year-level limits shown during student registration.</p></div>
        <?php if ($message !== ''): ?><div class="program-message <?php echo ph($messageType); ?>" role="status"><?php echo ph($message); ?></div><?php endif; ?>
        <section class="program-card">
            <div class="program-card-head"><h2>Add a program</h2><p>Program options are loaded from this list, not hard-coded into registration.</p></div>
            <div class="program-card-body">
                <form class="program-add-form" method="post">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="add">
                    <div class="program-field"><label for="programName">Program name</label><input id="programName" name="program_name" maxlength="100" required></div>
                    <div class="program-field"><label for="programYears">Program duration</label><select id="programYears" name="year_count" required><option value="3">3 years</option><option value="4" selected>4 years</option><option value="5">5 years</option></select></div>
                    <button class="program-button" type="submit">Add program</button>
                </form>
            </div>
        </section>
        <section class="program-card">
            <div class="program-card-head"><h2>Programs available for registration</h2><p>Existing student program names were retained and imported automatically.</p></div>
            <div class="table-scroll"><table class="program-table"><thead><tr><th>PROGRAM</th><th>YEAR LEVEL LIMIT</th><th>UPDATE</th></tr></thead><tbody>
                <?php foreach ($programs as $program): ?>
                    <?php $lastYear = (int)$program['year_count']; $lastSuffix = $lastYear === 3 ? 'rd' : 'th'; ?>
                    <tr><td><strong><?php echo ph($program['program_name']); ?></strong></td><td>1st–<?php echo $lastYear . $lastSuffix; ?> Year</td><td>
                        <form class="program-update-form" method="post">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="update">
                            <input type="hidden" name="program_id" value="<?php echo (int)$program['id']; ?>">
                            <?php if (studentProgramIsFixedThreeYear($program['program_name'])): ?>
                                <span>3 years (fixed)</span>
                            <?php else: ?>
                                <select name="year_count" aria-label="Duration for <?php echo ph($program['program_name']); ?>">
                                    <?php for ($years = 3; $years <= 5; $years++): ?><option value="<?php echo $years; ?>" <?php echo $years === $program['year_count'] ? 'selected' : ''; ?>><?php echo $years; ?> years</option><?php endfor; ?>
                                </select>
                                <button class="program-button" type="submit">Save duration</button>
                            <?php endif; ?>
                        </form>
                    </td></tr>
                <?php endforeach; ?>
            </tbody></table></div>
        </section>
    </main>
</div>
<script src="admin.js"></script>
</body>
</html>
