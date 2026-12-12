<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../user/complaint_attachment_helper.php';

final class ComplaintAttachmentHelperTest extends TestCase
{
    private mysqli $db;
    private string $temporaryFile;

    protected function setUp(): void
    {
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        $this->db = new mysqli('localhost', 'root', '', 'zppsu_complaint_test');
        $this->db->set_charset('utf8mb4');

        $database = $this->db->query('SELECT DATABASE() AS db_name')->fetch_assoc()['db_name'] ?? '';
        if ($database !== 'zppsu_complaint_test') {
            throw new RuntimeException('Safety stop: tests must use zppsu_complaint_test.');
        }

        $this->temporaryFile = tempnam(sys_get_temp_dir(), 'zppsu-upload-test-');
        file_put_contents($this->temporaryFile, 'not a supported document payload');
    }

    protected function tearDown(): void
    {
        if (isset($this->temporaryFile) && is_file($this->temporaryFile)) {
            unlink($this->temporaryFile);
        }
        if (isset($this->db) && $this->db instanceof mysqli) {
            $this->db->close();
        }
    }

    public function testNoAttachmentsAndNoFileUploadReturnNoErrors(): void
    {
        self::assertSame([], saveComplaintAttachments($this->db, 1, ['name' => []], sys_get_temp_dir()));
        self::assertSame([], saveComplaintAttachments($this->db, 1, [], sys_get_temp_dir()));
        self::assertSame([], saveComplaintAttachments($this->db, 1, [
            'name' => [''],
            'error' => [UPLOAD_ERR_NO_FILE],
        ], sys_get_temp_dir()));
    }

    public function testUnsupportedAndFailedUploadsAreReportedWithoutSaving(): void
    {
        $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'zppsu-attachment-invalid-' . bin2hex(random_bytes(6));
        $errors = saveComplaintAttachments($this->db, 1, [
            'name' => ['script.php', 'failed.png'],
            'error' => [UPLOAD_ERR_OK, UPLOAD_ERR_PARTIAL],
            'size' => [100, 100],
            'tmp_name' => [$this->temporaryFile, $this->temporaryFile],
        ], $directory);

        self::assertCount(2, $errors);
        self::assertStringContainsString('only JPG, PNG, GIF, WEBP, DOC, and DOCX', $errors[0]);
        self::assertSame('One attachment could not be uploaded.', $errors[1]);
        self::assertDirectoryDoesNotExist($directory);
    }

    public function testAttachmentSizeAndMimeChecksRejectInvalidFiles(): void
    {
        $errors = saveComplaintAttachments($this->db, 1, [
            'name' => ['empty.png', 'large.jpg', 'fake.png'],
            'error' => [UPLOAD_ERR_OK, UPLOAD_ERR_OK, UPLOAD_ERR_OK],
            'size' => [0, COMPLAINT_ATTACHMENT_MAX_BYTES + 1, filesize($this->temporaryFile)],
            'tmp_name' => [$this->temporaryFile, $this->temporaryFile, $this->temporaryFile],
        ], sys_get_temp_dir());

        self::assertCount(3, $errors);
        self::assertStringContainsString('must be no more than 10 MB', $errors[0]);
        self::assertStringContainsString('must be no more than 10 MB', $errors[1]);
        self::assertStringContainsString('file format could not be verified', $errors[2]);
    }
}
