<?php
session_start();
require_once '../db.php';
require_once '../auth.php';

require_login('student');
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
$userId = (int)$_SESSION['user_id'];
if ($complaintId <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid complaint.']);
    exit;
}

$ownership = mysqli_prepare($db, "SELECT id FROM complaints WHERE id = ? AND user_id = ? LIMIT 1");
mysqli_stmt_bind_param($ownership, 'ii', $complaintId, $userId);
mysqli_stmt_execute($ownership);
$owned = mysqli_fetch_assoc(mysqli_stmt_get_result($ownership));
mysqli_stmt_close($ownership);
if (!$owned) {
    http_response_code(403);
    echo json_encode(['error' => 'You cannot access this complaint.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $message = trim($_POST['message'] ?? '');
    if ($message === '') {
        http_response_code(400);
        echo json_encode(['error' => 'Please enter a message.']);
        exit;
    }
    $statement = mysqli_prepare($db, "INSERT INTO complaint_messages (complaint_id, sender_id, sender_role, message) VALUES (?, ?, 'student', ?)");
    mysqli_stmt_bind_param($statement, 'iis', $complaintId, $userId, $message);
    mysqli_stmt_execute($statement);
    mysqli_stmt_close($statement);
    $complaint = mysqli_fetch_assoc(mysqli_query($db, "SELECT reference_number, department_id, status FROM complaints WHERE id = " . $complaintId . " LIMIT 1"));
    $reference = $complaint['reference_number'] ?? 'complaint #' . $complaintId;
    if (($complaint['status'] ?? 'Pending') !== 'Pending' && (int)($complaint['department_id'] ?? 0) > 0) {
        notifyRole($db, 'department', 'Student replied to a forwarded complaint', 'Student reply received for ' . $reference . '.', 'Complaint Reply', (int)$complaint['department_id']);
    } else {
        notifyRole($db, 'admin', 'Student replied to a complaint', 'Student reply received for ' . $reference . '.', 'Complaint Reply');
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
echo json_encode(['messages' => $messages]);
