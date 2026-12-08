<?php
session_start();
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/notification_helper.php';

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}
ensureNotificationsTable($db);
header('Content-Type: application/json');
$userId = (int)$_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_read'])) {
    mysqli_query($db, "UPDATE notifications SET is_read = 1 WHERE user_id = " . $userId);
    echo json_encode(['success' => true]);
    exit;
}

mysqli_query($db, "ALTER TABLE notifications ADD COLUMN IF NOT EXISTS is_read TINYINT(1) NOT NULL DEFAULT 0");
$statement = mysqli_prepare($db, "SELECT id, title, message, notification_type, is_read, created_at FROM notifications WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT 20");
mysqli_stmt_bind_param($statement, 'i', $userId);
mysqli_stmt_execute($statement);
$notifications = [];
$result = mysqli_stmt_get_result($statement);
while ($row = mysqli_fetch_assoc($result)) {
    $row['id'] = (int)$row['id'];
    $row['is_read'] = (int)$row['is_read'];
    $notifications[] = $row;
}
mysqli_stmt_close($statement);
$unread = (int)mysqli_fetch_row(mysqli_query($db, "SELECT COUNT(*) FROM notifications WHERE user_id = {$userId} AND is_read = 0"))[0];
echo json_encode(['notifications' => $notifications, 'unread' => $unread]);
