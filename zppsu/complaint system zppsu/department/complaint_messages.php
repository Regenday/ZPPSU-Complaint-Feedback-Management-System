<?php
session_start();
require_once '../db.php';
require_once '../auth.php';

require_login('department');
require_once '../notification_helper.php';
header('Content-Type: application/json');

mysqli_query($db, "ALTER TABLE complaint_messages MODIFY sender_role ENUM('student','admin','department') NOT NULL");

$departmentId = (int)($_SESSION['department_id'] ?? 0);
$complaintId = (int)($_REQUEST['complaint_id'] ?? 0);
if ($departmentId <= 0 || $complaintId <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid complaint or department.']);
    exit;
}

$ownership = mysqli_prepare($db, "SELECT id FROM complaints WHERE id = ? AND department_id = ? AND status <> 'Pending' LIMIT 1");
mysqli_stmt_bind_param($ownership, 'ii', $complaintId, $departmentId);
mysqli_stmt_execute($ownership);
$assigned = mysqli_fetch_assoc(mysqli_stmt_get_result($ownership));
mysqli_stmt_close($ownership);
if (!$assigned) {
    http_response_code(403);
    echo json_encode(['error' => 'This complaint is not assigned to your department.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $message = trim($_POST['message'] ?? '');
    if ($message === '') {
        http_response_code(400);
        echo json_encode(['error' => 'Please enter a response.']);
        exit;
    }
    $senderId = (int)$_SESSION['user_id'];
    $statement = mysqli_prepare($db, "INSERT INTO complaint_messages (complaint_id, sender_id, sender_role, message) VALUES (?, ?, 'department', ?)");
    mysqli_stmt_bind_param($statement, 'iis', $complaintId, $senderId, $message);
    mysqli_stmt_execute($statement);
    mysqli_stmt_close($statement);
    $complaint = mysqli_fetch_assoc(mysqli_query($db, "SELECT user_id, reference_number FROM complaints WHERE id = " . $complaintId . " LIMIT 1"));
    createNotification($db, (int)$complaint['user_id'], 'Department responded to your complaint', 'The assigned department replied to ' . $complaint['reference_number'] . '.', 'Complaint Response');
    notifyRole($db, 'admin', 'Department replied to a complaint', 'The department responded to ' . $complaint['reference_number'] . '.', 'Complaint Reply');
    echo json_encode(['success' => true]);
    exit;
}

$messages = [];
$statement = mysqli_prepare($db, "SELECT sender_role, message, created_at FROM complaint_messages WHERE complaint_id = ? ORDER BY created_at ASC, id ASC");
mysqli_stmt_bind_param($statement, 'i', $complaintId);
mysqli_stmt_execute($statement);
$result = mysqli_stmt_get_result($statement);
while ($row = mysqli_fetch_assoc($result)) {
    $row['created_at'] = date('M j, Y, g:i A', strtotime($row['created_at']));
    $messages[] = $row;
}
mysqli_stmt_close($statement);
echo json_encode(['messages' => $messages]);
