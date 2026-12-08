<?php

function ensureUserSettingsSchema(mysqli $db): void
{
    $create = "CREATE TABLE IF NOT EXISTS user_settings (
        user_id INT NOT NULL PRIMARY KEY,
        complaint_updates TINYINT(1) NOT NULL DEFAULT 1,
        complaint_responses TINYINT(1) NOT NULL DEFAULT 1,
        feedback_updates TINYINT(1) NOT NULL DEFAULT 0,
        email_notifications TINYINT(1) NOT NULL DEFAULT 0
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    if (!mysqli_query($db, $create)) {
        throw new RuntimeException('Unable to prepare account preferences: ' . mysqli_error($db));
    }

    $columns = [];
    $result = mysqli_query($db, 'SHOW COLUMNS FROM user_settings');
    if (!$result) {
        throw new RuntimeException('Unable to inspect account preferences: ' . mysqli_error($db));
    }
    while ($row = mysqli_fetch_assoc($result)) {
        $columns[$row['Field']] = true;
    }
    mysqli_free_result($result);

    $requiredColumns = [
        'complaint_updates' => 'TINYINT(1) NOT NULL DEFAULT 1',
        'complaint_responses' => 'TINYINT(1) NOT NULL DEFAULT 1',
        'feedback_updates' => 'TINYINT(1) NOT NULL DEFAULT 0',
        'email_notifications' => 'TINYINT(1) NOT NULL DEFAULT 0'
    ];
    foreach ($requiredColumns as $column => $definition) {
        if (!isset($columns[$column]) && !mysqli_query($db, "ALTER TABLE user_settings ADD COLUMN {$column} {$definition}")) {
            throw new RuntimeException('Unable to add account preference ' . $column . ': ' . mysqli_error($db));
        }
    }
}
