<?php
session_start();
require_once '../db.php';
require_once '../auth.php';

require_login('admin');
require_once '../notification_helper.php';

header('Content-Type: application/json');

mysqli_query($db, "CREATE TABLE IF NOT EXISTS complaint_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    complaint_id INT NOT NULL,
    sender_id INT NOT NULL,
    sender_role ENUM('student','admin','department') NOT NULL,
    message TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX complaint_idx (complaint_id),
    INDEX sender_idx (sender_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
mysqli_query($db, "ALTER TABLE complaint_messages MODIFY sender_role ENUM('student','admin','department') NOT NULL");

$complaintId = (int)($_REQUEST['complaint_id'] ?? 0);
if ($complaintId <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid complaint.']);
    exit;
}
$exists = mysqli_query($db, "SELECT id FROM complaints WHERE id = " . $complaintId . " LIMIT 1");
if (!mysqli_fetch_assoc($exists)) {
    http_response_code(404);
    echo json_encode(['error' => 'Complaint not found.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $message = trim($_POST['message'] ?? '');
    if ($message === '') {
        http_response_code(400);
        echo json_encode(['error' => 'Please enter a response.']);
        exit;
    }
    $adminId = (int)$_SESSION['user_id'];
    $statement = mysqli_prepare($db, "INSERT INTO complaint_messages (complaint_id, sender_id, sender_role, message) VALUES (?, ?, 'admin', ?)");
    mysqli_stmt_bind_param($statement, 'iis', $complaintId, $adminId, $message);
    mysqli_stmt_execute($statement);
    mysqli_stmt_close($statement);
    $complaint = mysqli_fetch_assoc(mysqli_query($db, "SELECT user_id, reference_number, department_id, status FROM complaints WHERE id = " . $complaintId . " LIMIT 1"));
    createNotification($db, (int)$complaint['user_id'], 'Admin responded to your complaint', 'Your complaint ' . $complaint['reference_number'] . ' has a new response.', 'Complaint Response');
    if (($complaint['status'] ?? 'Pending') !== 'Pending' && (int)($complaint['department_id'] ?? 0) > 0) {
        notifyRole($db, 'department', 'Admin responded to a forwarded complaint', 'The complaint ' . $complaint['reference_number'] . ' has a new admin response.', 'Complaint Response', (int)$complaint['department_id']);
    }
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
$hasAdminResponse = false;
foreach ($messages as $message) {
    if ($message['sender_role'] === 'admin') {
        $hasAdminResponse = true;
        break;
    }
}
echo json_encode(['messages' => $messages, 'has_admin_response' => $hasAdminResponse]);
