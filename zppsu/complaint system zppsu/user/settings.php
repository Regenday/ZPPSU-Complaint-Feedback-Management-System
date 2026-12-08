
<?php
session_start();
require_once '../db.php';
require_once '../auth.php';
require_once '../student_program_helper.php';
require_once '../user_settings_helper.php';

require_login('student');
ensureStudentProgramsTable($db);
$programs = getStudentPrograms($db);
ensureUserSettingsSchema($db);
$userId = (int)$_SESSION['user_id'];
$settingsMessage = '';
$settingsError = '';
$activePanel = 'profile';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf();
    $action = $_POST['action'] ?? '';
    $activePanel = $action === 'password' ? 'security' : ($action === 'notifications' ? 'notifications' : 'profile');

    if ($action === 'profile') {
        $fullName = trim($_POST['full_name'] ?? '');
        $newUsername = trim($_POST['username'] ?? '');
        $studentNumber = trim($_POST['student_number'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $course = trim($_POST['course'] ?? '');
        $yearLevel = trim($_POST['year_level'] ?? '');
        $section = trim($_POST['section'] ?? '');
        $phoneNumber = trim($_POST['phone_number'] ?? '');

        if ($fullName === '' || $newUsername === '' || $studentNumber === '' || $email === '' || $course === '' || $yearLevel === '' || $section === '' || $phoneNumber === '') {
            $settingsError = 'Please complete all profile fields.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $settingsError = 'Please enter a valid email address.';
        } elseif (!studentProgramIsConfigured($db, $course) || !in_array($yearLevel, studentProgramYearLevels($course, $db), true)) {
            $settingsError = 'Please select a year level applicable to your program.';
        } else {
            $duplicate = mysqli_prepare(
                $db,
                'SELECT id FROM users WHERE id <> ? AND (student_number = ? OR username = ? OR email = ?) LIMIT 1'
            );
            mysqli_stmt_bind_param($duplicate, 'isss', $userId, $studentNumber, $newUsername, $email);
            mysqli_stmt_execute($duplicate);
            $existing = mysqli_fetch_assoc(mysqli_stmt_get_result($duplicate));
            mysqli_stmt_close($duplicate);

            if ($existing) {
                $settingsError = 'Student number, username, or email is already in use.';
            } else {
                $update = mysqli_prepare(
                    $db,
                    "UPDATE users SET full_name = ?, username = ?, student_number = ?, email = ?,
                     course = ?, year_level = ?, section = ?, phone_number = ?
                     WHERE id = ? AND role = 'student'"
                );
                mysqli_stmt_bind_param(
                    $update,
                    'ssssssssi',
                    $fullName,
                    $newUsername,
                    $studentNumber,
                    $email,
                    $course,
                    $yearLevel,
                    $section,
                    $phoneNumber,
                    $userId
                );
                if (mysqli_stmt_execute($update)) {
                    $_SESSION['full_name'] = $fullName;
                    $_SESSION['username'] = $newUsername;
                    $_SESSION['course'] = $course;
                    $_SESSION['year_level'] = $yearLevel;
                    $_SESSION['section'] = $section;
                    $settingsMessage = 'Profile information saved successfully.';
                } else {
                    $settingsError = 'Unable to save profile information. Please try again.';
                }
                mysqli_stmt_close($update);
            }
        }
    } elseif ($action === 'password') {
        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';
        $passwordQuery = mysqli_prepare($db, 'SELECT password FROM users WHERE id = ? AND role = ? LIMIT 1');
        $role = (string)$_SESSION['role'];
        mysqli_stmt_bind_param($passwordQuery, 'is', $userId, $role);
        mysqli_stmt_execute($passwordQuery);
        $account = mysqli_fetch_assoc(mysqli_stmt_get_result($passwordQuery));
        mysqli_stmt_close($passwordQuery);

        $storedPassword = (string)($account['password'] ?? '');
        $passwordMatches = password_get_info($storedPassword)['algo'] === 0
            ? hash_equals($storedPassword, $currentPassword)
            : password_verify($currentPassword, $storedPassword);

        if (!$account || !$passwordMatches) {
            $settingsError = 'The current password is incorrect.';
        } elseif (strlen($newPassword) < 8 || $newPassword !== $confirmPassword) {
            $settingsError = 'New passwords must match and contain at least 8 characters.';
        } else {
            $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
            $update = mysqli_prepare($db, 'UPDATE users SET password = ? WHERE id = ?');
            mysqli_stmt_bind_param($update, 'si', $hashedPassword, $userId);
            if (mysqli_stmt_execute($update)) {
                $settingsMessage = 'Password updated successfully.';
            } else {
                $settingsError = 'Unable to update your password. Please try again.';
            }
            mysqli_stmt_close($update);
        }
    } elseif ($action === 'notifications') {
        $preferences = [
            'complaint_updates' => isset($_POST['complaint_updates']) ? 1 : 0,
            'complaint_responses' => isset($_POST['complaint_responses']) ? 1 : 0,
            'feedback_updates' => isset($_POST['feedback_updates']) ? 1 : 0,
            'email_notifications' => isset($_POST['email_notifications']) ? 1 : 0
        ];
        $check = mysqli_prepare($db, 'SELECT user_id FROM user_settings WHERE user_id = ? LIMIT 1');
        mysqli_stmt_bind_param($check, 'i', $userId);
        mysqli_stmt_execute($check);
        $settingsExist = mysqli_fetch_assoc(mysqli_stmt_get_result($check));
        mysqli_stmt_close($check);

        if ($settingsExist) {
            $save = mysqli_prepare(
                $db,
                'UPDATE user_settings SET complaint_updates = ?, complaint_responses = ?,
                 feedback_updates = ?, email_notifications = ? WHERE user_id = ?'
            );
            mysqli_stmt_bind_param(
                $save,
                'iiiii',
                $preferences['complaint_updates'],
                $preferences['complaint_responses'],
                $preferences['feedback_updates'],
                $preferences['email_notifications'],
                $userId
            );
        } else {
            $save = mysqli_prepare(
                $db,
                'INSERT INTO user_settings
                 (complaint_updates, complaint_responses, feedback_updates, email_notifications, user_id)
                 VALUES (?, ?, ?, ?, ?)'
            );
            mysqli_stmt_bind_param(
                $save,
                'iiiii',
                $preferences['complaint_updates'],
                $preferences['complaint_responses'],
                $preferences['feedback_updates'],
                $preferences['email_notifications'],
                $userId
            );
        }
        if (mysqli_stmt_execute($save)) {
            $settingsMessage = 'Notification preferences saved successfully.';
        } else {
            $settingsError = 'Unable to save notification preferences. Please try again.';
        }
        mysqli_stmt_close($save);
    } else {
        $settingsError = 'Please select a valid settings action.';
    }
}

$accountQuery = mysqli_prepare(
    $db,
    'SELECT full_name, username, student_number, email, course, year_level, section, phone_number
     FROM users WHERE id = ? AND role = ? LIMIT 1'
);
$studentRole = 'student';
mysqli_stmt_bind_param($accountQuery, 'is', $userId, $studentRole);
mysqli_stmt_execute($accountQuery);
$account = mysqli_fetch_assoc(mysqli_stmt_get_result($accountQuery));
mysqli_stmt_close($accountQuery);
if (!$account) {
    http_response_code(404);
    exit('Student account could not be found.');
}

$settingsQuery = mysqli_prepare(
    $db,
    'SELECT complaint_updates, complaint_responses, feedback_updates, email_notifications
     FROM user_settings WHERE user_id = ? LIMIT 1'
);
mysqli_stmt_bind_param($settingsQuery, 'i', $userId);
mysqli_stmt_execute($settingsQuery);
$savedPreferences = mysqli_fetch_assoc(mysqli_stmt_get_result($settingsQuery));
mysqli_stmt_close($settingsQuery);
$savedPreferences = $savedPreferences ?: [
    'complaint_updates' => 1,
    'complaint_responses' => 1,
    'feedback_updates' => 0,
    'email_notifications' => 0
];

$username = $account['username'];
$initials = strtoupper(substr($username, 0, 1)) . 'S';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Settings | Complaint and Feedback System</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="css/style.css">

<style>
.st-page {font-family:Inter,sans-serif;background:#f3f5f8;color:#142f50;min-height:100vh}
.st-page * {box-sizing:border-box}
.st-sidebar {position:fixed;inset:0 auto 0 0;width:250px;background:#122e50;color:white;padding:27px 18px 20px;z-index:100;display:flex;flex-direction:column;overflow-y:auto}
.st-brand {display:flex;align-items:center;gap:13px;padding:0 10px;margin-bottom:42px}
.st-logo {width:42px;height:42px;object-fit:contain;border-radius:50%;flex-shrink:0}
.st-brand h2 {font-size:18px;letter-spacing:1px;margin:0 0 5px}
.st-brand span {color:#91a6bf;font-size:9px;letter-spacing:1.5px;font-weight:700}
.st-menu-label {color:#7189a5;font-size:9px;font-weight:800;letter-spacing:1.4px;padding:0 14px;margin-bottom:13px}
.st-nav {display:flex;flex-direction:column;gap:5px}
.st-nav a {display:flex;align-items:center;gap:13px;padding:14px 13px;min-height:45px;border-radius:9px;text-decoration:none;color:#b6c5d7;font-size:12px;font-weight:600}
.st-nav a:hover,.st-nav a.active {background:#294566;color:white}
.st-nav a.active {border-left:3px solid #edb936;padding-left:10px}
.st-nav-icon {width:20px;font-size:18px;text-align:center}
.st-support-label {margin-top:34px}
.st-help-box {margin-top:auto;padding:17px;border:1px solid #36516f;background:rgba(255,255,255,.055);border-radius:13px}
.st-help-box h4 {font-size:12px;margin:0 0 8px}
.st-help-box p {font-size:10px;color:#9eb0c5;line-height:1.7;margin:0}
.st-help-icon {width:33px;height:33px;display:grid;place-items:center;color:#eab73d;background:#344d68;border-radius:9px;margin-bottom:14px}
.st-main {margin-left:250px;min-height:100vh}
.st-topbar {height:70px;background:white;border-bottom:1px solid #e0e6ed;display:flex;align-items:center;justify-content:space-between;padding:0 34px;position:sticky;top:0;z-index:50}
.st-top-title span {display:block;font-size:9px;color:#899bb0;letter-spacing:.8px;font-weight:700;margin-bottom:5px}
.st-top-title h3 {font-size:14px;margin:0}
.st-top-right {display:flex;align-items:center;gap:13px}
.st-search {width:250px;height:39px;border:1px solid #dce4ec;border-radius:9px;display:flex;align-items:center;gap:10px;padding:0 12px;color:#8294a9}
.st-search input {width:100%;min-width:0;border:0;outline:0;font-family:inherit;font-size:10px}
.st-notify {width:39px;height:39px;border:1px solid #dce4ec;border-radius:9px;background:white;color:#425c7b;font-size:18px}
.st-avatar {width:38px;height:38px;border-radius:9px;display:grid;place-items:center;background:#31577f;color:white;font-size:10px;font-weight:700}
.st-user {display:flex;flex-direction:column;gap:4px}
.st-user strong {font-size:10px}
.st-user span {color:#8a9bb0;font-size:8px}
.st-toggle {display:none}
.st-content {max-width:1250px;margin:auto;padding:35px 33px}
.st-heading {margin-bottom:25px}
.st-eyebrow {color:#b17b17;font-size:9px;letter-spacing:1.4px;font-weight:800;margin-bottom:10px}
.st-heading h1 {font-size:30px;font-weight:500;letter-spacing:-1px;margin:0 0 8px}
.st-heading p {font-size:12px;color:#8293a9;margin:0}
.st-layout {display:grid;grid-template-columns:210px minmax(0,1fr);gap:18px;align-items:start}
.st-tabs {background:white;border:1px solid #dce4ec;border-radius:12px;padding:9px;display:flex;flex-direction:column;gap:5px}
.st-tab {text-align:left;border:0;background:white;padding:13px 12px;border-radius:8px;color:#60758e;font-family:inherit;font-size:10px;font-weight:600;cursor:pointer}
.st-tab:hover,.st-tab.active {background:#edf3f8;color:#173b60}
.st-panel {display:none}
.st-panel.active {display:block}
.st-card {background:white;border:1px solid #dce4ec;border-radius:12px;margin-bottom:17px;overflow:hidden}
.st-card-head {padding:21px 23px;border-bottom:1px solid #e9edf2}
.st-card-head h2 {font-size:14px;margin:0 0 7px}
.st-card-head p {font-size:9px;color:#8b9cb0;margin:0}
.st-card-body {padding:23px}
.st-profile {display:flex;align-items:center;gap:15px;margin-bottom:25px}
.st-profile-avatar {width:58px;height:58px;border-radius:14px;background:#31577f;color:white;display:grid;place-items:center;font-size:17px;font-weight:700}
.st-profile-info strong {display:block;font-size:12px;margin-bottom:5px}
.st-profile-info span {font-size:9px;color:#8b9cb0}
.st-fields {display:grid;grid-template-columns:1fr 1fr;gap:17px}
.st-field {margin-bottom:3px}
.st-field label {display:block;font-size:9px;font-weight:700;color:#526983;margin-bottom:8px}
.st-field input,.st-field select {width:100%;height:42px;border:1px solid #dce4ec;border-radius:8px;background:#fbfcfd;padding:0 12px;font-family:inherit;font-size:10px;color:#29415d;outline:none}
.st-field input:focus,.st-field select:focus {border-color:#31577f}
.st-field input:disabled {background:#f0f3f6;color:#8797a9}
.st-button {border:0;border-radius:8px;background:#142f51;color:white;padding:12px 18px;font-family:inherit;font-size:10px;font-weight:700;cursor:pointer}
.st-button:hover {background:#294b70}
.st-button.secondary {background:white;border:1px solid #dce4ec;color:#526983}
.st-actions {display:flex;gap:10px;margin-top:20px;flex-wrap:wrap}
.st-setting-row {display:flex;align-items:center;justify-content:space-between;gap:15px;padding:17px 0;border-bottom:1px solid #edf0f4}
.st-setting-row:last-child {border-bottom:0}
.st-setting-row strong {display:block;font-size:10px;margin-bottom:5px}
.st-setting-row p {font-size:9px;color:#8b9cb0;margin:0;line-height:1.5}
.st-switch {position:relative;width:38px;height:21px;flex-shrink:0}
.st-switch input {opacity:0;width:0;height:0}
.st-slider {position:absolute;inset:0;background:#cbd5df;border-radius:20px;cursor:pointer;transition:.2s}
.st-slider:before {content:"";position:absolute;width:15px;height:15px;left:3px;top:3px;background:white;border-radius:50%;transition:.2s}
.st-switch input:checked + .st-slider {background:#214c78}
.st-switch input:checked + .st-slider:before {transform:translateX(17px)}
.st-message {font-size:10px;margin-top:12px;color:#287a59;display:none}
.st-danger {border-color:#f0d7d7}
.st-danger .st-card-head h2 {color:#a63e3e}
.st-logout-button {background:#fff;color:#a63e3e;border:1px solid #e4bcbc}
.st-logout-button:hover {background:#fff1f1;color:#8f3030}
.st-modal-backdrop {position:fixed;inset:0;background:rgba(8,24,43,.58);display:none;align-items:center;justify-content:center;padding:20px;z-index:1000}
.st-modal-backdrop.show {display:flex}
.st-modal {width:min(420px,100%);background:white;border-radius:14px;box-shadow:0 24px 70px rgba(8,24,43,.28);padding:26px}
.st-modal-icon {width:44px;height:44px;border-radius:12px;background:#fff1f1;color:#b43b3b;display:grid;place-items:center;font-size:22px;margin-bottom:18px}
.st-modal h2 {font-size:18px;margin:0 0 9px}
.st-modal p {font-size:11px;color:#71839a;line-height:1.6;margin:0 0 22px}
.st-modal-actions {display:flex;justify-content:flex-end;gap:10px}
.st-modal-actions .st-button {min-width:92px}
.st-toggle {width:35px;height:35px;border:1px solid #dce4ec;background:white;border-radius:7px;cursor:pointer}
@media(max-width:900px){.st-layout{grid-template-columns:1fr}.st-tabs{flex-direction:row;overflow-x:auto}.st-tab{white-space:nowrap}}
@media(max-width:768px){
 .st-sidebar{transform:translateX(-100%);transition:.25s}
 .st-sidebar.open{transform:translateX(0)}
 .st-main{margin-left:0}
 .st-toggle{display:block}
 .st-topbar{padding:0 15px;gap:12px}
 .st-top-right{gap:8px}
 .st-search{display:none}
 .st-content{padding:25px 18px}
}
@media(max-width:520px){
 .st-content{padding:22px 13px}
 .st-heading h1{font-size:26px}
 .st-fields{grid-template-columns:1fr}
 .st-card-body{padding:18px}
 .st-user{display:none}
}
</style>
<link rel="stylesheet" href="css/mobile-sidebar.css?v=<?= filemtime(__DIR__ . '/css/mobile-sidebar.css') ?>">
</head>

<body class="st-page">
<aside class="st-sidebar" id="stSidebar">
    <div class="st-brand">
        <img src="img/logo.jpg" alt="ZPPSU Logo" class="st-logo">
        <div><h2>COMPLAINT AND FEEDBACK</h2><span>Your complaints and feedback are heard.</span></div>
    </div>

    <div class="st-menu-label">WORKSPACE</div>
    <nav class="st-nav">
        <a href="dashboard.php"><span class="st-nav-icon">▦</span>Overview</a>
        <a href="my_complaints.php"><span class="st-nav-icon">▤</span>My complaints</a>
        <a href="feedback.php"><span class="st-nav-icon">▢</span>Feedback</a>
        <a href="reports.php"><span class="st-nav-icon">♧</span>Reports</a>
    </nav>

    <div class="st-menu-label st-support-label">SUPPORT</div>
    <nav class="st-nav">
        <a href="help_center.php"><span class="st-nav-icon">ⓘ</span>Help center</a>
        <a href="settings.php" class="active"><span class="st-nav-icon">⚙</span>Settings</a>
    </nav>

    <div class="st-help-box">
        <div class="st-help-icon">▤</div>
        <h4>Need immediate help?</h4>
        <p>Contact the Student Affairs and Services office.</p>
    </div>
</aside>

<main class="st-main">
<header class="st-topbar">
    <button class="st-toggle" id="stToggle" type="button" aria-label="Open navigation" aria-controls="stSidebar" aria-expanded="false">☰</button>
    <div class="st-top-title"><span>STUDENT PORTAL</span><h3>Settings</h3></div>
    <div class="st-top-right">
        <div class="st-search">⌕ <input type="text" placeholder="Search complaints..."></div>
        <button class="st-notify" type="button">♧</button>
        <div class="st-avatar"><?php echo htmlspecialchars($initials); ?></div>
        <div class="st-user"><strong><?php echo htmlspecialchars($username); ?></strong><span>Student</span></div>
    </div>
</header>

<section class="st-content">
    <div class="st-heading">
        <div class="st-eyebrow">ACCOUNT PREFERENCES</div>
        <h1>Settings</h1>
        <p>Manage your profile, account security, and notification preferences.</p>
    </div>

    <div class="st-layout">

        <nav class="st-tabs">
            <button class="st-tab <?= $activePanel === 'profile' ? 'active' : '' ?>" data-panel="profile" type="button">👤 &nbsp; Profile information</button>
            <button class="st-tab <?= $activePanel === 'security' ? 'active' : '' ?>" data-panel="security" type="button">🔒 &nbsp; Security</button>
            <button class="st-tab <?= $activePanel === 'notifications' ? 'active' : '' ?>" data-panel="notifications" type="button">♧ &nbsp; Notifications</button>
        </nav>

        <div>
        <?php if ($settingsMessage !== '' || $settingsError !== ''): ?>
            <div class="st-message" role="status" style="display:block;color:<?= $settingsError !== '' ? '#c0392b' : '#287a59' ?>;background:<?= $settingsError !== '' ? '#fff0ef' : '#eef9f3' ?>;padding:11px;border-radius:8px;margin-bottom:15px">
                <?= htmlspecialchars($settingsError !== '' ? $settingsError : $settingsMessage, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>
            <!-- PROFILE -->
        <div class="st-panel <?= $activePanel === 'profile' ? 'active' : '' ?>" id="profile">
                <div class="st-card">
                    <div class="st-card-head">
                        <h2>Profile information</h2>
                        <p>View and update your personal information.</p>
                    </div>
                    <div class="st-card-body">
                        <div class="st-profile">
                            <div class="st-profile-avatar"><?php echo htmlspecialchars($initials); ?></div>
                            <div class="st-profile-info">
                                <strong><?php echo htmlspecialchars($username); ?></strong>
                                <span>Student account</span>
                            </div>
                        </div>

                        <form id="stProfileForm" method="post">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="profile">
                            <div class="st-fields">
                                <div class="st-field">
                                    <label>Full name</label>
                                    <input type="text" name="full_name" value="<?php echo htmlspecialchars($account['full_name'], ENT_QUOTES, 'UTF-8'); ?>" required>
                                </div>
                                <div class="st-field">
                                    <label>Username</label>
                                    <input type="text" name="username" value="<?php echo htmlspecialchars($account['username'], ENT_QUOTES, 'UTF-8'); ?>" required>
                                </div>
                                <div class="st-field">
                                    <label>Student number</label>
                                    <input type="text" name="student_number" value="<?php echo htmlspecialchars($account['student_number'], ENT_QUOTES, 'UTF-8'); ?>" required>
                                </div>
                                <div class="st-field">
                                    <label>Email address</label>
                                    <input type="email" name="email" value="<?php echo htmlspecialchars($account['email'], ENT_QUOTES, 'UTF-8'); ?>" required>
                                </div>
                                <div class="st-field">
                                    <label>Course / Program</label>
                                    <select id="stCourse" name="course" required>
                                        <?php foreach ($programs as $program): ?>
                                            <option value="<?= htmlspecialchars($program['program_name'], ENT_QUOTES, 'UTF-8') ?>" data-years="<?= (int)$program['year_count'] ?>" <?= $account['course'] === $program['program_name'] ? 'selected' : '' ?>><?= htmlspecialchars($program['program_name'] . ' - ' . $program['college_name'], ENT_QUOTES, 'UTF-8') ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="st-field">
                                    <label>Year level</label>
                                    <select id="stYearLevel" name="year_level" required>
                                        <option value="">Select year level</option>
                                        <?php foreach (studentProgramYearLevels($account['course'], $db) as $level): ?>
                                            <option value="<?= htmlspecialchars($level, ENT_QUOTES, 'UTF-8') ?>" <?= $account['year_level'] === $level ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($level, ENT_QUOTES, 'UTF-8') ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="st-field">
                                    <label>Section</label>
                                    <input type="text" name="section" value="<?php echo htmlspecialchars($account['section'], ENT_QUOTES, 'UTF-8'); ?>" required>
                                </div>
                                <div class="st-field">
                                    <label>Phone number</label>
                                    <input type="tel" name="phone_number" value="<?php echo htmlspecialchars($account['phone_number'], ENT_QUOTES, 'UTF-8'); ?>" required>
                                </div>
                            </div>

                            <div class="st-actions">
                                <button class="st-button" type="submit">Save changes</button>
                                <button class="st-button secondary" type="reset">Reset</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- SECURITY -->
            <div class="st-panel <?= $activePanel === 'security' ? 'active' : '' ?>" id="security">
                <div class="st-card">
                    <div class="st-card-head">
                        <h2>Change password</h2>
                        <p>Use a strong password to help protect your account.</p>
                    </div>
                    <div class="st-card-body">
                        <form id="stPasswordForm" method="post">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="password">
                            <div class="st-field">
                                <label>Current password</label>
                                <input type="password" name="current_password" id="stCurrentPassword" placeholder="Enter current password" required autocomplete="current-password">
                            </div>
                            <div class="st-field" style="margin-top:17px">
                                <label>New password</label>
                                <input type="password" name="new_password" id="stNewPassword" placeholder="Enter new password" required minlength="8" autocomplete="new-password">
                            </div>
                            <div class="st-field" style="margin-top:17px">
                                <label>Confirm new password</label>
                                <input type="password" name="confirm_password" id="stConfirmPassword" placeholder="Confirm new password" required minlength="8" autocomplete="new-password">
                            </div>
                            <div class="st-actions">
                                <button class="st-button" type="submit">Update password</button>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="st-card st-danger">
                    <div class="st-card-head">
                        <h2>Account security</h2>
                        <p>Keep your account information private and secure.</p>
                    </div>
                    <div class="st-card-body">
                        <div class="st-setting-row">
                            <div><strong>Protect your login details</strong><p>Do not share your username or password with other people.</p></div>
                        </div>
                        <div class="st-setting-row">
                            <div><strong>Log out after using a shared device</strong><p>Always end your session when using a public or shared computer.</p></div>
                        </div>
                        <div class="st-setting-row">
                            <div><strong>Sign out of this account</strong><p>End this session and return to the login page.</p></div>
                            <button class="st-button st-logout-button" type="button" data-open-logout>Log out</button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- NOTIFICATIONS -->
            <div class="st-panel <?= $activePanel === 'notifications' ? 'active' : '' ?>" id="notifications">
                <div class="st-card">
                    <div class="st-card-head">
                        <h2>Notification preferences</h2>
                        <p>Choose which updates you would like to receive.</p>
                    </div>
                    <form class="st-card-body" method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="notifications">
                        <div class="st-setting-row">
                            <div><strong>Complaint status updates</strong><p>Receive updates when your complaint status changes.</p></div>
                            <label class="st-switch"><input type="checkbox" name="complaint_updates" value="1" <?= (int)$savedPreferences['complaint_updates'] === 1 ? 'checked' : '' ?>><span class="st-slider"></span></label>
                        </div>
                        <div class="st-setting-row">
                            <div><strong>Complaint responses</strong><p>Receive notifications when authorized personnel respond.</p></div>
                            <label class="st-switch"><input type="checkbox" name="complaint_responses" value="1" <?= (int)$savedPreferences['complaint_responses'] === 1 ? 'checked' : '' ?>><span class="st-slider"></span></label>
                        </div>
                        <div class="st-setting-row">
                            <div><strong>Feedback updates</strong><p>Receive updates related to your submitted feedback.</p></div>
                            <label class="st-switch"><input type="checkbox" name="feedback_updates" value="1" <?= (int)$savedPreferences['feedback_updates'] === 1 ? 'checked' : '' ?>><span class="st-slider"></span></label>
                        </div>
                        <div class="st-setting-row">
                            <div><strong>Email notifications</strong><p>Receive notifications through your registered email address, if supported.</p></div>
                            <label class="st-switch"><input type="checkbox" name="email_notifications" value="1" <?= (int)$savedPreferences['email_notifications'] === 1 ? 'checked' : '' ?>><span class="st-slider"></span></label>
                        </div>
                        <div class="st-actions">
                            <button class="st-button" type="submit" id="stSaveNotifications">Save preferences</button>
                        </div>
                    </form>
                </div>
            </div>

        </div>
    </div>
</section>
</main>

<div class="st-modal-backdrop" id="logoutModal" role="dialog" aria-modal="true" aria-labelledby="logoutModalTitle">
    <div class="st-modal">
        <div class="st-modal-icon">↪</div>
        <h2 id="logoutModalTitle">Log out of your account?</h2>
        <p>Choose whether to end your current session or stay signed in.</p>
        <div class="st-modal-actions">
            <button class="st-button secondary" type="button" data-close-logout>Cancel</button>
            <a class="st-button" href="../logout.php" style="text-decoration:none">Log out</a>
        </div>
    </div>
</div>

<script>
const logoutModal = document.getElementById('logoutModal');

document.querySelectorAll('[data-open-logout]').forEach(function(button) {
    button.addEventListener('click', function() {
        logoutModal.classList.add('show');
    });
});

document.querySelector('[data-close-logout]').addEventListener('click', function() {
    logoutModal.classList.remove('show');
});

logoutModal.addEventListener('click', function(event) {
    if (event.target === logoutModal) logoutModal.classList.remove('show');
});

document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') logoutModal.classList.remove('show');
});

// Switch between settings sections
document.querySelectorAll('.st-tab').forEach(function(tab) {
    tab.addEventListener('click', function() {
        document.querySelectorAll('.st-tab').forEach(t => t.classList.remove('active'));
        document.querySelectorAll('.st-panel').forEach(p => p.classList.remove('active'));

        tab.classList.add('active');
        document.getElementById(tab.dataset.panel).classList.add('active');
    });
});

const courseInput = document.getElementById('stCourse');
const yearLevelSelect = document.getElementById('stYearLevel');
if (courseInput && yearLevelSelect) {
    courseInput.addEventListener('change', function() {
        const selectedYear = yearLevelSelect.value;
        const selectedProgram = courseInput.options[courseInput.selectedIndex];
        const maxYear = selectedProgram ? Number(selectedProgram.dataset.years || 0) : 0;
        yearLevelSelect.replaceChildren(new Option('Select year level', ''));
        for (let year = 1; year <= maxYear; year++) {
            const suffix = year === 1 ? 'st' : year === 2 ? 'nd' : year === 3 ? 'rd' : 'th';
            yearLevelSelect.add(new Option(`${year}${suffix} Year`, `${year}${suffix} Year`));
        }
        yearLevelSelect.value = [...yearLevelSelect.options].some(option => option.value === selectedYear) ? selectedYear : '';
    });
}
</script>
<script src="../notifications.js"></script>
<script src="../mobile-sidebar.js?v=<?= filemtime(__DIR__ . '/../mobile-sidebar.js') ?>"></script>
</body>
</html>
