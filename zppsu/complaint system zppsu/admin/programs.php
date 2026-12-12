<?php
session_start();
require_once '../db.php';
require_once '../auth.php';
require_once '../student_program_helper.php';
require_login('admin');
ensureStudentProgramsTable($db);

$message = '';
$messageType = 'success';
$showProgramForm = false;
$showProgramEditId = 0;
if (isset($_SESSION['program_management_flash'])) {
    $flash = $_SESSION['program_management_flash'];
    $message = $flash['message'];
    $messageType = $flash['type'];
    $showProgramForm = !empty($flash['show_add']);
    $showProgramEditId = (int)($flash['edit_id'] ?? 0);
    unset($_SESSION['program_management_flash']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $programName = trim($_POST['program_name'] ?? '');
        $collegeName = trim($_POST['college_name'] ?? '');
        if ($programName === '' || mb_strlen($programName) > 100) {
            $message = 'Enter a program name of 1 to 100 characters.';
            $messageType = 'error';
        } elseif ($collegeName === '' || mb_strlen($collegeName) > 150) {
            $message = 'Enter a college name of 1 to 150 characters.';
            $messageType = 'error';
        } else {
            $yearCount = studentProgramYearCountForCollege($collegeName, $programName);
            ensureStudentCollege($db, $collegeName);
            $statement = mysqli_prepare($db, 'INSERT INTO academic_programs (program_name, college_name, year_count) VALUES (?, ?, ?)');
            mysqli_stmt_bind_param($statement, 'ssi', $programName, $collegeName, $yearCount);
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
    } elseif ($action === 'edit') {
        $programId = filter_input(INPUT_POST, 'program_id', FILTER_VALIDATE_INT);
        $programName = trim($_POST['program_name'] ?? '');
        $collegeName = trim($_POST['college_name'] ?? '');
        if (!$programId || $programId <= 0) {
            $message = 'Select a valid program.';
            $messageType = 'error';
        } elseif ($programName === '' || mb_strlen($programName) > 100) {
            $message = 'Enter a program name of 1 to 100 characters.';
            $messageType = 'error';
        } elseif ($collegeName === '' || mb_strlen($collegeName) > 150) {
            $message = 'Enter a college name of 1 to 150 characters.';
            $messageType = 'error';
        } else {
            $duplicate = mysqli_prepare($db, 'SELECT id FROM academic_programs WHERE program_name = ? AND id <> ? LIMIT 1');
            mysqli_stmt_bind_param($duplicate, 'si', $programName, $programId);
            mysqli_stmt_execute($duplicate);
            $duplicateProgram = mysqli_fetch_assoc(mysqli_stmt_get_result($duplicate));
            mysqli_stmt_close($duplicate);
            if ($duplicateProgram) {
                $message = 'A program with that name already exists.';
                $messageType = 'error';
            } else {
                $yearCount = studentProgramYearCountForCollege($collegeName, $programName);
                mysqli_begin_transaction($db);
                try {
                    $programCheck = mysqli_prepare($db, 'SELECT program_name, year_count FROM academic_programs WHERE id = ? LIMIT 1 FOR UPDATE');
                    mysqli_stmt_bind_param($programCheck, 'i', $programId);
                    mysqli_stmt_execute($programCheck);
                    $selectedProgram = mysqli_fetch_assoc(mysqli_stmt_get_result($programCheck));
                    mysqli_stmt_close($programCheck);

                    if (!$selectedProgram) {
                        throw new RuntimeException('The selected program no longer exists.');
                    }

                    for ($year = $yearCount + 1; $year <= 5; $year++) {
                        $suffix = $year === 3 ? 'rd' : ($year === 2 ? 'nd' : ($year === 1 ? 'st' : 'th'));
                        $yearLevel = $year . $suffix . ' Year';
                        $studentCheck = mysqli_prepare($db, 'SELECT COUNT(*) FROM users WHERE course = ? AND year_level = ?');
                        mysqli_stmt_bind_param($studentCheck, 'ss', $selectedProgram['program_name'], $yearLevel);
                        mysqli_stmt_execute($studentCheck);
                        $studentCount = (int)mysqli_fetch_row(mysqli_stmt_get_result($studentCheck))[0];
                        mysqli_stmt_close($studentCheck);
                        if ($studentCount > 0) {
                            throw new RuntimeException('The duration cannot be reduced while students are registered above the new year limit.');
                        }
                    }

                    ensureStudentCollege($db, $collegeName);
                    $update = mysqli_prepare($db, 'UPDATE academic_programs SET program_name = ?, college_name = ?, year_count = ? WHERE id = ?');
                    mysqli_stmt_bind_param($update, 'ssii', $programName, $collegeName, $yearCount, $programId);
                    if (!mysqli_stmt_execute($update)) {
                        throw new RuntimeException('Unable to update the academic program.');
                    }
                    mysqli_stmt_close($update);

                    if ($programName !== $selectedProgram['program_name']) {
                        $updateStudents = mysqli_prepare($db, 'UPDATE users SET course = ? WHERE course = ?');
                        mysqli_stmt_bind_param($updateStudents, 'ss', $programName, $selectedProgram['program_name']);
                        if (!mysqli_stmt_execute($updateStudents)) {
                            throw new RuntimeException('Unable to update students assigned to the renamed program.');
                        }
                        mysqli_stmt_close($updateStudents);
                    }
                    mysqli_commit($db);
                    $message = 'Academic program updated successfully.';
                } catch (Throwable $error) {
                    mysqli_rollback($db);
                    error_log('Academic program update failed: ' . $error->getMessage());
                    $message = $error instanceof RuntimeException
                        ? $error->getMessage()
                        : 'Unable to update the academic program. Please try again.';
                    $messageType = 'error';
                }
            }
        }
    } elseif ($action === 'delete') {
        $programId = filter_input(INPUT_POST, 'program_id', FILTER_VALIDATE_INT);
        if (!$programId || $programId <= 0) {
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
            } else {
                $studentCount = mysqli_prepare($db, 'SELECT COUNT(*) FROM users WHERE course = ?');
                mysqli_stmt_bind_param($studentCount, 's', $selectedProgram['program_name']);
                mysqli_stmt_execute($studentCount);
                $enrolledCount = (int)mysqli_fetch_row(mysqli_stmt_get_result($studentCount))[0];
                mysqli_stmt_close($studentCount);
                if ($enrolledCount > 0) {
                    $message = 'This program cannot be deleted while ' . $enrolledCount . ' student(s) are enrolled.';
                    $messageType = 'error';
                } else {
                    $delete = mysqli_prepare($db, 'DELETE FROM academic_programs WHERE id = ?');
                    mysqli_stmt_bind_param($delete, 'i', $programId);
                    if (mysqli_stmt_execute($delete)) {
                        $message = 'Unused academic program deleted.';
                    } else {
                        $message = 'Unable to delete the academic program.';
                        $messageType = 'error';
                    }
                    mysqli_stmt_close($delete);
                }
            }
        }
    } else {
        $message = 'Choose a valid program action.';
        $messageType = 'error';
    }

    $_SESSION['program_management_flash'] = [
        'type' => $messageType,
        'message' => $message,
        'show_add' => $action === 'add' && $messageType === 'error',
        'edit_id' => $action === 'edit' && $messageType === 'error' ? (int)($_POST['program_id'] ?? 0) : 0
    ];
    header('Location: programs.php');
    exit;
}

