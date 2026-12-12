<?php

function ensureNotificationsTable(mysqli $db): void
{
    if (!mysqli_query($db, "CREATE TABLE IF NOT EXISTS notifications (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        title VARCHAR(150) NOT NULL,
        message TEXT NOT NULL,
        notification_type VARCHAR(80) NOT NULL DEFAULT 'Complaint',
        is_read TINYINT(1) NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX notification_user_idx (user_id),
        INDEX notification_read_idx (is_read)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4")) {
        throw new RuntimeException('Unable to prepare notifications: ' . mysqli_error($db));
    }
}

function createNotification(mysqli $db, int $userId, string $title, string $message, string $type = 'Complaint'): bool
{
    $preferenceColumns = [
        'Complaint Response' => 'complaint_responses',
        'Complaint Update' => 'complaint_updates',
        'Feedback Update' => 'feedback_updates'
    ];
    if (isset($preferenceColumns[$type])) {
        $column = $preferenceColumns[$type];
        $columns = mysqli_query($db, "SHOW COLUMNS FROM user_settings LIKE '" . $column . "'");
        if ($columns && mysqli_num_rows($columns) > 0) {
            $preference = mysqli_prepare($db, "SELECT {$column} AS enabled FROM user_settings WHERE user_id = ? LIMIT 1");
            if ($preference) {
                mysqli_stmt_bind_param($preference, 'i', $userId);
                mysqli_stmt_execute($preference);
                $settings = mysqli_fetch_assoc(mysqli_stmt_get_result($preference));
                mysqli_stmt_close($preference);
                if ($settings && (int)$settings['enabled'] !== 1) {
                    mysqli_free_result($columns);
                    return true;
                }
            }
        }
        if ($columns) mysqli_free_result($columns);
    }

    ensureNotificationsTable($db);
    $statement = mysqli_prepare($db, "INSERT INTO notifications (user_id, title, message, notification_type, is_read) VALUES (?, ?, ?, ?, 0)");
    if (!$statement) return false;
    mysqli_stmt_bind_param($statement, 'isss', $userId, $title, $message, $type);
    $ok = mysqli_stmt_execute($statement);
    mysqli_stmt_close($statement);
    return $ok;
}

function notifyUsers(mysqli $db, array $users, string $title, string $message, string $type = 'Complaint'): void
{
    foreach (array_unique(array_filter($users)) as $userId) {
        createNotification($db, (int)$userId, $title, $message, $type);
    }
}

function notifyRole(mysqli $db, string $role, string $title, string $message, string $type = 'Complaint', ?int $departmentId = null): void
{
    if ($departmentId !== null) {
        $statement = mysqli_prepare($db, "SELECT id FROM users WHERE role = ? AND department_id = ? AND account_status = 'active'");
        if (!$statement) return;
        mysqli_stmt_bind_param($statement, 'si', $role, $departmentId);
    } else {
        $statement = mysqli_prepare($db, "SELECT id FROM users WHERE role = ? AND account_status = 'active'");
        if (!$statement) return;
        mysqli_stmt_bind_param($statement, 's', $role);
    }
    if (!mysqli_stmt_execute($statement)) {
        mysqli_stmt_close($statement);
        return;
    }
    $users = [];
    $result = mysqli_stmt_get_result($statement);
    while ($row = mysqli_fetch_assoc($result)) $users[] = (int)$row['id'];
    mysqli_stmt_close($statement);
    notifyUsers($db, $users, $title, $message, $type);
}

