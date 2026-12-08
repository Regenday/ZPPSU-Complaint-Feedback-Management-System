<?php
session_start();
require_once '../db.php';
require_once '../auth.php';
require_once '../department_helper.php';
require_login('admin');

$message = '';
$messageType = 'success';
$showDepartmentForm = false;
$showDepartmentEditId = 0;
if (isset($_SESSION['department_management_flash'])) {
    $flash = $_SESSION['department_management_flash'];
    $message = $flash['message'];
    $messageType = $flash['type'];
    $showDepartmentForm = !empty($flash['show_add']);
    $showDepartmentEditId = (int)($flash['edit_id'] ?? 0);
    unset($_SESSION['department_management_flash']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf();
    $action = $_POST['action'] ?? '';
    $departmentId = filter_input(INPUT_POST, 'department_id', FILTER_VALIDATE_INT);
    $departmentName = trim($_POST['department_name'] ?? '');

    if ($action === 'add' || $action === 'edit') {
        if ($departmentName === '' || mb_strlen($departmentName) > 150) {
            $message = 'Enter a department name of 1 to 150 characters.';
            $messageType = 'error';
        } else {
            $duplicate = mysqli_prepare(
                $db,
                'SELECT id FROM departments WHERE department_name = ? AND (? = 0 OR id <> ?) LIMIT 1'
            );
            $duplicateId = $action === 'edit' ? (int)$departmentId : 0;
            mysqli_stmt_bind_param($duplicate, 'sii', $departmentName, $duplicateId, $duplicateId);
            mysqli_stmt_execute($duplicate);
            $duplicateRow = mysqli_fetch_assoc(mysqli_stmt_get_result($duplicate));
            mysqli_stmt_close($duplicate);

            if ($duplicateRow) {
                $message = 'A department with that name already exists.';
                $messageType = 'error';
            } elseif ($action === 'add') {
                $insert = mysqli_prepare($db, 'INSERT INTO departments (department_name) VALUES (?)');
                mysqli_stmt_bind_param($insert, 's', $departmentName);
                if (mysqli_stmt_execute($insert)) {
                    $message = 'Department added. It is now available in department dropdowns.';
                } else {
                    $message = mysqli_stmt_errno($insert) === 1062
                        ? 'A department with that name already exists.'
                        : 'Unable to add the department. Please try again.';
                    $messageType = 'error';
                }
                mysqli_stmt_close($insert);
            } elseif (!$departmentId || $departmentId <= 0) {
                $message = 'Select a valid department.';
                $messageType = 'error';
            } else {
                $current = mysqli_prepare($db, 'SELECT department_name FROM departments WHERE id = ? LIMIT 1');
                mysqli_stmt_bind_param($current, 'i', $departmentId);
                mysqli_stmt_execute($current);
                $currentDepartment = mysqli_fetch_assoc(mysqli_stmt_get_result($current));
                mysqli_stmt_close($current);
                if (!$currentDepartment) {
                    $message = 'The department no longer exists.';
                    $messageType = 'error';
                } else {
                    mysqli_begin_transaction($db);
                    try {
                        $update = mysqli_prepare($db, 'UPDATE departments SET department_name = ? WHERE id = ?');
                        if (!$update) {
                            throw new RuntimeException('Unable to prepare department update.');
                        }
                        mysqli_stmt_bind_param($update, 'si', $departmentName, $departmentId);
                        if (!mysqli_stmt_execute($update)) {
                            throw new RuntimeException('Unable to update the department.');
                        }
                        mysqli_stmt_close($update);

                        $feedbackUpdate = mysqli_prepare($db, 'UPDATE feedback SET subject = ? WHERE subject = ?');
                        if (!$feedbackUpdate) {
                            throw new RuntimeException('Unable to prepare related feedback update.');
                        }
                        mysqli_stmt_bind_param($feedbackUpdate, 'ss', $departmentName, $currentDepartment['department_name']);
                        if (!mysqli_stmt_execute($feedbackUpdate)) {
                            throw new RuntimeException('Unable to update feedback for the renamed department.');
                        }
                        mysqli_stmt_close($feedbackUpdate);
                        mysqli_commit($db);
                        $message = 'Department updated. Existing accounts, complaint assignments, and feedback remain connected.';
                    } catch (Throwable $error) {
                        mysqli_rollback($db);
                        error_log('Department update failed: ' . $error->getMessage());
                        $message = $error instanceof RuntimeException
                            ? $error->getMessage()
                            : 'Unable to update the department. Please try again.';
                        $messageType = 'error';
                    }
                }
            }
        }
    } elseif ($action === 'delete') {
        if (!$departmentId || $departmentId <= 0) {
            $message = 'Select a valid department.';
            $messageType = 'error';
        } else {
            mysqli_begin_transaction($db);
            try {
                $current = mysqli_prepare($db, 'SELECT id, department_name FROM departments WHERE id = ? LIMIT 1 FOR UPDATE');
                mysqli_stmt_bind_param($current, 'i', $departmentId);
                mysqli_stmt_execute($current);
                $currentDepartment = mysqli_fetch_assoc(mysqli_stmt_get_result($current));
                mysqli_stmt_close($current);
                if (!$currentDepartment) {
                    throw new RuntimeException('The department no longer exists.');
                }

                $references = mysqli_prepare(
                    $db,
                    'SELECT (SELECT COUNT(*) FROM users WHERE department_id = ?) AS account_count,
                            (SELECT COUNT(*) FROM complaints WHERE department_id = ?) AS complaint_count,
                            (SELECT COUNT(*) FROM feedback WHERE subject = ?) AS feedback_count'
                );
                mysqli_stmt_bind_param($references, 'iis', $departmentId, $departmentId, $currentDepartment['department_name']);
                mysqli_stmt_execute($references);
                $referenceCounts = mysqli_fetch_assoc(mysqli_stmt_get_result($references));
                mysqli_stmt_close($references);
                $accountCount = (int)$referenceCounts['account_count'];
                $complaintCount = (int)$referenceCounts['complaint_count'];
                $feedbackCount = (int)$referenceCounts['feedback_count'];

                if ($accountCount > 0 || $complaintCount > 0 || $feedbackCount > 0) {
                    mysqli_rollback($db);
                    $message = 'This department cannot be deleted because it is linked to '
                        . $accountCount . ' account(s), ' . $complaintCount . ' complaint(s), and '
                        . $feedbackCount . ' feedback submission(s).';
                    $messageType = 'error';
                } else {
                    $delete = mysqli_prepare($db, 'DELETE FROM departments WHERE id = ?');
                    mysqli_stmt_bind_param($delete, 'i', $departmentId);
                    if (!mysqli_stmt_execute($delete)) {
                        throw new RuntimeException('Unable to delete the department.');
                    }
                    mysqli_stmt_close($delete);
                    mysqli_commit($db);
                    $message = 'Unused department deleted.';
                }
            } catch (Throwable $error) {
                mysqli_rollback($db);
                error_log('Department deletion failed: ' . $error->getMessage());
                $message = $error instanceof RuntimeException
                    ? $error->getMessage()
                    : 'Unable to delete the department. Please try again.';
                $messageType = 'error';
            }
        }
    } else {
        $message = 'Choose a valid department action.';
        $messageType = 'error';
    }

    $_SESSION['department_management_flash'] = [
        'type' => $messageType,
        'message' => $message,
        'show_add' => $action === 'add' && $messageType === 'error',
        'edit_id' => $action === 'edit' && $messageType === 'error' ? (int)$departmentId : 0
    ];
    header('Location: departments.php');
    exit;
}

$result = mysqli_query(
    $db,
    'SELECT d.id, d.department_name,
            (SELECT COUNT(*) FROM complaints c WHERE c.department_id = d.id) AS complaint_count,
            (SELECT COUNT(*) FROM users u WHERE u.department_id = d.id) AS account_count,
            (SELECT COUNT(*) FROM feedback f WHERE f.subject = d.department_name) AS feedback_count
     FROM departments d ORDER BY d.department_name'
);
if (!$result) {
    throw new RuntimeException('Unable to load departments: ' . mysqli_error($db));
}
$departments = [];
while ($row = mysqli_fetch_assoc($result)) {
    $departments[] = $row;
}
mysqli_free_result($result);
function departmentEscape($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Departments | Admin</title>
    <link rel="stylesheet" href="admin.css">
    <link rel="stylesheet" href="management-actions.css">
    <style>
        .department-actions{padding:28px 36px;display:flex;justify-content:space-between;align-items:center;gap:16px}.department-actions h1{font-size:25px;margin:0}.department-actions p{font-size:12px;color:#8493a5}
        .department-toggle-button{height:40px;border:0;border-radius:8px;background:#173b60;color:#fff;padding:0 15px;font-size:11px;font-weight:700;cursor:pointer}
        .department-card{margin:0 36px 22px;background:#fff;border:1px solid #e6ebf1;border-radius:12px;overflow:hidden}
        .department-card-head{padding:19px 22px;border-bottom:1px solid #edf0f4}.department-card-head h2{font-size:14px;margin:0 0 5px}.department-card-head p{font-size:11px;color:#8493a5;margin:0}
        .department-card-body{padding:20px 22px}.department-add-form{display:grid;grid-template-columns:minmax(200px,1fr) auto;gap:10px;align-items:end}
        .department-field label{display:block;font-size:10px;color:#526983;font-weight:700;margin-bottom:7px}.department-field input{width:100%;height:39px;border:1px solid #dce4ec;border-radius:8px;padding:0 10px;background:#fff;color:#29415d;font:inherit;font-size:12px}
        .department-button{min-height:39px;border:0;border-radius:8px;background:#173b60;color:#fff;padding:0 15px;font-size:11px;font-weight:700;cursor:pointer}
        .department-button.danger{background:#fff;border:1px solid #e4bcbc;color:#a63e3e}
        .department-message{margin:0 36px 16px;padding:11px 14px;border-radius:8px;font-size:12px}.department-message.success{background:#eef9f3;color:#287a59}.department-message.error{background:#fff0ef;color:#a93226}
        .department-table{width:100%;border-collapse:collapse}.department-table th,.department-table td{padding:12px 14px;text-align:left;border-bottom:1px solid #edf0f4;font-size:11px}.department-table th{color:#8493a5;background:#f8fafc;font-size:9px;letter-spacing:.7px}.department-table td{color:#526983}
        .department-edit-form input{width:min(230px,32vw)}
        .department-usage{color:#8493a5}
        @media(max-width:850px){.department-table{min-width:800px}}
        @media(max-width:700px){.department-actions{padding:23px 18px;align-items:flex-start;flex-direction:column}.department-card,.department-message{margin-left:18px;margin-right:18px}.department-add-form{grid-template-columns:1fr}.department-card-body{padding:16px}.department-edit-form{align-items:flex-start;flex-direction:column}.department-edit-form input{width:100%}}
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
            <a class="nav-link active" href="departments.php"><span class="nav-icon">▦</span>Departments</a>
            <a class="nav-link" href="categories.php"><span class="nav-icon">▧</span>Complaint Categories</a>
            <a class="nav-link" href="programs.php"><span class="nav-icon">▤</span>Academic Programs</a>
            <a class="nav-link" href="settings.php"><span class="nav-icon">⚙</span>Settings</a>
        </nav>
    </aside>
    <main class="admin-main">
        <header class="topbar"><div class="topbar-left"><button class="mobile-menu" id="mobileMenu" type="button" aria-label="Open navigation">☰</button><div><span class="top-eyebrow">ADMINISTRATION</span><strong>Departments</strong></div></div></header>
        <div class="department-actions"><div><h1>Departments</h1><p>Manage department records while preserving all account and complaint assignments.</p></div><button class="department-toggle-button" type="button" data-toggle-target="addDepartmentPanel" data-open-label="Close form" data-close-label="+ Add department" aria-controls="addDepartmentPanel" aria-expanded="<?php echo $showDepartmentForm ? 'true' : 'false'; ?>"><?php echo $showDepartmentForm ? 'Close form' : '+ Add department'; ?></button></div>
        <section class="department-card" id="addDepartmentPanel" <?php echo $showDepartmentForm ? '' : 'hidden'; ?>>
            <div class="department-card-head"><h2>Add department</h2><p>New departments immediately appear in department and assignment dropdowns.</p></div>
            <div class="department-card-body">
                <form class="department-add-form" method="post">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="add">
                    <div class="department-field"><label for="newDepartmentName">Department name</label><input id="newDepartmentName" name="department_name" maxlength="150" required></div>
                    <button class="department-button" type="submit">Add department</button>
                </form>
            </div>
        </section>
        <section class="department-card">
            <div class="department-card-head"><h2>Department list</h2><p>Deleting a department is blocked while it has accounts, complaints, or feedback.</p></div>
            <?php if ($departments): ?>
                <div class="table-scroll"><table class="department-table"><thead><tr><th>DEPARTMENT</th><th>ACCOUNTS</th><th>COMPLAINTS</th><th>FEEDBACK</th><th>ACTIONS</th></tr></thead><tbody>
                    <?php foreach ($departments as $department): ?>
                        <?php
                        $feedbackCount = (int)$department['feedback_count'];
                        $inUse = (int)$department['account_count'] > 0 || (int)$department['complaint_count'] > 0 || $feedbackCount > 0;
                        ?>
                        <tr>
                            <td><strong><?php echo departmentEscape($department['department_name']); ?></strong></td>
                            <td class="department-usage"><?php echo number_format((int)$department['account_count']); ?></td>
                            <td class="department-usage"><?php echo number_format((int)$department['complaint_count']); ?></td>
                            <td class="department-usage"><?php echo number_format($feedbackCount); ?></td>
                            <td>
                                <div class="management-action-buttons">
                                    <button class="management-action-button" type="button" data-edit-target="editDepartment<?php echo (int)$department['id']; ?>" <?php echo $showDepartmentEditId === (int)$department['id'] ? 'hidden' : ''; ?>>Edit</button>
                                    <form method="post" data-confirmation-title="Delete department?" data-confirmation-message="This permanently deletes the department. Departments linked to accounts, complaints, or feedback cannot be deleted." data-confirmation-label="Delete">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="department_id" value="<?php echo (int)$department['id']; ?>">
                                        <button class="management-action-button danger" type="submit" <?php echo $inUse ? 'disabled title="This department is linked to an account, complaint, or feedback record"' : ''; ?>>Delete</button>
                                    </form>
                                </div>
                                <form id="editDepartment<?php echo (int)$department['id']; ?>" class="management-entity-form department-edit-form" method="post" role="dialog" aria-modal="false" aria-labelledby="editDepartmentTitle<?php echo (int)$department['id']; ?>" <?php echo $showDepartmentEditId === (int)$department['id'] ? '' : 'hidden'; ?>>
                                    <div class="management-edit-toast-heading"><strong id="editDepartmentTitle<?php echo (int)$department['id']; ?>">Edit department</strong><span>Update the department name. Existing assignments and feedback will be preserved.</span></div>
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="action" value="edit">
                                    <input type="hidden" name="department_id" value="<?php echo (int)$department['id']; ?>">
                                    <label class="management-edit-field">Department name<input name="department_name" value="<?php echo departmentEscape($department['department_name']); ?>" maxlength="150" aria-label="New name for <?php echo departmentEscape($department['department_name']); ?>" required></label>
                                    <div class="management-edit-actions"><button class="management-action-button" type="button" data-edit-cancel>Cancel</button><button class="management-action-button" type="submit">Save changes</button></div>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody></table></div>
            <?php else: ?>
                <div class="department-card-body">No departments have been added.</div>
            <?php endif; ?>
        </section>
    </main>
</div>
<?php if ($message !== ''): ?><div class="management-result-toast <?php echo departmentEscape($messageType); ?>" role="status"><?php echo departmentEscape($message); ?></div><?php endif; ?>
<?php require __DIR__ . '/management_confirmation.php'; ?>
<script src="admin.js"></script>
</body>
</html>
