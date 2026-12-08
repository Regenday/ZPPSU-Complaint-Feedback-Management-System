<?php

function ensureComplaintForwardingSettingsSchema(mysqli $db): void
{
    $create = "CREATE TABLE IF NOT EXISTS complaint_system_settings (
        setting_key VARCHAR(100) NOT NULL PRIMARY KEY,
        setting_value VARCHAR(100) NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    if (!mysqli_query($db, $create)) {
        throw new RuntimeException('Unable to prepare complaint forwarding settings: ' . mysqli_error($db));
    }

    $seed = mysqli_prepare(
        $db,
        "INSERT IGNORE INTO complaint_system_settings (setting_key, setting_value)
         VALUES ('complaint_forwarding_mode', 'automatic')"
    );
    if (!$seed || !mysqli_stmt_execute($seed)) {
        $error = $seed ? mysqli_stmt_error($seed) : mysqli_error($db);
        if ($seed) mysqli_stmt_close($seed);
        throw new RuntimeException('Unable to initialize complaint forwarding settings: ' . $error);
    }
    mysqli_stmt_close($seed);
}

function getComplaintForwardingMode(mysqli $db): string
{
    ensureComplaintForwardingSettingsSchema($db);
    $result = mysqli_query(
        $db,
        "SELECT setting_value FROM complaint_system_settings
         WHERE setting_key = 'complaint_forwarding_mode' LIMIT 1"
    );
    if (!$result) {
        throw new RuntimeException('Unable to load complaint forwarding mode: ' . mysqli_error($db));
    }
    $row = mysqli_fetch_assoc($result);
    mysqli_free_result($result);

    return ($row['setting_value'] ?? '') === 'manual' ? 'manual' : 'automatic';
}

function setComplaintForwardingMode(mysqli $db, string $mode): void
{
    if (!in_array($mode, ['automatic', 'manual'], true)) {
        throw new InvalidArgumentException('Invalid complaint forwarding mode.');
    }
    ensureComplaintForwardingSettingsSchema($db);
    $statement = mysqli_prepare(
        $db,
        "UPDATE complaint_system_settings SET setting_value = ?
         WHERE setting_key = 'complaint_forwarding_mode'"
    );
    if (!$statement) {
        throw new RuntimeException('Unable to prepare complaint forwarding setting update.');
    }
    mysqli_stmt_bind_param($statement, 's', $mode);
    if (!mysqli_stmt_execute($statement)) {
        $error = mysqli_stmt_error($statement);
        mysqli_stmt_close($statement);
        throw new RuntimeException('Unable to save complaint forwarding mode: ' . $error);
    }
    mysqli_stmt_close($statement);
}

function autoAssignPendingComplaints(mysqli $db, int $adminId): void
{
    require_once __DIR__ . '/notification_helper.php';

    $result = mysqli_query(
        $db,
        "SELECT id, department_id, reference_number
         FROM complaints
         WHERE status = 'Pending' AND department_id IS NOT NULL AND department_id > 0"
    );
    if (!$result) {
        throw new RuntimeException('Unable to load pending complaints for automatic assignment: ' . mysqli_error($db));
    }

    $pending = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $pending[] = $row;
    }
    mysqli_free_result($result);

    foreach ($pending as $complaint) {
        mysqli_begin_transaction($db);
        try {
            $update = mysqli_prepare(
                $db,
                "UPDATE complaints SET status = 'Under Review'
                 WHERE id = ? AND department_id = ? AND status = 'Pending'"
            );
            if (!$update) {
                throw new RuntimeException('Unable to prepare automatic complaint assignment.');
            }
            mysqli_stmt_bind_param($update, 'ii', $complaint['id'], $complaint['department_id']);
            if (!mysqli_stmt_execute($update)) {
                throw new RuntimeException('Unable to assign a pending complaint.');
            }
            $assigned = mysqli_stmt_affected_rows($update) === 1;
            mysqli_stmt_close($update);

            if ($assigned) {
                $history = mysqli_prepare(
                    $db,
                    "INSERT INTO complaint_updates
                     (complaint_id, user_id, old_status, new_status, remarks)
                     VALUES (?, ?, 'Pending', 'Under Review', 'Automatically assigned to the selected department')"
                );
                if (!$history) {
                    throw new RuntimeException('Unable to record automatic complaint assignment.');
                }
                mysqli_stmt_bind_param($history, 'ii', $complaint['id'], $adminId);
                if (!mysqli_stmt_execute($history)) {
                    throw new RuntimeException('Unable to record automatic complaint assignment.');
                }
                mysqli_stmt_close($history);
            }

            mysqli_commit($db);
            if ($assigned) {
                notifyRole(
                    $db,
                    'department',
                    'Complaint assigned',
                    'Complaint ' . $complaint['reference_number'] . ' was automatically assigned to your department.',
                    'Forwarded Complaint',
                    (int)$complaint['department_id']
                );
            }
        } catch (Throwable $error) {
            mysqli_rollback($db);
            throw $error;
        }
    }
}
