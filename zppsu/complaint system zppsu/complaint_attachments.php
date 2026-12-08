<?php
session_start();
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/user/complaint_attachment_helper.php';

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    exit('Unauthorized');
}

$role = $_SESSION['role'] ?? '';
$complaintId = (int)($_GET['complaint_id'] ?? 0);
$attachmentId = (int)($_GET['attachment_id'] ?? 0);

function complaintAttachmentAllowed(mysqli $db, int $complaintId, string $role): bool
{
    if ($role === 'admin') {
        $statement = mysqli_prepare($db, "SELECT id FROM complaints WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($statement, 'i', $complaintId);
    } elseif ($role === 'department') {
        $departmentId = (int)($_SESSION['department_id'] ?? 0);
        $statement = mysqli_prepare($db, "SELECT id FROM complaints WHERE id = ? AND department_id = ? AND status <> 'Pending' LIMIT 1");
        mysqli_stmt_bind_param($statement, 'ii', $complaintId, $departmentId);
    } elseif ($role === 'student') {
        $userId = (int)($_SESSION['user_id'] ?? 0);
        $statement = mysqli_prepare($db, "SELECT id FROM complaints WHERE id = ? AND user_id = ? LIMIT 1");
        mysqli_stmt_bind_param($statement, 'ii', $complaintId, $userId);
    } else {
        return false;
    }
    mysqli_stmt_execute($statement);
    $allowed = (bool)mysqli_fetch_assoc(mysqli_stmt_get_result($statement));
    mysqli_stmt_close($statement);
    return $allowed;
}

if ($complaintId <= 0) {
    http_response_code(400);
    exit('Complaint ID is required');
}
if (!complaintAttachmentAllowed($db, $complaintId, $role)) {
    http_response_code(403);
    exit('You cannot view this complaint');
}

$uploadsDirectory = __DIR__ . '/uploads/complaints';
ensureComplaintAttachmentTable($db);

if ($attachmentId > 0) {
    $statement = mysqli_prepare($db, "SELECT original_name, stored_name, file_type FROM complaint_attachments WHERE id = ? AND complaint_id = ? LIMIT 1");
    mysqli_stmt_bind_param($statement, 'ii', $attachmentId, $complaintId);
    mysqli_stmt_execute($statement);
    $attachment = mysqli_fetch_assoc(mysqli_stmt_get_result($statement));
    mysqli_stmt_close($statement);
    if (!$attachment || basename($attachment['stored_name']) !== $attachment['stored_name']) {
        http_response_code(404);
        exit('Attachment not found');
    }
    $path = $uploadsDirectory . '/' . $attachment['stored_name'];
    if (!is_file($path)) {
        http_response_code(404);
        exit('Attachment file not found');
    }
    header('Content-Type: ' . $attachment['file_type']);
    header('Content-Disposition: attachment; filename="' . str_replace(['"', "\r", "\n"], '', $attachment['original_name']) . '"');
    header('Content-Length: ' . filesize($path));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    readfile($path);
    exit;
}

$statement = mysqli_prepare($db, "SELECT id, original_name, file_type, file_size FROM complaint_attachments WHERE complaint_id = ? ORDER BY uploaded_at ASC, id ASC");
mysqli_stmt_bind_param($statement, 'i', $complaintId);
mysqli_stmt_execute($statement);
$attachments = [];
$result = mysqli_stmt_get_result($statement);
while ($row = mysqli_fetch_assoc($result)) {
    $row['file_size'] = (int)$row['file_size'];
    $attachments[] = $row;
}
mysqli_stmt_close($statement);
header('Content-Type: application/json');
echo json_encode(['attachments' => $attachments]);
