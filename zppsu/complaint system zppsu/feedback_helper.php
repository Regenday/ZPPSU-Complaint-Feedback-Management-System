<?php

function ensureFeedbackSchema(mysqli $db): void
{
    $result = mysqli_query($db, "SHOW COLUMNS FROM feedback LIKE 'is_anonymous'");
    if (!$result) {
        throw new RuntimeException('Unable to inspect feedback privacy settings: ' . mysqli_error($db));
    }

    $columnExists = mysqli_num_rows($result) > 0;
    mysqli_free_result($result);
    if (!$columnExists && !mysqli_query(
        $db,
        'ALTER TABLE feedback ADD COLUMN is_anonymous TINYINT(1) NOT NULL DEFAULT 0 AFTER user_id'
    )) {
        throw new RuntimeException('Unable to enable anonymous feedback: ' . mysqli_error($db));
    }
}
