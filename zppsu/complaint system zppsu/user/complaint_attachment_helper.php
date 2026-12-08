<?php

const COMPLAINT_ATTACHMENT_MAX_BYTES = 10485760;

function ensureComplaintAttachmentTable(mysqli $db): void
{
    mysqli_query($db, "CREATE TABLE IF NOT EXISTS complaint_attachments (
        id INT AUTO_INCREMENT PRIMARY KEY,
        complaint_id INT NOT NULL,
        original_name VARCHAR(255) NOT NULL,
        stored_name VARCHAR(255) NOT NULL,
        file_type VARCHAR(100) NOT NULL,
        file_size INT UNSIGNED NOT NULL,
        uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX complaint_attachment_complaint_idx (complaint_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function saveComplaintAttachments(mysqli $db, int $complaintId, array $files, string $uploadDirectory): array
{
    ensureComplaintAttachmentTable($db);
    $errors = [];
    $fileCount = count($files['name'] ?? []);
    if ($fileCount === 0) return [];

    $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'doc', 'docx'];
    for ($index = 0; $index < $fileCount; $index++) {
        if (($files['error'][$index] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
        if (($files['error'][$index] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            $errors[] = 'One attachment could not be uploaded.';
            continue;
        }

        $name = basename($files['name'][$index]);
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $size = (int)$files['size'][$index];
        if (!in_array($extension, $allowedExtensions, true)) {
            $errors[] = $name . ': only JPG, PNG, GIF, WEBP, DOC, and DOCX files are supported.';
            continue;
        }
        if ($size <= 0 || $size > COMPLAINT_ATTACHMENT_MAX_BYTES) {
            $errors[] = $name . ': the file must be no more than 10 MB.';
            continue;
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($files['tmp_name'][$index]);
        $allowedMimes = [
            'image/jpeg', 'image/png', 'image/gif', 'image/webp',
            'application/msword',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
        ];
        $mimeAllowed = in_array($mime, $allowedMimes, true)
            || ($extension === 'docx' && $mime === 'application/zip');
        if (!$mimeAllowed) {
            $errors[] = $name . ': the file format could not be verified.';
            continue;
        }

        $storedName = bin2hex(random_bytes(16)) . '.' . $extension;
        if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
            $errors[] = $name . ': the upload folder could not be created.';
            continue;
        }
        if (!move_uploaded_file($files['tmp_name'][$index], $uploadDirectory . '/' . $storedName)) {
            $errors[] = $name . ': the file could not be saved.';
            continue;
        }

        $statement = mysqli_prepare($db, "INSERT INTO complaint_attachments (complaint_id, original_name, stored_name, file_type, file_size) VALUES (?, ?, ?, ?, ?)");
        mysqli_stmt_bind_param($statement, 'isssi', $complaintId, $name, $storedName, $mime, $size);
        if (!mysqli_stmt_execute($statement)) {
            unlink($uploadDirectory . '/' . $storedName);
            $errors[] = $name . ': the attachment could not be recorded.';
        }
        mysqli_stmt_close($statement);
    }
    return $errors;
}
