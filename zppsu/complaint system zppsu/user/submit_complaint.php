<?php
session_start();
require_once '../db.php';
require_once '../auth.php';
require_once '../complaint_category_helper.php';
require_once 'complaint_attachment_helper.php';
require_once '../notification_helper.php';

require_login('student');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: dashboard.php");
    exit;
}

$category = trim($_POST['category'] ?? '');
$departmentId = filter_input(INPUT_POST, 'department_id', FILTER_VALIDATE_INT);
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

if (!$categoryExists || !$departmentId || $subject === '' || $description === '') {
    $_SESSION['complaint_error'] = 'Please complete all complaint fields.';
    header("Location: dashboard.php#complaints");
    exit;
}

$departmentCheck = mysqli_prepare($db, "SELECT id FROM departments WHERE id = ? LIMIT 1");
mysqli_stmt_bind_param($departmentCheck, 'i', $departmentId);
mysqli_stmt_execute($departmentCheck);
$departmentExists = mysqli_fetch_assoc(mysqli_stmt_get_result($departmentCheck));
mysqli_stmt_close($departmentCheck);
if (!$departmentExists) {
    $_SESSION['complaint_error'] = 'Please select a valid department.';
    header("Location: dashboard.php#complaints");
    exit;
}

$reference = 'ZP-' . date('Y') . '-' . strtoupper(substr(bin2hex(random_bytes(5)), 0, 6));
mysqli_begin_transaction($db);
$submissionFailed = false;
try {
    $stmt = mysqli_prepare(
        $db,
        "INSERT INTO complaints
         (reference_number, user_id, subject, category, description, department_id, status)
         VALUES (?, ?, ?, ?, ?, ?, 'Under Review')"
    );
    if (!$stmt) {
        throw new RuntimeException('Unable to prepare complaint submission.');
    }
    mysqli_stmt_bind_param($stmt, 'sisssi', $reference, $_SESSION['user_id'], $subject, $category, $description, $departmentId);
    if (!mysqli_stmt_execute($stmt)) {
        throw new RuntimeException('Unable to save complaint.');
    }
    $complaintId = (int)mysqli_insert_id($db);
    mysqli_stmt_close($stmt);

    $history = mysqli_prepare(
        $db,
        "INSERT INTO complaint_updates
         (complaint_id, user_id, old_status, new_status, remarks)
         VALUES (?, ?, 'Pending', 'Under Review', 'Automatically assigned to the selected department')"
    );
    if (!$history) {
        throw new RuntimeException('Unable to record complaint assignment.');
    }
    mysqli_stmt_bind_param($history, 'ii', $complaintId, $_SESSION['user_id']);
    if (!mysqli_stmt_execute($history)) {
        throw new RuntimeException('Unable to record complaint assignment.');
    }
    mysqli_stmt_close($history);
    mysqli_commit($db);
} catch (Throwable $error) {
    mysqli_rollback($db);
    error_log('Complaint submission failed: ' . $error->getMessage());
    $submissionFailed = true;
}

if ($submissionFailed) {
    $_SESSION['complaint_error'] = 'The complaint could not be saved. Please try again.';
} else {
    $attachmentErrors = saveComplaintAttachments($db, $complaintId, $_FILES['attachments'] ?? ['name' => []], __DIR__ . '/../uploads/complaints');
    $_SESSION['complaint_success'] = "Complaint submitted and assigned for review. Reference: {$reference}";
    notifyRole(
        $db,
        'department',
        'Complaint assigned',
        'Complaint ' . $reference . ' was automatically assigned to your department and requires review.',
        'Forwarded Complaint',
        (int)$departmentId
    );
    notifyRole($db, 'admin', 'New complaint submitted', "A new {$category} concern was submitted: {$reference}.", 'New Complaint');
    if ($attachmentErrors) {
        $_SESSION['complaint_error'] = implode(' ', $attachmentErrors);
    }
}

header("Location: dashboard.php");
exit;
