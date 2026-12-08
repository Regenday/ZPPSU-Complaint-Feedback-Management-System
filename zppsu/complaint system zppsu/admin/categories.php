<?php
session_start();
require_once '../db.php';
require_once '../auth.php';
require_once '../complaint_category_helper.php';
require_login('admin');

$message = '';
$messageType = 'success';
$showCategoryForm = false;
$showCategoryEditId = 0;
if (isset($_SESSION['category_management_flash'])) {
    $flash = $_SESSION['category_management_flash'];
    $message = $flash['message'];
    $messageType = $flash['type'];
    $showCategoryForm = !empty($flash['show_add']);
    $showCategoryEditId = (int)($flash['edit_id'] ?? 0);
    unset($_SESSION['category_management_flash']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf();
    $action = $_POST['action'] ?? '';
    $categoryId = filter_input(INPUT_POST, 'category_id', FILTER_VALIDATE_INT);
    $categoryName = trim($_POST['category_name'] ?? '');

    if ($action === 'add' || $action === 'edit') {
        if ($categoryName === '' || mb_strlen($categoryName) > 100) {
            $message = 'Enter a complaint category of 1 to 100 characters.';
            $messageType = 'error';
        } else {
            $duplicate = mysqli_prepare(
                $db,
                'SELECT id FROM complaint_categories WHERE category_name = ? AND (? = 0 OR id <> ?) LIMIT 1'
            );
            $duplicateId = $action === 'edit' ? (int)$categoryId : 0;
            mysqli_stmt_bind_param($duplicate, 'sii', $categoryName, $duplicateId, $duplicateId);
            mysqli_stmt_execute($duplicate);
            $duplicateRow = mysqli_fetch_assoc(mysqli_stmt_get_result($duplicate));
            mysqli_stmt_close($duplicate);

            if ($duplicateRow) {
                $message = 'A complaint category with that name already exists.';
                $messageType = 'error';
            } elseif ($action === 'add') {
                $insert = mysqli_prepare($db, 'INSERT INTO complaint_categories (category_name, created_by) VALUES (?, ?)');
                mysqli_stmt_bind_param($insert, 'si', $categoryName, $_SESSION['user_id']);
                if (mysqli_stmt_execute($insert)) {
                    $message = 'Complaint category added. It is now available in student complaint forms.';
                } else {
                    $message = mysqli_stmt_errno($insert) === 1062
                        ? 'A complaint category with that name already exists.'
                        : 'Unable to add the complaint category. Please try again.';
                    $messageType = 'error';
                }
                mysqli_stmt_close($insert);
            } elseif (!$categoryId || $categoryId <= 0) {
                $message = 'Select a valid complaint category.';
                $messageType = 'error';
            } else {
                mysqli_begin_transaction($db);
                try {
                    $current = mysqli_prepare($db, 'SELECT category_name FROM complaint_categories WHERE id = ? LIMIT 1 FOR UPDATE');
                    mysqli_stmt_bind_param($current, 'i', $categoryId);
                    mysqli_stmt_execute($current);
                    $currentCategory = mysqli_fetch_assoc(mysqli_stmt_get_result($current));
                    mysqli_stmt_close($current);

                    if (!$currentCategory) {
                        throw new RuntimeException('The complaint category no longer exists.');
                    }

                    $updateCategory = mysqli_prepare($db, 'UPDATE complaint_categories SET category_name = ? WHERE id = ?');
                    mysqli_stmt_bind_param($updateCategory, 'si', $categoryName, $categoryId);
                    if (!mysqli_stmt_execute($updateCategory)) {
                        throw new RuntimeException('Unable to save the complaint category name.');
                    }
                    mysqli_stmt_close($updateCategory);

                    $updateComplaints = mysqli_prepare($db, 'UPDATE complaints SET category = ? WHERE category = ?');
                    mysqli_stmt_bind_param($updateComplaints, 'ss', $categoryName, $currentCategory['category_name']);
                    if (!mysqli_stmt_execute($updateComplaints)) {
                        throw new RuntimeException('Unable to update existing complaint category labels.');
                    }
                    mysqli_stmt_close($updateComplaints);
                    mysqli_commit($db);
                    $message = 'Complaint category updated. Existing complaint records were retained and updated.';
                } catch (Throwable $error) {
                    mysqli_rollback($db);
                    error_log('Complaint category update failed: ' . $error->getMessage());
                    $message = $error instanceof RuntimeException
                        ? $error->getMessage()
                        : 'Unable to update the complaint category. Please try again.';
                    $messageType = 'error';
                }
            }
        }
    } elseif ($action === 'delete') {
        if (!$categoryId || $categoryId <= 0) {
            $message = 'Select a valid complaint category.';
            $messageType = 'error';
        } else {
            mysqli_begin_transaction($db);
            try {
                $current = mysqli_prepare($db, 'SELECT category_name FROM complaint_categories WHERE id = ? LIMIT 1 FOR UPDATE');
                mysqli_stmt_bind_param($current, 'i', $categoryId);
                mysqli_stmt_execute($current);
                $currentCategory = mysqli_fetch_assoc(mysqli_stmt_get_result($current));
                mysqli_stmt_close($current);

                if (!$currentCategory) {
                    throw new RuntimeException('The complaint category no longer exists.');
                }
                $usage = mysqli_prepare($db, 'SELECT COUNT(*) FROM complaints WHERE category = ?');
                mysqli_stmt_bind_param($usage, 's', $currentCategory['category_name']);
                mysqli_stmt_execute($usage);
                $complaintCount = (int)mysqli_fetch_row(mysqli_stmt_get_result($usage))[0];
                mysqli_stmt_close($usage);

                if ($complaintCount > 0) {
                    mysqli_rollback($db);
                    $message = 'This category is used by ' . $complaintCount . ' complaint(s) and cannot be deleted.';
                    $messageType = 'error';
                } else {
                    $delete = mysqli_prepare($db, 'DELETE FROM complaint_categories WHERE id = ?');
                    mysqli_stmt_bind_param($delete, 'i', $categoryId);
                    if (!mysqli_stmt_execute($delete)) {
                        throw new RuntimeException('Unable to delete the complaint category.');
                    }
                    mysqli_stmt_close($delete);
                    mysqli_commit($db);
                    $message = 'Unused complaint category deleted.';
                }
            } catch (Throwable $error) {
                mysqli_rollback($db);
                error_log('Complaint category deletion failed: ' . $error->getMessage());
                $message = $error instanceof RuntimeException
                    ? $error->getMessage()
                    : 'Unable to delete the complaint category. Please try again.';
                $messageType = 'error';
            }
        }
    } else {
        $message = 'Choose a valid complaint category action.';
        $messageType = 'error';
    }

    $_SESSION['category_management_flash'] = [
        'type' => $messageType,
        'message' => $message,
        'show_add' => $action === 'add' && $messageType === 'error',
        'edit_id' => $action === 'edit' && $messageType === 'error' ? (int)$categoryId : 0
    ];
    header('Location: categories.php');
    exit;
}

$categories = getComplaintCategories($db);
function categoryEscape($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Complaint Categories | Admin</title>
    <link rel="stylesheet" href="admin.css">
    <link rel="stylesheet" href="management-actions.css">
    <style>
        .category-actions{padding:28px 36px;display:flex;justify-content:space-between;align-items:center;gap:16px}.category-actions h1{font-size:25px;margin:0}.category-actions p{font-size:12px;color:#8493a5}
        .category-toggle-button{height:40px;border:0;border-radius:8px;background:#173b60;color:#fff;padding:0 15px;font-size:11px;font-weight:700;cursor:pointer}
        .category-card{margin:0 36px 22px;background:#fff;border:1px solid #e6ebf1;border-radius:12px;overflow:hidden}
        .category-card-head{padding:19px 22px;border-bottom:1px solid #edf0f4}.category-card-head h2{font-size:14px;margin:0 0 5px}.category-card-head p{font-size:11px;color:#8493a5;margin:0}
        .category-card-body{padding:20px 22px}.category-add-form{display:grid;grid-template-columns:minmax(200px,1fr) auto;gap:10px;align-items:end}
        .category-field label{display:block;font-size:10px;color:#526983;font-weight:700;margin-bottom:7px}.category-field input{width:100%;height:39px;border:1px solid #dce4ec;border-radius:8px;padding:0 10px;background:#fff;color:#29415d;font:inherit;font-size:12px}
        .category-button{min-height:39px;border:0;border-radius:8px;background:#173b60;color:#fff;padding:0 15px;font-size:11px;font-weight:700;cursor:pointer}
        .category-button.danger{background:#fff;border:1px solid #e4bcbc;color:#a63e3e}
        .category-message{margin:0 36px 16px;padding:11px 14px;border-radius:8px;font-size:12px}.category-message.success{background:#eef9f3;color:#287a59}.category-message.error{background:#fff0ef;color:#a93226}
        .category-table{width:100%;border-collapse:collapse}.category-table th,.category-table td{padding:12px 14px;text-align:left;border-bottom:1px solid #edf0f4;font-size:11px}.category-table th{color:#8493a5;background:#f8fafc;font-size:9px;letter-spacing:.7px}.category-table td{color:#526983}
        .category-edit-form input{width:min(230px,32vw)}
        .category-usage{color:#8493a5}
        @media(max-width:700px){.category-actions{padding:23px 18px;align-items:flex-start;flex-direction:column}.category-card,.category-message{margin-left:18px;margin-right:18px}.category-add-form{grid-template-columns:1fr}.category-card-body{padding:16px}.category-edit-form{flex-wrap:wrap}.category-edit-form input{width:100%}}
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
            <a class="nav-link active" href="categories.php"><span class="nav-icon">▧</span>Complaint Categories</a>
            <a class="nav-link" href="programs.php"><span class="nav-icon">▤</span>Academic Programs</a>
            <a class="nav-link" href="settings.php"><span class="nav-icon">⚙</span>Settings</a>
        </nav>
    </aside>
    <main class="admin-main">
        <header class="topbar"><div class="topbar-left"><button class="mobile-menu" id="mobileMenu" type="button" aria-label="Open navigation">☰</button><div><span class="top-eyebrow">ADMINISTRATION</span><strong>Complaint Categories</strong></div></header>
        <div class="category-actions"><div><h1>Complaint Categories</h1><p>Add, rename, or remove categories without damaging existing complaint records.</p></div><button class="category-toggle-button" type="button" data-toggle-target="addCategoryPanel" data-open-label="Close form" data-close-label="+ Add category" aria-controls="addCategoryPanel" aria-expanded="<?php echo $showCategoryForm ? 'true' : 'false'; ?>"><?php echo $showCategoryForm ? 'Close form' : '+ Add category'; ?></button></div>
        <section class="category-card" id="addCategoryPanel" <?php echo $showCategoryForm ? '' : 'hidden'; ?>>
            <div class="category-card-head"><h2>Add category</h2><p>New categories are immediately available in student complaint forms.</p></div>
            <div class="category-card-body">
                <form class="category-add-form" method="post">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="add">
                    <div class="category-field"><label for="newCategoryName">Category name</label><input id="newCategoryName" name="category_name" maxlength="100" required></div>
                    <button class="category-button" type="submit">Add category</button>
                </form>
            </div>
        </section>
        <section class="category-card">
            <div class="category-card-head"><h2>Category list</h2><p>Renaming a category also updates its existing complaint records.</p></div>
            <?php if ($categories): ?>
                <div class="table-scroll"><table class="category-table"><thead><tr><th>CATEGORY</th><th>RECORDS</th><th>ACTIONS</th></tr></thead><tbody>
                    <?php foreach ($categories as $category): ?>
                        <?php
                        $usage = mysqli_prepare($db, 'SELECT COUNT(*) FROM complaints WHERE category = ?');
                        mysqli_stmt_bind_param($usage, 's', $category['category_name']);
                        mysqli_stmt_execute($usage);
                        $usageCount = (int)mysqli_fetch_row(mysqli_stmt_get_result($usage))[0];
                        mysqli_stmt_close($usage);
                        ?>
                        <tr>
                            <td><strong><?php echo categoryEscape($category['category_name']); ?></strong></td>
                            <td class="category-usage"><?php echo number_format($usageCount); ?> complaint(s)</td>
                            <td>
                                <div class="management-action-buttons">
                                    <button class="management-action-button" type="button" data-edit-target="editCategory<?php echo (int)$category['id']; ?>" <?php echo $showCategoryEditId === (int)$category['id'] ? 'hidden' : ''; ?>>Edit</button>
                                    <form method="post" data-confirmation-title="Delete category?" data-confirmation-message="This permanently deletes the complaint category. Categories used by complaints cannot be deleted." data-confirmation-label="Delete">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="category_id" value="<?php echo (int)$category['id']; ?>">
                                        <button class="management-action-button danger" type="submit" <?php echo $usageCount > 0 ? 'disabled title="This category is used by existing complaints"' : ''; ?>>Delete</button>
                                    </form>
                                </div>
                                <form id="editCategory<?php echo (int)$category['id']; ?>" class="management-entity-form category-edit-form" method="post" role="dialog" aria-modal="false" aria-labelledby="editCategoryTitle<?php echo (int)$category['id']; ?>" <?php echo $showCategoryEditId === (int)$category['id'] ? '' : 'hidden'; ?>>
                                    <div class="management-edit-toast-heading"><strong id="editCategoryTitle<?php echo (int)$category['id']; ?>">Edit complaint category</strong><span>Update the category name. Existing complaints will be retained.</span></div>
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="action" value="edit">
                                    <input type="hidden" name="category_id" value="<?php echo (int)$category['id']; ?>">
                                    <label class="management-edit-field">Category name<input name="category_name" value="<?php echo categoryEscape($category['category_name']); ?>" maxlength="100" aria-label="New name for <?php echo categoryEscape($category['category_name']); ?>" required></label>
                                    <div class="management-edit-actions"><button class="management-action-button" type="button" data-edit-cancel>Cancel</button><button class="management-action-button" type="submit">Save changes</button></div>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody></table></div>
            <?php else: ?>
                <div class="category-card-body">No complaint categories have been added.</div>
            <?php endif; ?>
        </section>
    </main>
</div>
<?php if ($message !== ''): ?><div class="management-result-toast <?php echo categoryEscape($messageType); ?>" role="status"><?php echo categoryEscape($message); ?></div><?php endif; ?>
<?php require __DIR__ . '/management_confirmation.php'; ?>
<script src="admin.js"></script>
</body>
</html>