$programs = getStudentPrograms($db, true);
$colleges = getStudentColleges($db);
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
    <link rel="stylesheet" href="management-actions.css">
    <style>
        .program-actions{padding:28px 36px;display:flex;justify-content:space-between;align-items:center;gap:16px}.program-actions h1{font-size:25px;margin:0}.program-actions p{font-size:12px;color:#8493a5}
        .program-toggle-button{height:40px;border:0;border-radius:8px;background:#173b60;color:#fff;padding:0 15px;font-size:11px;font-weight:700;cursor:pointer}
        .program-card{margin:0 36px 22px;background:#fff;border:1px solid #e6ebf1;border-radius:12px;overflow:hidden}
        .program-card-head{padding:19px 22px;border-bottom:1px solid #edf0f4}.program-card-head h2{font-size:14px;margin:0 0 5px}.program-card-head p{font-size:11px;color:#8493a5;margin:0}
        .program-card-body{padding:20px 22px}.program-add-form{display:grid;grid-template-columns:minmax(180px,1fr) minmax(240px,1fr) auto;gap:10px;align-items:end}
        .program-field label{display:block;font-size:10px;color:#526983;font-weight:700;margin-bottom:7px}.program-field input,.program-field select{width:100%;height:39px;border:1px solid #dce4ec;border-radius:8px;padding:0 10px;background:#fff;color:#29415d;font:inherit;font-size:11px}
        .program-button{height:39px;border:0;border-radius:8px;background:#173b60;color:#fff;padding:0 15px;font-size:11px;font-weight:700;cursor:pointer}
        .program-table{width:100%;border-collapse:collapse}.program-table th,.program-table td{padding:12px 14px;text-align:left;border-bottom:1px solid #edf0f4;font-size:11px}.program-table th{color:#8493a5;background:#f8fafc;font-size:9px;letter-spacing:.7px}.program-table td{color:#526983}
        @media(max-width:700px){.program-actions{padding:23px 18px;align-items:flex-start;flex-direction:column}.program-card{margin-left:18px;margin-right:18px}.program-add-form{grid-template-columns:1fr}.program-card-body{padding:16px}}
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
        <div class="program-actions"><div><h1>Academic Programs</h1><p>Manage programs and colleges. Student year levels are derived automatically from the college/program type.</p></div><button class="program-toggle-button" type="button" data-toggle-target="addProgramPanel" data-open-label="Close form" data-close-label="+ Add program" aria-controls="addProgramPanel" aria-expanded="<?php echo $showProgramForm ? 'true' : 'false'; ?>"><?php echo $showProgramForm ? 'Close form' : '+ Add program'; ?></button></div>
        <datalist id="collegeOptions"><?php foreach ($colleges as $college): ?><option value="<?php echo ph($college); ?>"><?php endforeach; ?></datalist>
        <section class="program-card" id="addProgramPanel" <?php echo $showProgramForm ? '' : 'hidden'; ?>>
            <div class="program-card-head"><h2>Add a program</h2><p>Year levels are automatic: bachelor programs 4 years, DTE associate programs 2, DTE diplomas 3, and SHS 2.</p></div>
            <div class="program-card-body">
                <form class="program-add-form" method="post">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="add">
                    <div class="program-field"><label for="programCollege">College / school / department</label><input id="programCollege" name="college_name" list="collegeOptions" maxlength="150" required></div>
                    <div class="program-field"><label for="programName">Program name</label><input id="programName" name="program_name" maxlength="100" required></div>
                    <button class="program-button" type="submit">Add program</button>
                </form>
            </div>
        </section>
        <section class="program-card">
            <div class="program-card-head"><h2>Programs available for registration</h2><p>All configured programs appear in registration with their college shown; year levels are calculated automatically.</p></div>
            <div class="table-scroll"><table class="program-table"><thead><tr><th>PROGRAM</th><th>COLLEGE</th><th>AVAILABLE YEARS</th><th>ACTIONS</th></tr></thead><tbody>
                <?php foreach ($programs as $program): ?>
                    <?php $lastYear = (int)$program['year_count']; $lastSuffix = $lastYear === 1 ? 'st' : ($lastYear === 2 ? 'nd' : ($lastYear === 3 ? 'rd' : 'th')); ?>
                    <?php
                    $studentUsage = mysqli_prepare($db, 'SELECT COUNT(*) FROM users WHERE course = ?');
                    mysqli_stmt_bind_param($studentUsage, 's', $program['program_name']);
                    mysqli_stmt_execute($studentUsage);
                    $enrolledCount = (int)mysqli_fetch_row(mysqli_stmt_get_result($studentUsage))[0];
                    mysqli_stmt_close($studentUsage);
                    ?>
                    <tr><td><strong><?php echo ph($program['program_name']); ?></strong></td><td><?php echo ph($program['college_name']); ?></td><td>1st–<?php echo $lastYear . $lastSuffix; ?> Year</td>
                        <td>
                            <div class="management-action-buttons">
                                <button class="management-action-button" type="button" data-edit-target="editProgram<?php echo (int)$program['id']; ?>" <?php echo $showProgramEditId === (int)$program['id'] ? 'hidden' : ''; ?>>Edit</button>
                                <form method="post" data-confirmation-title="Delete academic program?" data-confirmation-message="This permanently deletes the program. Programs with enrolled students cannot be deleted." data-confirmation-label="Delete">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="program_id" value="<?php echo (int)$program['id']; ?>">
                                    <button class="management-action-button danger" type="submit" <?php echo $enrolledCount > 0 ? 'disabled title="This program has enrolled students"' : ''; ?>>Delete</button>
                                </form>
                            </div>
                            <form id="editProgram<?php echo (int)$program['id']; ?>" class="management-entity-form" method="post" role="dialog" aria-modal="false" aria-labelledby="editProgramTitle<?php echo (int)$program['id']; ?>" <?php echo $showProgramEditId === (int)$program['id'] ? '' : 'hidden'; ?>>
                                <div class="management-edit-toast-heading"><strong id="editProgramTitle<?php echo (int)$program['id']; ?>">Edit academic program</strong><span>Change its name or college. Year levels update automatically.</span></div>
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="edit">
                                <input type="hidden" name="program_id" value="<?php echo (int)$program['id']; ?>">
                                <label class="management-edit-field">College / school / department<input name="college_name" list="collegeOptions" value="<?php echo ph($program['college_name']); ?>" maxlength="150" required></label>
                                <label class="management-edit-field">Program name<input name="program_name" value="<?php echo ph($program['program_name']); ?>" maxlength="100" required></label>
                                <span>Year levels: 1st–<?php echo $lastYear . $lastSuffix; ?> Year (automatic)</span>
                                <div class="management-edit-actions"><button class="management-action-button" type="button" data-edit-cancel>Cancel</button><button class="management-action-button" type="submit">Save changes</button></div>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody></table></div>
        </section>
    </main>
</div>
<?php if ($message !== ''): ?><div class="management-result-toast <?php echo ph($messageType); ?>" role="status"><?php echo ph($message); ?></div><?php endif; ?>
<?php require __DIR__ . '/management_confirmation.php'; ?>
<script src="admin.js"></script>
</body>
</html>
