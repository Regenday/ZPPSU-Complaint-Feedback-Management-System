<?php
session_start();
require_once '../db.php';
require_once '../auth.php';
require_once '../complaint_category_helper.php';
require_once '../department_helper.php';
require_once 'complaint_attachment_helper.php';

require_login('student');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: my_complaints.php');
    exit;
}
require_valid_csrf();

$complaintId = (int)($_POST['complaint_id'] ?? 0);
$departmentId = filter_input(INPUT_POST, 'department_id', FILTER_VALIDATE_INT);
$category = trim($_POST['category'] ?? '');
$subject = trim($_POST['subject'] ?? '');
$description = trim($_POST['details'] ?? '');
$categoryCheck = mysqli_prepare($db, 'SELECT id FROM complaint_categories WHERE category_name = ? LIMIT 1');
if (!$categoryCheck) {
    throw new RuntimeException('Unable to validate complaint category: ' . mysqli_error($db));
}
mysqli_stmt_bind_param($categoryCheck, 's', $category);
if (!mysqli_stmt_execute($categoryCheck)) {
    $error = mysqli_stmt_error($categoryCheck);
    mysqli_stmt_close($categoryCheck);
    throw new RuntimeException('Unable to validate complaint category: ' . $error);
}
$categoryExists = mysqli_fetch_assoc(mysqli_stmt_get_result($categoryCheck));
mysqli_stmt_close($categoryCheck);

$check = mysqli_prepare($db, "SELECT id FROM complaints WHERE id = ? AND user_id = ? AND status = 'Pending' LIMIT 1");
mysqli_stmt_bind_param($check, 'ii', $complaintId, $_SESSION['user_id']);
mysqli_stmt_execute($check);
$owned = mysqli_fetch_assoc(mysqli_stmt_get_result($check));
mysqli_stmt_close($check);

$departmentCheck = mysqli_prepare($db, "SELECT id FROM departments WHERE id = ? LIMIT 1");
mysqli_stmt_bind_param($departmentCheck, 'i', $departmentId);
mysqli_stmt_execute($departmentCheck);
$validDepartment = mysqli_fetch_assoc(mysqli_stmt_get_result($departmentCheck));
mysqli_stmt_close($departmentCheck);

if (!$owned || !$departmentId || !$validDepartment || !$categoryExists || $subject === '' || $description === '') {
    $_SESSION['complaint_error'] = 'This complaint can only be edited while Pending, and all fields are required.';
    header('Location: my_complaints.php');
    exit;
}

$statement = mysqli_prepare($db, "UPDATE complaints SET category = ?, department_id = ?, subject = ?, description = ?, updated_at = NOW() WHERE id = ? AND user_id = ? AND status = 'Pending'");
mysqli_stmt_bind_param($statement, 'sissii', $category, $departmentId, $subject, $description, $complaintId, $_SESSION['user_id']);
if (!mysqli_stmt_execute($statement)) {
    mysqli_stmt_close($statement);
    $_SESSION['complaint_error'] = 'The complaint could not be updated.';
    header('Location: my_complaints.php');
    exit;
}
mysqli_stmt_close($statement);

$attachmentErrors = saveComplaintAttachments($db, $complaintId, $_FILES['attachments'] ?? ['name' => []], __DIR__ . '/../uploads/complaints');
$_SESSION['complaint_success'] = 'Complaint updated successfully.';
if ($attachmentErrors) $_SESSION['complaint_error'] = implode(' ', $attachmentErrors);
header('Location: my_complaints.php');
exit;