<?php
session_start();
require_once '../auth.php';
require_login('admin');

require_once '../db.php';
require_once '../complaint_assignment_helper.php';

$settingsMessage = '';
$settingsError = '';
$forwardingMessage = '';
$forwardingMessageType = 'success';
$forwardingMode = getComplaintForwardingMode($db);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf();

    if (isset($_POST['save_forwarding_mode'])) {
        $requestedMode = $_POST['forwarding_mode'] ?? '';
        if (in_array($requestedMode, ['automatic', 'manual'], true)) {
            try {
                setComplaintForwardingMode($db, $requestedMode);
                $forwardingMode = $requestedMode;
                $forwardingMessage = 'Complaint forwarding mode saved.';
            } catch (Throwable $error) {
                error_log('Complaint forwarding settings update failed: ' . $error->getMessage());
                $forwardingMessage = 'Unable to save complaint forwarding mode. Please try again.';
                $forwardingMessageType = 'error';
            }
        } else {
            $forwardingMessage = 'Choose a valid complaint forwarding mode.';
            $forwardingMessageType = 'error';
        }
    } else {
        $adminId = (int)$_SESSION['user_id'];
        $newUsername = trim($_POST['username'] ?? '');
        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        $result = mysqli_prepare($db, "SELECT username, password FROM users WHERE id = ? AND role = 'admin' LIMIT 1");
        mysqli_stmt_bind_param($result, "i", $adminId);
        mysqli_stmt_execute($result);
        $account = mysqli_fetch_assoc(mysqli_stmt_get_result($result));
        mysqli_stmt_close($result);

        if ($newUsername === '') {
            $settingsError = 'Username is required.';
        } elseif (!$account) {
            $settingsError = 'Admin account could not be found.';
        } elseif ($newPassword !== '' && (strlen($newPassword) < 8 || $newPassword !== $confirmPassword)) {
            $settingsError = 'New passwords must match and contain at least 8 characters.';
        } else {
            $storedPassword = $account['password'];
            $currentMatches = password_get_info($storedPassword)['algo'] === 0
                ? hash_equals((string)$storedPassword, $currentPassword)
                : password_verify($currentPassword, $storedPassword);

            if (!$currentMatches) {
                $settingsError = 'The current password is incorrect.';
            } else {
                if ($newPassword !== '') {
                    $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
                    $statement = mysqli_prepare($db, "UPDATE users SET username = ?, password = ? WHERE id = ? AND role = 'admin'");
                    mysqli_stmt_bind_param($statement, "ssi", $newUsername, $hashedPassword, $adminId);
                } else {
                    $statement = mysqli_prepare($db, "UPDATE users SET username = ? WHERE id = ? AND role = 'admin'");
                    mysqli_stmt_bind_param($statement, "si", $newUsername, $adminId);
                }

                if (mysqli_stmt_execute($statement)) {
                    $_SESSION['username'] = $newUsername;
                    $settingsMessage = 'Admin account updated successfully.';
                } else {
                    $settingsError = 'Unable to update the admin account.';
                }
                mysqli_stmt_close($statement);
            }
        }
    }
}

$adminId = (int)$_SESSION['user_id'];
$result = mysqli_prepare($db, "SELECT username FROM users WHERE id = ? LIMIT 1");
mysqli_stmt_bind_param($result, "i", $adminId);
mysqli_stmt_execute($result);
$adminAccount = mysqli_fetch_assoc(mysqli_stmt_get_result($result));
mysqli_stmt_close($result);
$adminUsername = $adminAccount['username'] ?? '';

