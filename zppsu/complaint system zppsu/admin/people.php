<?php
session_start();
require_once '../db.php';
require_once '../auth.php';
require_once '../department_helper.php';
require_login('admin');

$message = '';
$error = '';
$departments = getDepartmentOptions($db);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf();
    $userId = (int)($_POST['user_id'] ?? 0);

    if (isset($_POST['edit_user'])) {
        $fullName = trim($_POST['full_name'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $role = $_POST['role'] ?? '';
        if (!in_array($role, ['admin', 'student', 'department'], true)) $role = 'student';
        if ($userId <= 0 || $fullName === '' || $username === '') {
            $error = 'Name and username are required.';
        } else {
            $departmentId = $role === 'department' ? (int)($_POST['department_id'] ?? 0) : null;
            if ($role === 'department' && $departmentId <= 0) {
                $error = 'Select a department for this account.';
            } else {
                $statement = mysqli_prepare($db, "UPDATE users SET full_name = ?, username = ?, role = ?, department_id = ? WHERE id = ?");
                mysqli_stmt_bind_param($statement, "sssii", $fullName, $username, $role, $departmentId, $userId);
                if (mysqli_stmt_execute($statement)) {
                    $message = 'User updated successfully.';
                } else {
                    $error = 'Unable to update user. The username may already exist.';
                }
                mysqli_stmt_close($statement);
            }
        }
    } elseif (isset($_POST['create_department_user'])) {
        $fullName = trim($_POST['full_name'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $departmentId = (int)($_POST['department_id'] ?? 0);
        if ($fullName === '' || $username === '' || strlen($password) < 8 || $departmentId <= 0) {
            $error = 'Complete all fields; password must be at least 8 characters.';
        } else {
            $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
            $statement = mysqli_prepare($db, "INSERT INTO users (full_name, username, password, role, account_status, department_id) VALUES (?, ?, ?, 'department', 'active', ?)");
            mysqli_stmt_bind_param($statement, "sssi", $fullName, $username, $hashedPassword, $departmentId);
            if (mysqli_stmt_execute($statement)) {
                $message = 'Department account created successfully.';
            } else {
                $error = 'Unable to create department account. The username may already exist.';
            }
            mysqli_stmt_close($statement);
        }
    } elseif (isset($_POST['toggle_status'])) {
        $status = $_POST['account_status'] === 'active' ? 'active' : 'inactive';
        $statement = mysqli_prepare($db, "UPDATE users SET account_status = ? WHERE id = ?");
        mysqli_stmt_bind_param($statement, "si", $status, $userId);
        if (mysqli_stmt_execute($statement)) {
            $message = 'User account status updated.';
        } else {
            $error = 'Unable to update account status.';
        }
        mysqli_stmt_close($statement);
    } elseif (isset($_POST['delete_user'])) {
        if ($userId <= 0) {
            $error = 'Select a valid user account.';
        } elseif ($userId === (int)($_SESSION['user_id'] ?? 0)) {
            $error = 'You cannot delete your current admin account.';
        } else {
            // Preserve complaint and feedback history: referenced users cannot be deleted.
            $hasRecords = false;
            foreach ([
                'SELECT COUNT(*) FROM complaints WHERE user_id = ?',
                'SELECT COUNT(*) FROM feedback WHERE user_id = ?',
                'SELECT COUNT(*) FROM complaint_updates WHERE user_id = ?',
                'SELECT COUNT(*) FROM complaint_messages WHERE sender_id = ?'
            ] as $recordSql) {
                $recordCheck = mysqli_prepare($db, $recordSql);
                if (!$recordCheck) {
                    $hasRecords = true;
                    break;
                }
                mysqli_stmt_bind_param($recordCheck, 'i', $userId);
                mysqli_stmt_execute($recordCheck);
                $recordCount = (int)mysqli_fetch_row(mysqli_stmt_get_result($recordCheck))[0];
                mysqli_stmt_close($recordCheck);
                if ($recordCount > 0) {
                    $hasRecords = true;
                    break;
                }
            }

            if ($hasRecords) {
                $error = 'This account has complaint, feedback, or message history. Deactivate it instead to preserve institutional records.';
            } else {
                $statement = mysqli_prepare($db, "DELETE FROM users WHERE id = ?");
                if (!$statement) {
                    $error = 'Unable to prepare user deletion.';
                } else {
                    mysqli_stmt_bind_param($statement, "i", $userId);
                    if (mysqli_stmt_execute($statement)) {
                        $message = 'User deleted successfully.';
                    } else {
                        $error = 'Unable to delete user.';
                    }
                    mysqli_stmt_close($statement);
                }
            }
        }
    }
}

$pageSize = 10;
$page = max(1, (int)($_GET['page'] ?? 1));
$search = trim($_GET['search'] ?? '');
$roleFilter = in_array($_GET['role'] ?? '', ['admin', 'student', 'department'], true) ? $_GET['role'] : '';
$statusFilter = in_array($_GET['status'] ?? '', ['active', 'inactive'], true) ? $_GET['status'] : '';
$conditions = [];
$parameters = [];
$types = '';
if ($search !== '') {
    $conditions[] = "(full_name LIKE ? OR username LIKE ?)";
    $searchValue = "%{$search}%";
    $parameters[] = $searchValue;
    $parameters[] = $searchValue;
    $types .= 'ss';
}
if ($roleFilter !== '') {
    $conditions[] = "role = ?";
    $parameters[] = $roleFilter;
    $types .= 's';
}
if ($statusFilter !== '') {
    $conditions[] = "account_status = ?";
    $parameters[] = $statusFilter;
    $types .= 's';
}
$where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
$countStatement = mysqli_prepare($db, "SELECT COUNT(*) FROM users{$where}");
if ($parameters) mysqli_stmt_bind_param($countStatement, $types, ...$parameters);
mysqli_stmt_execute($countStatement);
$totalPeople = (int)mysqli_fetch_row(mysqli_stmt_get_result($countStatement))[0];
mysqli_stmt_close($countStatement);
$totalPages = max(1, (int)ceil($totalPeople / $pageSize));
$page = min($page, $totalPages);
$offset = ($page - 1) * $pageSize;
$people = [];
$statement = mysqli_prepare($db, "SELECT u.id, u.full_name, u.username, u.role, u.account_status, u.department_id, d.department_name FROM users u LEFT JOIN departments d ON d.id = u.department_id{$where} ORDER BY u.full_name LIMIT ? OFFSET ?");
$listTypes = $types . 'ii';
$listParameters = array_merge($parameters, [$pageSize, $offset]);
mysqli_stmt_bind_param($statement, $listTypes, ...$listParameters);
mysqli_stmt_execute($statement);
$result = mysqli_stmt_get_result($statement);
while ($row = mysqli_fetch_assoc($result)) $people[] = $row;
mysqli_stmt_close($statement);
function h($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width"><title>User Management | Admin</title>
    <link rel="stylesheet" href="admin.css">
    <style>
        .admin-actions{padding:28px 36px}.admin-actions h1{font-size:25px;margin:0}.admin-actions p{color:#8493a5;font-size:12px}
        .people-table{margin:0 36px 30px}.people-toolbar{display:flex;align-items:center;justify-content:flex-end;gap:8px;padding:16px 20px;border-bottom:1px solid #edf0f4}.people-toolbar input,.people-toolbar select,.people-toolbar button{height:38px;border:1px solid #dce4ec;border-radius:8px;background:#fff;color:#526983;font:600 11px 'DM Sans',sans-serif;padding:0 11px}.people-toolbar input{width:240px}.people-toolbar button{border:0;background:#173b60;color:#fff;cursor:pointer}.people-toolbar .people-reset{text-decoration:none;display:flex;align-items:center;border:1px solid #dce4ec;border-radius:8px;height:38px;padding:0 11px;font-size:11px;font-weight:700;color:#526983}
        .user-actions{display:flex;gap:7px}.user-button{height:32px;border:1px solid #dce4ec;border-radius:7px;background:#fff;color:#526983;font:700 10px 'DM Sans',sans-serif;padding:0 9px;cursor:pointer}
        .user-button.danger{color:#b43b3b;border-color:#eccaca}.status-badge{display:inline-flex;padding:5px 8px;border-radius:20px;font-size:9px;font-weight:800;text-transform:capitalize}.status-badge.active{background:#eaf7f1;color:#287a59}.status-badge.inactive{background:#fff0ef;color:#a63e3e}
        .user-modal-backdrop{position:fixed;inset:0;background:rgba(8,24,43,.58);display:none;align-items:center;justify-content:center;padding:20px;z-index:1000}.user-modal-backdrop.show{display:flex}.user-modal{width:min(440px,100%);background:#fff;border-radius:14px;padding:24px;color:#18324f}.user-modal h2{font-size:18px;margin:0 0 8px}.user-modal p{font-size:12px;color:#8493a5;line-height:1.6;margin-bottom:18px}.user-modal-field{margin-bottom:14px}.user-modal-field label{display:block;font-size:11px;font-weight:700;margin-bottom:7px}.user-modal-field input{width:100%;height:40px;border:1px solid #dce4ec;border-radius:8px;padding:0 11px}
        .user-modal-actions{display:flex;justify-content:flex-end;gap:9px}.user-modal-button{height:38px;border:0;border-radius:8px;background:#173b60;color:#fff;font:700 11px 'DM Sans',sans-serif;padding:0 14px;cursor:pointer}.user-modal-button.secondary{background:#fff;border:1px solid #dce4ec;color:#526983}.user-modal-button.danger{background:#b43b3b}.toast{position:fixed;right:24px;bottom:24px;background:#287a59;color:#fff;border-radius:10px;padding:13px 17px;font-size:12px;font-weight:700;z-index:1100}.toast.error{background:#b43b3b}.admin-pagination{display:flex;justify-content:center;gap:5px;padding:16px;border-top:1px solid #edf0f4}.admin-pagination a{min-width:32px;height:32px;display:flex;align-items:center;justify-content:center;border:1px solid #dce4ec;border-radius:7px;color:#526983;text-decoration:none;font-size:11px;font-weight:700}.admin-pagination a.active{background:#173b60;border-color:#173b60;color:#fff}
    </style>
</head>
<body class="admin-page"><div class="admin-shell">
<aside class="admin-sidebar" id="adminSidebar">
    <a class="brand" href="dashboard.php"><img src="../user/img/logo.jpg" alt="ZPPSU logo"><span><strong>COMPLAINT AND FEEDBACK</strong><small>Your complaints and feedback are heard.</small></span></a>
    <div class="nav-caption">WORKSPACE</div>
    <nav class="side-nav"><a class="nav-link" href="dashboard.php"><span class="nav-icon">▦</span>Overview</a><a class="nav-link" href="complaints.php"><span class="nav-icon">▤</span>Complaints &amp; Inquiries</a><a class="nav-link" href="feedback.php"><span class="nav-icon">✳</span>Feedback</a><a class="nav-link" href="analytics.php"><span class="nav-icon">▥</span>Analytics</a><a class="nav-link" href="activity.php"><span class="nav-icon">◷</span>Recent Activity</a></nav>
    <div class="nav-caption nav-caption-spaced">SYSTEM</div>
    <nav class="side-nav"><a class="nav-link active" href="people.php"><span class="nav-icon">♙</span>User Management</a>    <a class="nav-link" href="departments.php"><span class="nav-icon">▦</span>Departments</a><a class="nav-link" href="categories.php"><span class="nav-icon">▧</span>Complaint Categories</a><a class="nav-link" href="programs.php"><span class="nav-icon">▤</span>Academic Programs</a><a class="nav-link" href="settings.php"><span class="nav-icon">⚙</span>Settings</a></nav>
</aside>
<main class="admin-main">
<header class="topbar"><div class="topbar-left"><button class="mobile-menu" id="mobileMenu">☰</button><div><span class="top-eyebrow">ADMINISTRATION</span><strong>User Management</strong></div></div></header>
<div class="admin-actions"><h1>User Management</h1><p>Edit users, change account access, or remove accounts.</p></div>
<section class="panel table-panel people-table">
    <form class="people-toolbar" method="get">
        <input type="search" name="search" value="<?php echo h($search); ?>" placeholder="Search name or username">
        <select name="role"><option value="">All roles</option><option value="admin" <?php echo $roleFilter === 'admin' ? 'selected' : ''; ?>>Admin</option><option value="department" <?php echo $roleFilter === 'department' ? 'selected' : ''; ?>>Department</option><option value="student" <?php echo $roleFilter === 'student' ? 'selected' : ''; ?>>Student</option></select>
        <select name="status"><option value="">All statuses</option><option value="active" <?php echo $statusFilter === 'active' ? 'selected' : ''; ?>>Active</option><option value="inactive" <?php echo $statusFilter === 'inactive' ? 'selected' : ''; ?>>Inactive</option></select>
        <button type="submit">Apply</button><button type="button" id="openCreateDepartmentUser">Add department account</button><a class="people-reset" href="people.php">Reset</a>
    </form>
<div class="table-scroll"><table><thead><tr><th>NAME</th><th>USERNAME</th><th>ROLE</th><th>DEPARTMENT</th><th>STATUS</th><th>ACTIONS</th></tr></thead><tbody>
<?php foreach ($people as $person): ?>
<tr data-user-id="<?php echo (int)$person['id']; ?>" data-full-name="<?php echo h($person['full_name']); ?>" data-username="<?php echo h($person['username']); ?>" data-role="<?php echo h($person['role']); ?>" data-department-id="<?php echo (int)($person['department_id'] ?? 0); ?>" data-status="<?php echo h($person['account_status']); ?>">
    <td><?php echo h($person['full_name']); ?></td><td><?php echo h($person['username']); ?></td><td><?php echo h($person['role']); ?></td>
    <td><?php echo h($person['department_name'] ?: '-'); ?></td>
    <td><span class="status-badge <?php echo h($person['account_status']); ?>"><?php echo h($person['account_status']); ?></span></td>
    <td><div class="user-actions">
        <button class="user-button edit-user" type="button">Edit</button>
        <button class="user-button toggle-user" type="button"><?php echo $person['account_status'] === 'active' ? 'Deactivate' : 'Activate'; ?></button>
        <?php if ($person['id'] != ($_SESSION['user_id'] ?? 0)): ?><button class="user-button danger delete-user" type="button">Delete</button><?php endif; ?>
    </div></td>
</tr>
<?php endforeach; ?>
</tbody></table>
<?php if (!$people): ?><div class="empty-inline" style="padding:25px;text-align:center;color:#8493a5">No users match the selected filters.</div><?php endif; ?>
</div>
<?php if ($totalPages > 1): ?><nav class="admin-pagination" aria-label="User pagination">
    <?php $paginationQuery = http_build_query(['search' => $search, 'role' => $roleFilter, 'status' => $statusFilter]); ?>
    <?php if ($page > 1): ?><a href="?<?php echo h($paginationQuery); ?>&page=<?php echo $page - 1; ?>">Prev</a><?php endif; ?>
    <?php for ($i = 1; $i <= $totalPages; $i++): ?><a class="<?php echo $i === $page ? 'active' : ''; ?>" href="?<?php echo h($paginationQuery); ?>&page=<?php echo $i; ?>"><?php echo $i; ?></a><?php endfor; ?>
    <?php if ($page < $totalPages): ?><a href="?<?php echo h($paginationQuery); ?>&page=<?php echo $page + 1; ?>">Next</a><?php endif; ?>
</nav><?php endif; ?>
</section>
</main></div>

<div class="user-modal-backdrop" id="editUserModal"><form class="user-modal" method="post"><?php echo csrf_field(); ?><h2>Edit user</h2><p>Update this user's account information.</p><input type="hidden" name="user_id" id="editUserId"><input type="hidden" name="edit_user" value="1"><div class="user-modal-field"><label>Full name</label><input name="full_name" id="editFullName" required></div><div class="user-modal-field"><label>Username</label><input name="username" id="editUsername" required></div><div class="user-modal-field"><label>Role</label><select name="role" id="editUserRole" style="width:100%;height:40px;border:1px solid #dce4ec;border-radius:8px;padding:0 11px"><option value="student">Student</option><option value="department">Department</option><option value="admin">Admin</option></select></div><div class="user-modal-field" id="editDepartmentField"><label>Assigned department</label><select name="department_id" id="editDepartmentId" style="width:100%;height:40px;border:1px solid #dce4ec;border-radius:8px;padding:0 11px"><option value="">Select department</option><?php foreach ($departments as $department): ?><option value="<?php echo (int)$department['id']; ?>"><?php echo h($department['department_name']); ?></option><?php endforeach; ?></select></div><div class="user-modal-actions"><button class="user-modal-button secondary" type="button" data-close-modal>Cancel</button><button class="user-modal-button" type="submit">Save changes</button></div></form></div>
<div class="user-modal-backdrop" id="createDepartmentUserModal"><form class="user-modal" method="post"><?php echo csrf_field(); ?><h2>Add department account</h2><p>Create an account assigned to one department.</p><input type="hidden" name="create_department_user" value="1"><div class="user-modal-field"><label>Full name</label><input name="full_name" required></div><div class="user-modal-field"><label>Username</label><input name="username" required></div><div class="user-modal-field"><label>Password</label><input name="password" type="password" minlength="8" required></div><div class="user-modal-field"><label>Department</label><select name="department_id" required style="width:100%;height:40px;border:1px solid #dce4ec;border-radius:8px;padding:0 11px"><option value="">Select department</option><?php foreach ($departments as $department): ?><option value="<?php echo (int)$department['id']; ?>"><?php echo h($department['department_name']); ?></option><?php endforeach; ?></select></div><div class="user-modal-actions"><button class="user-modal-button secondary" type="button" data-close-modal>Cancel</button><button class="user-modal-button" type="submit">Create account</button></div></form></div>
<div class="user-modal-backdrop" id="statusUserModal"><form class="user-modal" method="post"><?php echo csrf_field(); ?><h2 id="statusModalTitle">Change account status</h2><p id="statusModalText"></p><input type="hidden" name="user_id" id="statusUserId"><input type="hidden" name="account_status" id="statusValue"><input type="hidden" name="toggle_status" value="1"><div class="user-modal-actions"><button class="user-modal-button secondary" type="button" data-close-modal>Cancel</button><button class="user-modal-button" type="submit" id="statusConfirmButton">Confirm</button></div></form></div>
<div class="user-modal-backdrop" id="deleteUserModal"><form class="user-modal" method="post"><?php echo csrf_field(); ?><h2>Delete user?</h2><p>This permanently removes the selected user account. This action cannot be undone.</p><input type="hidden" name="user_id" id="deleteUserId"><input type="hidden" name="delete_user" value="1"><div class="user-modal-actions"><button class="user-modal-button secondary" type="button" data-close-modal>Cancel</button><button class="user-modal-button danger" type="submit">Delete user</button></div></form></div>
<?php if ($message): ?><div class="toast"><?php echo h($message); ?></div><?php endif; ?>
<?php if ($error): ?><div class="toast error"><?php echo h($error); ?></div><?php endif; ?>
<script src="admin.js"></script>
<script>
(() => {
    const openModal = modal => modal.classList.add('show');
    const closeModal = modal => modal.classList.remove('show');
    document.querySelectorAll('[data-close-modal]').forEach(button => button.addEventListener('click', () => closeModal(button.closest('.user-modal-backdrop'))));
    document.querySelectorAll('.user-modal-backdrop').forEach(modal => modal.addEventListener('click', event => { if (event.target === modal) closeModal(modal); }));
    const roleSelect = document.getElementById('editUserRole');
    const toggleDepartmentField = () => document.getElementById('editDepartmentField').style.display = roleSelect.value === 'department' ? 'block' : 'none';
    roleSelect.addEventListener('change', toggleDepartmentField);
    document.querySelectorAll('.edit-user').forEach(button => button.addEventListener('click', () => { const row = button.closest('tr'); document.getElementById('editUserId').value=row.dataset.userId; document.getElementById('editFullName').value=row.dataset.fullName; document.getElementById('editUsername').value=row.dataset.username; roleSelect.value=row.dataset.role; document.getElementById('editDepartmentId').value=row.dataset.departmentId || ''; toggleDepartmentField(); openModal(document.getElementById('editUserModal')); }));
    document.getElementById('openCreateDepartmentUser').addEventListener('click', () => openModal(document.getElementById('createDepartmentUserModal')));
    document.querySelectorAll('.toggle-user').forEach(button => button.addEventListener('click', () => { const row=button.closest('tr'); const activate=row.dataset.status !== 'active'; document.getElementById('statusUserId').value=row.dataset.userId; document.getElementById('statusValue').value=activate?'active':'inactive'; document.getElementById('statusModalTitle').textContent=activate?'Activate account?':'Deactivate account?'; document.getElementById('statusModalText').textContent=activate?'This user will be allowed to sign in again.':'This user will no longer be able to sign in.'; document.getElementById('statusConfirmButton').textContent=activate?'Activate':'Deactivate'; openModal(document.getElementById('statusUserModal')); }));
    document.querySelectorAll('.delete-user').forEach(button => button.addEventListener('click', () => { document.getElementById('deleteUserId').value=button.closest('tr').dataset.userId; openModal(document.getElementById('deleteUserModal')); }));
    setTimeout(() => document.querySelectorAll('.toast').forEach(toast => toast.remove()), 3500);
})();
</script>
</body></html>
