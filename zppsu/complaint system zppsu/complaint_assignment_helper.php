<?php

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