$adminName = $_SESSION['full_name'] ?? 'Administrator';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Settings | Complaint and Feedback System</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="admin.css">
    <style>
        .settings-grid {display:grid;grid-template-columns:minmax(0,1fr);gap:18px;max-width:850px}
        .settings-card {background:#fff;border:1px solid #dfe6ee;border-radius:14px;overflow:hidden}
        .settings-card-head {padding:20px 24px;border-bottom:1px solid #edf0f4}
        .settings-card-head h2 {font:700 16px 'Manrope',sans-serif;margin:0 0 6px;color:#18324f}
        .settings-card-head p {font-size:12px;color:#8493a5;margin:0}
        .settings-card-body {padding:22px 24px}
        .settings-row {display:flex;align-items:center;justify-content:space-between;gap:20px;padding:17px 0;border-bottom:1px solid #edf0f4}
        .settings-row:first-child {padding-top:0}
        .settings-row:last-child {border-bottom:0;padding-bottom:0}
        .settings-row strong {display:block;font-size:13px;margin-bottom:5px;color:#18324f}
        .settings-row p {font-size:12px;color:#8493a5;line-height:1.5;margin:0}
        .settings-button {height:40px;padding:0 16px;border-radius:8px;border:1px solid #dce4ec;background:#fff;color:#526983;font:700 12px 'DM Sans',sans-serif;cursor:pointer}
        .settings-button.logout {border-color:#e4bcbc;background:#fff;color:#a63e3e}
        .settings-button.logout:hover {background:#fff1f1;color:#8f3030}
        .settings-field {margin-bottom:16px}
        .settings-field label {display:block;font-size:12px;font-weight:700;color:#526983;margin-bottom:7px}
        .settings-field input,.settings-field select {width:min(420px,100%);height:42px;border:1px solid #dce4ec;border-radius:8px;padding:0 12px;background:#fff;color:#526983;font:500 12px 'DM Sans',sans-serif}
        .settings-message,.settings-error {margin-bottom:16px;padding:11px 14px;border-radius:8px;font-size:12px;font-weight:600}
        .settings-message {background:#edf7f1;color:#287a59}
        .settings-error {background:#fff0ef;color:#a63e3e}
        .logout-link {width:100%;border:0;font-family:inherit;cursor:pointer;text-align:left}
        .logout-modal-backdrop {position:fixed;inset:0;background:rgba(8,24,43,.58);display:none;align-items:center;justify-content:center;padding:20px;z-index:1000}
        .logout-modal-backdrop.show {display:flex}
        .logout-modal {width:min(420px,100%);background:#fff;border-radius:16px;box-shadow:0 24px 70px rgba(8,24,43,.28);padding:26px;color:#18324f}
        .logout-modal-icon {width:44px;height:44px;border-radius:12px;background:#fff1f1;color:#b43b3b;display:grid;place-items:center;font-size:22px;margin-bottom:18px}
        .logout-modal h2 {font-family:'Manrope',sans-serif;font-size:18px;margin:0 0 9px}
        .logout-modal p {font-size:13px;color:#71839a;line-height:1.6;margin:0 0 22px}
        .logout-modal-actions {display:flex;justify-content:flex-end;gap:10px}
        .logout-modal-button {height:40px;padding:0 18px;border-radius:8px;border:0;background:#173b60;color:#fff;font:700 12px 'DM Sans',sans-serif;text-decoration:none;display:inline-flex;align-items:center;justify-content:center;cursor:pointer}
        .logout-modal-button.secondary {background:#fff;border:1px solid #dce4ec;color:#526983}
        @media(max-width:650px){.settings-row{align-items:flex-start;flex-direction:column}}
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
        <nav class="side-nav">
            <a class="nav-link" href="dashboard.php"><span class="nav-icon">▦</span><span>Overview</span></a>
            <a class="nav-link" href="complaints.php"><span class="nav-icon">▤</span><span>Complaints &amp; Inquiries</span></a>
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
            <a class="nav-link active" href="settings.php"><span class="nav-icon">⚙</span><span>Settings</span></a>
        </nav>
        <div class="sidebar-bottom">
            <div class="support-card"><div class="support-mark">?</div><strong>Need assistance?</strong><p>Manage university concerns in one organized workspace.</p></div>
        </div>
    </aside>

    <main class="admin-main">
        <header class="topbar">
            <div class="topbar-left">
                <button class="mobile-menu" id="mobileMenu" aria-label="Open navigation" aria-expanded="false">☰</button>
                <div><span class="top-eyebrow">ADMINISTRATION</span><strong>Settings</strong></div>
            </div>
        </header>
        <div class="page-content">
            <section class="welcome-row">
                <div><div class="eyebrow">ACCOUNT PREFERENCES</div><h1>Settings</h1><p>Manage your admin account and session.</p></div>
            </section>
            <div class="settings-grid">
                <article class="settings-card">
                    <div class="settings-card-head"><h2>Admin account</h2><p>Change the administrator username or password.</p></div>
                    <div class="settings-card-body">
                        <?php if ($settingsMessage): ?><div class="settings-message"><?php echo htmlspecialchars($settingsMessage, ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>
                        <?php if ($settingsError): ?><div class="settings-error"><?php echo htmlspecialchars($settingsError, ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>
                        <form method="post">
                            <?php echo csrf_field(); ?>
                            <div class="settings-field"><label for="adminUsername">Username</label><input id="adminUsername" name="username" value="<?php echo htmlspecialchars($adminUsername, ENT_QUOTES, 'UTF-8'); ?>" required></div>
                            <div class="settings-field"><label for="currentPassword">Current password</label><input id="currentPassword" name="current_password" type="password" required></div>
                            <div class="settings-field"><label for="newPassword">New password (optional)</label><input id="newPassword" name="new_password" type="password" minlength="8"></div>
                            <div class="settings-field"><label for="confirmPassword">Confirm new password</label><input id="confirmPassword" name="confirm_password" type="password" minlength="8"></div>
                            <button class="settings-button" type="submit">Save changes</button>
                        </form>
                    </div>
                </article>
                <article class="settings-card">
                    <div class="settings-card-head"><h2>Complaint forwarding</h2><p>Choose how submitted complaints are routed to departments.</p></div>
                    <div class="settings-card-body">
                        <?php if ($forwardingMessage): ?><div class="<?php echo $forwardingMessageType === 'success' ? 'settings-message' : 'settings-error'; ?>" role="status"><?php echo htmlspecialchars($forwardingMessage, ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>
                        <form method="post">
                            <?php echo csrf_field(); ?>
                            <div class="settings-field">
                                <label for="forwardingMode">Forwarding mode</label>
                                <select id="forwardingMode" name="forwarding_mode" required>
                                    <option value="automatic" <?php echo $forwardingMode === 'automatic' ? 'selected' : ''; ?>>Automatic forwarding</option>
                                    <option value="manual" <?php echo $forwardingMode === 'manual' ? 'selected' : ''; ?>>Manual admin forwarding</option>
                                </select>
                            </div>
                            <div class="settings-row">
                                <div><strong><?php echo $forwardingMode === 'automatic' ? 'Automatic forwarding is on' : 'Manual forwarding is on'; ?></strong><p><?php echo $forwardingMode === 'automatic' ? 'New complaints are sent to the department selected by the student.' : 'New complaints wait in the admin Complaints page until an admin selects a department and forwards them.'; ?></p></div>
                            </div>
                            <button class="settings-button" type="submit" name="save_forwarding_mode">Save forwarding settings</button>
                        </form>
                    </div>
                </article>
                <article class="settings-card">
                    <div class="settings-card-head"><h2>Account information</h2><p>Your current administrator account details.</p></div>
                    <div class="settings-card-body">
                        <div class="settings-row"><div><strong><?php echo htmlspecialchars($adminName, ENT_QUOTES, 'UTF-8'); ?></strong><p>System Administrator</p></div></div>
                    </div>
                </article>
                <article class="settings-card">
                    <div class="settings-card-head"><h2>Session</h2><p>Securely end your current administrator session.</p></div>
                    <div class="settings-card-body">
                        <div class="settings-row">
                            <div><strong>Sign out of this account</strong><p>Log out and return to the login page.</p></div>
                            <button class="settings-button logout" type="button" data-open-logout>Log out</button>
                        </div>
                    </div>
                </article>
            </div>
            <footer class="page-footer"><span>© <?php echo date('Y'); ?> Complaint and Feedback System</span><span>Your complaints and feedback are heard.</span></footer>
        </div>
    </main>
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
</body>
</html>
