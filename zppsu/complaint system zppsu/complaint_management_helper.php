<?php

require_once __DIR__ . '/notification_helper.php';

function forwardComplaintToDepartment(mysqli $db, int $complaintId, int $departmentId, int $adminId): array
{
    if ($complaintId <= 0 || $departmentId <= 0) {
        return [
            'message' => 'Choose a valid complaint and department to forward.',
            'type' => 'error',
        ];
    }

    mysqli_begin_transaction($db);
    try {
        $department = mysqli_prepare($db, 'SELECT department_name FROM departments WHERE id = ? LIMIT 1');
        if (!$department) {
            throw new RuntimeException('Unable to verify the selected department.');
        }
        mysqli_stmt_bind_param($department, 'i', $departmentId);
        mysqli_stmt_execute($department);
        $departmentRow = mysqli_fetch_assoc(mysqli_stmt_get_result($department));
        mysqli_stmt_close($department);
        if (!$departmentRow) {
            throw new RuntimeException('The selected department no longer exists.');
        }

        $complaint = mysqli_prepare(
            $db,
            "SELECT reference_number FROM complaints
             WHERE id = ? AND status = 'Pending' LIMIT 1 FOR UPDATE"
        );
        if (!$complaint) {
            throw new RuntimeException('Unable to verify the complaint.');
        }
        mysqli_stmt_bind_param($complaint, 'i', $complaintId);
        mysqli_stmt_execute($complaint);
        $complaintRow = mysqli_fetch_assoc(mysqli_stmt_get_result($complaint));
        mysqli_stmt_close($complaint);
        if (!$complaintRow) {
            throw new RuntimeException('This complaint has already been forwarded or no longer exists.');
        }

        $update = mysqli_prepare(
            $db,
            "UPDATE complaints SET department_id = ?, status = 'Under Review'
             WHERE id = ? AND status = 'Pending'"
        );
        if (!$update) {
            throw new RuntimeException('Unable to prepare complaint forwarding.');
        }
        mysqli_stmt_bind_param($update, 'ii', $departmentId, $complaintId);
        if (!mysqli_stmt_execute($update) || mysqli_stmt_affected_rows($update) !== 1) {
            mysqli_stmt_close($update);
            throw new RuntimeException('Unable to forward this complaint.');
        }
        mysqli_stmt_close($update);

        $history = mysqli_prepare(
            $db,
            "INSERT INTO complaint_updates
             (complaint_id, user_id, old_status, new_status, remarks)
             VALUES (?, ?, 'Pending', 'Under Review', 'Forwarded to department by admin')"
        );
        if (!$history) {
            throw new RuntimeException('Unable to prepare complaint forwarding history.');
        }
        mysqli_stmt_bind_param($history, 'ii', $complaintId, $adminId);
        if (!mysqli_stmt_execute($history)) {
            mysqli_stmt_close($history);
            throw new RuntimeException('Unable to record complaint forwarding.');
        }
        mysqli_stmt_close($history);

        mysqli_commit($db);
        notifyRole(
            $db,
            'department',
            'Complaint assigned',
            'Complaint ' . $complaintRow['reference_number'] . ' was forwarded to your department and requires review.',
            'Forwarded Complaint',
            $departmentId
        );

        return [
            'message' => 'Complaint forwarded to ' . $departmentRow['department_name'] . '.',
            'type' => 'success',
        ];
    } catch (Throwable $error) {
        mysqli_rollback($db);

        return [
            'message' => $error->getMessage(),
            'type' => 'error',
        ];
    }
}

function updateComplaintStatus(mysqli $db, int $complaintId, int $adminId, string $status): array
{
    $allowedStatuses = ['Under Review', 'In Progress', 'Resolved', 'Rejected'];
    if ($complaintId <= 0 || !in_array($status, $allowedStatuses, true)) {
        return ['message' => '', 'type' => 'success'];
    }

    $find = mysqli_prepare($db, 'SELECT status, user_id, reference_number FROM complaints WHERE id = ? LIMIT 1');
    if (!$find) {
        return ['message' => 'Unable to load the complaint.', 'type' => 'error'];
    }
    mysqli_stmt_bind_param($find, 'i', $complaintId);
    if (!mysqli_stmt_execute($find)) {
        mysqli_stmt_close($find);
        return ['message' => 'Unable to load the complaint.', 'type' => 'error'];
    }
    $current = mysqli_fetch_assoc(mysqli_stmt_get_result($find));
    mysqli_stmt_close($find);

    if (!$current) {
        return ['message' => 'The selected complaint no longer exists.', 'type' => 'error'];
    }
    if ($current['status'] === 'Pending') {
        return [
            'message' => 'Forward the complaint to a department before updating its status.',
            'type' => 'error',
        ];
    }

    $update = mysqli_prepare($db, 'UPDATE complaints SET status = ? WHERE id = ?');
    if (!$update) {
        return ['message' => 'Unable to update the complaint status.', 'type' => 'error'];
    }
    mysqli_stmt_bind_param($update, 'si', $status, $complaintId);
    if (!mysqli_stmt_execute($update)) {
        mysqli_stmt_close($update);
        return ['message' => 'Unable to update the complaint status.', 'type' => 'error'];
    }
    mysqli_stmt_close($update);

    if ($current['status'] !== $status) {
        $history = mysqli_prepare(
            $db,
            "INSERT INTO complaint_updates
             (complaint_id, user_id, old_status, new_status, remarks)
             VALUES (?, ?, ?, ?, 'Status updated by admin')"
        );
        if (!$history) {
            return [
                'message' => 'Status changed, but the activity history could not be prepared.',
                'type' => 'error',
            ];
        }
        mysqli_stmt_bind_param($history, 'iiss', $complaintId, $adminId, $current['status'], $status);
        if (!mysqli_stmt_execute($history)) {
            mysqli_stmt_close($history);
            return [
                'message' => 'Status changed, but the activity history could not be saved.',
                'type' => 'error',
            ];
        }
        mysqli_stmt_close($history);

        if (!empty($current['user_id'])) {
            createNotification(
                $db,
                (int)$current['user_id'],
                'Complaint status updated',
                'Your complaint ' . $current['reference_number'] . ' is now ' . $status . '.',
                'Complaint Update'
            );
        }
    }

    return ['message' => 'Complaint status updated successfully.', 'type' => 'success'];
}
