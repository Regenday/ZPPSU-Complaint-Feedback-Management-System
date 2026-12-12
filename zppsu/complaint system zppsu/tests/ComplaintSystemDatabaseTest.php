<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../complaint_assignment_helper.php';
require_once __DIR__ . '/../complaint_management_helper.php';
require_once __DIR__ . '/../notification_helper.php';

class ComplaintSystemDatabaseTest extends TestCase
{
    private mysqli $db;

    private const ADMIN_ID = 99001;
    private const DEPARTMENT_USER_ID = 99002;
    private const INACTIVE_DEPARTMENT_USER_ID = 99003;
    private const OTHER_DEPARTMENT_USER_ID = 99004;
    private const DEPARTMENT_ID = 9901;
    private const OTHER_DEPARTMENT_ID = 9902;

    protected function setUp(): void
    {
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

        $this->db = new mysqli('localhost', 'root', '', 'zppsu_complaint_test');
        $this->db->set_charset('utf8mb4');

        $this->createRequiredTestTables();
        ensureComplaintForwardingSettingsSchema($this->db);
        ensureNotificationsTable($this->db);
        $this->seedTestUsersAndDepartments();
    }

    protected function tearDown(): void
    {
        if (isset($this->db) && $this->db instanceof mysqli) {
            $this->db->close();
        }
    }

    private function createRequiredTestTables(): void
    {
        // HARD ISOLATION: all fixtures are connection-local temporary tables,
        // and the selected database must be the dedicated PHPUnit database.
        $databaseResult = $this->db->query('SELECT DATABASE() AS database_name');
        $databaseName = (string) ($databaseResult->fetch_assoc()['database_name'] ?? '');
        if ($databaseName !== 'zppsu_complaint_test') {
            throw new RuntimeException(
                'Safety stop: PHPUnit expected zppsu_complaint_test but connected to ' . $databaseName
            );
        }

        $this->db->query("CREATE TEMPORARY TABLE departments (
            id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            department_name VARCHAR(150) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $this->db->query("CREATE TEMPORARY TABLE users (
            id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            student_number VARCHAR(50) NULL,
            full_name VARCHAR(150) NOT NULL,
            username VARCHAR(100) NOT NULL,
            email VARCHAR(150) NULL,
            password VARCHAR(255) NOT NULL,
            course TEXT NULL,
            year_level VARCHAR(50) NULL,
            section VARCHAR(50) NULL,
            phone_number VARCHAR(30) NULL,
            role ENUM('student','admin','department') NOT NULL DEFAULT 'student',
            department_id INT NULL,
            account_status ENUM('active','inactive') NOT NULL DEFAULT 'active',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY users_username_unique (username),
            UNIQUE KEY users_email_unique (email)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $this->db->query("CREATE TEMPORARY TABLE complaints (
            id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            reference_number VARCHAR(100) NOT NULL,
            user_id INT NOT NULL,
            department_id INT NULL,
            subject VARCHAR(255) NOT NULL,
            category VARCHAR(150) NOT NULL,
            description TEXT NOT NULL,
            is_anonymous TINYINT(1) NOT NULL DEFAULT 0,
            status ENUM('Pending','Under Review','In Progress','Resolved','Rejected') NOT NULL DEFAULT 'Pending',
            submitted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY complaints_reference_unique (reference_number)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $this->db->query("CREATE TEMPORARY TABLE complaint_updates (
            id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            complaint_id INT NOT NULL,
            user_id INT NOT NULL,
            old_status VARCHAR(50) NULL,
            new_status VARCHAR(50) NOT NULL,
            remarks TEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX complaint_updates_complaint_idx (complaint_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $this->db->query("CREATE TEMPORARY TABLE user_settings (
            id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL UNIQUE,
            email_notifications TINYINT(1) NOT NULL DEFAULT 0,
            sms_notifications TINYINT(1) NOT NULL DEFAULT 0,
            complaint_updates TINYINT(1) NOT NULL DEFAULT 1,
            feedback_updates TINYINT(1) NOT NULL DEFAULT 0,
            complaint_responses TINYINT(1) NOT NULL DEFAULT 1,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $this->db->query("CREATE TEMPORARY TABLE complaint_system_settings (
            setting_key VARCHAR(100) NOT NULL PRIMARY KEY,
            setting_value VARCHAR(100) NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $this->db->query("CREATE TEMPORARY TABLE notifications (
            id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            title VARCHAR(150) NOT NULL,
            message TEXT NOT NULL,
            notification_type VARCHAR(80) NOT NULL DEFAULT 'Complaint',
            is_read TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX notification_user_idx (user_id),
            INDEX notification_read_idx (is_read)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    private function seedTestUsersAndDepartments(): void
    {
        $department = $this->db->prepare(
            "INSERT INTO departments (id, department_name)
             VALUES (?, ?) ON DUPLICATE KEY UPDATE department_name = VALUES(department_name)"
        );
        foreach ([self::DEPARTMENT_ID => 'PHPUnit Test Department', self::OTHER_DEPARTMENT_ID => 'PHPUnit Other Department'] as $id => $name) {
            $department->bind_param('is', $id, $name);
            $department->execute();
        }
        $department->close();

        $user = $this->db->prepare(
            "INSERT INTO users (id, full_name, username, email, password, role, department_id, account_status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE role = VALUES(role), department_id = VALUES(department_id), account_status = VALUES(account_status)"
        );

        $users = [
            [self::ADMIN_ID, 'PHPUnit Admin', 'phpunit_admin_99001', 'phpunit_admin_99001@example.test', 'test-hash', 'admin', null, 'active'],
            [self::DEPARTMENT_USER_ID, 'PHPUnit Department User', 'phpunit_dept_99002', 'phpunit_dept_99002@example.test', 'test-hash', 'department', self::DEPARTMENT_ID, 'active'],
            [self::INACTIVE_DEPARTMENT_USER_ID, 'PHPUnit Inactive User', 'phpunit_dept_99003', 'phpunit_dept_99003@example.test', 'test-hash', 'department', self::DEPARTMENT_ID, 'inactive'],
            [self::OTHER_DEPARTMENT_USER_ID, 'PHPUnit Other Department User', 'phpunit_dept_99004', 'phpunit_dept_99004@example.test', 'test-hash', 'department', self::OTHER_DEPARTMENT_ID, 'active'],
        ];

        foreach ($users as $row) {
            [$id, $fullName, $username, $email, $password, $role, $departmentId, $status] = $row;
            $user->bind_param('isssssis', $id, $fullName, $username, $email, $password, $role, $departmentId, $status);
            $user->execute();
        }
        $user->close();
    }

    private function insertComplaint(int $id, ?int $departmentId, string $status = 'Pending'): void
    {
        $reference = 'PHPUNIT-' . $id;
        $subject = 'Automated test complaint';
        $category = 'General';
        $description = 'A complaint created only for PHPUnit testing.';
        $anonymous = 0;
        $statement = $this->db->prepare(
            'INSERT INTO complaints (id, reference_number, user_id, department_id, subject, category, description, is_anonymous, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $userId = self::ADMIN_ID;
        $statement->bind_param('isiisssis', $id, $reference, $userId, $departmentId, $subject, $category, $description, $anonymous, $status);
        $statement->execute();
        $statement->close();
    }

    public function testDefaultForwardingModeIsAutomatic(): void
    {
        self::assertSame('automatic', getComplaintForwardingMode($this->db));
    }

    public function testForwardingModeCanBeChangedToManual(): void
    {
        setComplaintForwardingMode($this->db, 'manual');
        self::assertSame('manual', getComplaintForwardingMode($this->db));
    }

    public function testForwardingModeCanBeChangedBackToAutomatic(): void
    {
        setComplaintForwardingMode($this->db, 'manual');
        setComplaintForwardingMode($this->db, 'automatic');
        self::assertSame('automatic', getComplaintForwardingMode($this->db));
    }

    public function testUnknownStoredForwardingModeFallsBackToAutomatic(): void
    {
        $this->db->query("UPDATE complaint_system_settings SET setting_value = 'unexpected' WHERE setting_key = 'complaint_forwarding_mode'");
        self::assertSame('automatic', getComplaintForwardingMode($this->db));
    }

    public function testForwardingSettingsSchemaCanBeEnsuredMoreThanOnce(): void
    {
        ensureComplaintForwardingSettingsSchema($this->db);
        ensureComplaintForwardingSettingsSchema($this->db);
        $result = $this->db->query("SELECT COUNT(*) AS total FROM complaint_system_settings WHERE setting_key = 'complaint_forwarding_mode'");
        self::assertSame(1, (int) $result->fetch_assoc()['total']);
    }

    public function testForwardingSettingsSchemaReportsIncompatibleTable(): void
    {
        $this->db->query('DROP TEMPORARY TABLE complaint_system_settings');
        $this->db->query('CREATE TEMPORARY TABLE complaint_system_settings (legacy_value INT NOT NULL)');
        mysqli_report(MYSQLI_REPORT_OFF);

        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('Unable to initialize complaint forwarding settings:');
            ensureComplaintForwardingSettingsSchema($this->db);
        } finally {
            mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        }
    }

    public function testNotificationCanBeCreated(): void
    {
        self::assertTrue(createNotification($this->db, self::ADMIN_ID, 'Test Notification', 'Automated test message.'));
        $result = $this->db->query('SELECT user_id, title, message, notification_type, is_read FROM notifications WHERE user_id = ' . self::ADMIN_ID);
        $row = $result->fetch_assoc();
        self::assertNotFalse($row);
        self::assertSame('Test Notification', $row['title']);
        self::assertSame('Complaint', $row['notification_type']);
        self::assertSame(0, (int) $row['is_read']);
    }

    public function testNotificationReturnsFalseWhenItsTableCannotStoreNotifications(): void
    {
        $this->db->query('DROP TEMPORARY TABLE notifications');
        $this->db->query('CREATE TEMPORARY TABLE notifications (id INT NOT NULL PRIMARY KEY)');
        mysqli_report(MYSQLI_REPORT_OFF);

        try {
            self::assertFalse(createNotification($this->db, self::ADMIN_ID, 'Invalid schema', 'Must not be stored.'));
        } finally {
            mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        }
    }

    public function testUpdateNotificationStillWorksWhenPreferenceColumnIsAbsent(): void
    {
        $this->db->query('DROP TEMPORARY TABLE user_settings');
        $this->db->query('CREATE TEMPORARY TABLE user_settings (user_id INT NOT NULL PRIMARY KEY)');

        self::assertTrue(createNotification($this->db, self::ADMIN_ID, 'Complaint update', 'No preference column.', 'Complaint Update'));
        $result = $this->db->query('SELECT notification_type FROM notifications WHERE user_id = ' . self::ADMIN_ID);
        self::assertSame('Complaint Update', $result->fetch_assoc()['notification_type']);
    }

    public function testComplaintResponseNotificationIsSkippedWhenPreferenceIsDisabled(): void
    {
        $statement = $this->db->prepare('INSERT INTO user_settings (user_id, complaint_responses) VALUES (?, 0)');
        $userId = self::ADMIN_ID;
        $statement->bind_param('i', $userId);
        $statement->execute();
        $statement->close();

        self::assertTrue(createNotification($this->db, self::ADMIN_ID, 'Response', 'This should be skipped.', 'Complaint Response'));
        $result = $this->db->query('SELECT COUNT(*) AS total FROM notifications WHERE user_id = ' . self::ADMIN_ID);
        self::assertSame(0, (int) $result->fetch_assoc()['total']);
    }

    public function testComplaintResponseNotificationDefaultsToEnabledWithoutPreferenceRow(): void
    {
        self::assertTrue(createNotification($this->db, self::ADMIN_ID, 'Response', 'No preference row exists.', 'Complaint Response'));
        $result = $this->db->query('SELECT COUNT(*) AS total FROM notifications WHERE user_id = ' . self::ADMIN_ID);
        self::assertSame(1, (int) $result->fetch_assoc()['total']);
    }

    public function testComplaintResponseNotificationIsCreatedWhenPreferenceIsEnabled(): void
    {
        $statement = $this->db->prepare('INSERT INTO user_settings (user_id, complaint_responses) VALUES (?, 1)');
        $userId = self::ADMIN_ID;
        $statement->bind_param('i', $userId);
        $statement->execute();
        $statement->close();

        self::assertTrue(createNotification($this->db, self::ADMIN_ID, 'Response', 'This should be delivered.', 'Complaint Response'));
        $result = $this->db->query('SELECT COUNT(*) AS total FROM notifications WHERE user_id = ' . self::ADMIN_ID);
        self::assertSame(1, (int) $result->fetch_assoc()['total']);
    }

    public function testComplaintAndFeedbackUpdatePreferencesControlNotifications(): void
    {
        $statement = $this->db->prepare(
            'INSERT INTO user_settings (user_id, complaint_updates, feedback_updates) VALUES (?, 1, 0)'
        );
        $userId = self::ADMIN_ID;
        $statement->bind_param('i', $userId);
        $statement->execute();
        $statement->close();

        self::assertTrue(createNotification($this->db, self::ADMIN_ID, 'Complaint update', 'Enabled.', 'Complaint Update'));
        self::assertTrue(createNotification($this->db, self::ADMIN_ID, 'Feedback update', 'Disabled.', 'Feedback Update'));
        $result = $this->db->query('SELECT notification_type FROM notifications WHERE user_id = ' . self::ADMIN_ID);
        self::assertSame(1, $result->num_rows);
        self::assertSame('Complaint Update', $result->fetch_assoc()['notification_type']);

        $statement = $this->db->prepare('UPDATE user_settings SET feedback_updates = 1 WHERE user_id = ?');
        $statement->bind_param('i', $userId);
        $statement->execute();
        $statement->close();

        self::assertTrue(createNotification($this->db, self::ADMIN_ID, 'Feedback update', 'Enabled.', 'Feedback Update'));
        $result = $this->db->query('SELECT COUNT(*) AS total FROM notifications WHERE user_id = ' . self::ADMIN_ID);
        self::assertSame(2, (int) $result->fetch_assoc()['total']);
    }

    public function testNotifyUsersRemovesDuplicateAndEmptyIds(): void
    {
        notifyUsers($this->db, [self::ADMIN_ID, self::ADMIN_ID, 0, null, self::DEPARTMENT_USER_ID], 'Announcement', 'Test broadcast.');
        $result = $this->db->query('SELECT COUNT(*) AS total FROM notifications');
        self::assertSame(2, (int) $result->fetch_assoc()['total']);
    }

    public function testNotifyRoleTargetsOnlyActiveUsersInSelectedDepartment(): void
    {
        notifyRole($this->db, 'department', 'Department Notice', 'Only the selected active department should receive this.', 'Complaint', self::DEPARTMENT_ID);

        $result = $this->db->query('SELECT user_id FROM notifications ORDER BY user_id');
        $ids = [];
        while ($row = $result->fetch_assoc()) {
            $ids[] = (int) $row['user_id'];
        }
        self::assertSame([self::DEPARTMENT_USER_ID], $ids);
    }

    public function testNotifyRoleWithoutDepartmentTargetsAllActiveUsersOfRole(): void
    {
        notifyRole($this->db, 'department', 'General Notice', 'All active department users should receive this.');

        $result = $this->db->query('SELECT user_id FROM notifications ORDER BY user_id');
        $ids = [];
        while ($row = $result->fetch_assoc()) {
            $ids[] = (int) $row['user_id'];
        }
        self::assertSame([self::DEPARTMENT_USER_ID, self::OTHER_DEPARTMENT_USER_ID], $ids);
    }

    public function testNotifyRoleDoesNotWriteWhenUserSchemaIsUnavailable(): void
    {
        $this->db->query('DROP TEMPORARY TABLE users');
        $this->db->query('CREATE TEMPORARY TABLE users (id INT NOT NULL PRIMARY KEY)');
        mysqli_report(MYSQLI_REPORT_OFF);

        try {
            notifyRole($this->db, 'department', 'Unavailable', 'No user role columns.');
            notifyRole($this->db, 'department', 'Unavailable', 'No department columns.', 'Complaint', self::DEPARTMENT_ID);
        } finally {
            mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        }

        $result = $this->db->query('SELECT COUNT(*) AS total FROM notifications');
        self::assertSame(0, (int) $result->fetch_assoc()['total']);
    }

    public function testAutomaticAssignmentUpdatesStatusHistoryAndDepartmentNotification(): void
    {
        $this->insertComplaint(99101, self::DEPARTMENT_ID, 'Pending');
        $this->insertComplaint(99102, null, 'Pending');
        $this->insertComplaint(99103, self::DEPARTMENT_ID, 'Resolved');

        autoAssignPendingComplaints($this->db, self::ADMIN_ID);

        $statusResult = $this->db->query('SELECT id, status FROM complaints WHERE id IN (99101, 99102, 99103) ORDER BY id');
        $statuses = [];
        while ($row = $statusResult->fetch_assoc()) {
            $statuses[(int) $row['id']] = $row['status'];
        }
        self::assertSame('Under Review', $statuses[99101]);
        self::assertSame('Pending', $statuses[99102]);
        self::assertSame('Resolved', $statuses[99103]);

        $history = $this->db->query('SELECT old_status, new_status, user_id FROM complaint_updates WHERE complaint_id = 99101');
        $historyRow = $history->fetch_assoc();
        self::assertNotFalse($historyRow);
        self::assertSame('Pending', $historyRow['old_status']);
        self::assertSame('Under Review', $historyRow['new_status']);
        self::assertSame(self::ADMIN_ID, (int) $historyRow['user_id']);

        $notifications = $this->db->query('SELECT COUNT(*) AS total FROM notifications WHERE user_id = ' . self::DEPARTMENT_USER_ID);
        self::assertSame(1, (int) $notifications->fetch_assoc()['total']);
    }

    public function testAdminForwardingUpdatesDepartmentStatusHistoryAndNotification(): void
    {
        $this->insertComplaint(99104, null);

        $result = forwardComplaintToDepartment(
            $this->db,
            99104,
            self::DEPARTMENT_ID,
            self::ADMIN_ID
        );

        self::assertSame([
            'message' => 'Complaint forwarded to PHPUnit Test Department.',
            'type' => 'success',
        ], $result);
        $complaint = $this->db->query('SELECT department_id, status FROM complaints WHERE id = 99104')->fetch_assoc();
        self::assertSame(self::DEPARTMENT_ID, (int) $complaint['department_id']);
        self::assertSame('Under Review', $complaint['status']);
        $history = $this->db->query('SELECT old_status, new_status, user_id, remarks FROM complaint_updates WHERE complaint_id = 99104')->fetch_assoc();
        self::assertSame('Pending', $history['old_status']);
        self::assertSame('Under Review', $history['new_status']);
        self::assertSame(self::ADMIN_ID, (int) $history['user_id']);
        self::assertSame('Forwarded to department by admin', $history['remarks']);
        $notifications = $this->db->query(
            'SELECT COUNT(*) AS total FROM notifications WHERE user_id = ' . self::DEPARTMENT_USER_ID
        );
        self::assertSame(1, (int) $notifications->fetch_assoc()['total']);
    }

    public function testAdminForwardingRejectsInvalidDepartmentAndAlreadyForwardedComplaints(): void
    {
        $this->insertComplaint(99104, null);
        self::assertSame('error', forwardComplaintToDepartment($this->db, 99104, 0, self::ADMIN_ID)['type']);
        self::assertSame(
            'The selected department no longer exists.',
            forwardComplaintToDepartment($this->db, 99104, 99999, self::ADMIN_ID)['message']
        );

        $this->insertComplaint(99105, self::DEPARTMENT_ID, 'Under Review');
        self::assertSame(
            'This complaint has already been forwarded or no longer exists.',
            forwardComplaintToDepartment($this->db, 99105, self::OTHER_DEPARTMENT_ID, self::ADMIN_ID)['message']
        );
        $updates = $this->db->query('SELECT COUNT(*) AS total FROM complaint_updates');
        self::assertSame(0, (int) $updates->fetch_assoc()['total']);
        $notifications = $this->db->query('SELECT COUNT(*) AS total FROM notifications');
        self::assertSame(0, (int) $notifications->fetch_assoc()['total']);
    }

    public function testAdminStatusUpdateRecordsHistoryAndNotifiesComplainant(): void
    {
        $this->insertComplaint(99104, self::DEPARTMENT_ID, 'Under Review');

        self::assertSame(
            ['message' => 'Complaint status updated successfully.', 'type' => 'success'],
            updateComplaintStatus($this->db, 99104, self::ADMIN_ID, 'In Progress')
        );
        $complaint = $this->db->query('SELECT status FROM complaints WHERE id = 99104')->fetch_assoc();
        self::assertSame('In Progress', $complaint['status']);
        $history = $this->db->query('SELECT old_status, new_status, user_id FROM complaint_updates WHERE complaint_id = 99104')->fetch_assoc();
        self::assertSame('Under Review', $history['old_status']);
        self::assertSame('In Progress', $history['new_status']);
        self::assertSame(self::ADMIN_ID, (int) $history['user_id']);
        $notifications = $this->db->query(
            'SELECT notification_type, message FROM notifications WHERE user_id = ' . self::ADMIN_ID
        )->fetch_assoc();
        self::assertSame('Complaint Update', $notifications['notification_type']);
        self::assertStringContainsString('is now In Progress', $notifications['message']);
    }

    public function testAdminStatusUpdateRejectsPendingMissingAndInvalidCases(): void
    {
        $this->insertComplaint(99104, self::DEPARTMENT_ID, 'Pending');

        self::assertSame(
            'Forward the complaint to a department before updating its status.',
            updateComplaintStatus($this->db, 99104, self::ADMIN_ID, 'Resolved')['message']
        );
        self::assertSame(
            'The selected complaint no longer exists.',
            updateComplaintStatus($this->db, 99999, self::ADMIN_ID, 'Resolved')['message']
        );
        self::assertSame('', updateComplaintStatus($this->db, 99104, self::ADMIN_ID, 'Not a status')['message']);
        self::assertSame('', updateComplaintStatus($this->db, 0, self::ADMIN_ID, 'Resolved')['message']);
        $complaint = $this->db->query('SELECT status FROM complaints WHERE id = 99104')->fetch_assoc();
        self::assertSame('Pending', $complaint['status']);
        $history = $this->db->query('SELECT COUNT(*) AS total FROM complaint_updates');
        self::assertSame(0, (int) $history->fetch_assoc()['total']);
    }

    public function testAdminSettingSameComplaintStatusDoesNotDuplicateHistoryOrNotification(): void
    {
        $this->insertComplaint(99104, self::DEPARTMENT_ID, 'Resolved');

        self::assertSame('success', updateComplaintStatus($this->db, 99104, self::ADMIN_ID, 'Resolved')['type']);
        self::assertSame(0, (int) $this->db->query('SELECT COUNT(*) AS total FROM complaint_updates')->fetch_assoc()['total']);
        self::assertSame(0, (int) $this->db->query('SELECT COUNT(*) AS total FROM notifications')->fetch_assoc()['total']);
    }

    public function testAutomaticAssignmentDoesNotChangeComplaintsWithoutEligibleDepartment(): void
    {
        $this->insertComplaint(99102, null, 'Pending');
        $this->insertComplaint(99103, self::DEPARTMENT_ID, 'Resolved');

        autoAssignPendingComplaints($this->db, self::ADMIN_ID);

        $result = $this->db->query('SELECT COUNT(*) AS total FROM complaint_updates');
        self::assertSame(0, (int) $result->fetch_assoc()['total']);
        $result = $this->db->query('SELECT COUNT(*) AS total FROM notifications');
        self::assertSame(0, (int) $result->fetch_assoc()['total']);
    }

    public function testAutomaticAssignmentReportsMissingComplaintColumns(): void
    {
        $this->db->query('DROP TEMPORARY TABLE complaints');
        $this->db->query('CREATE TEMPORARY TABLE complaints (id INT NOT NULL PRIMARY KEY)');
        mysqli_report(MYSQLI_REPORT_OFF);

        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('Unable to load pending complaints for automatic assignment:');
            autoAssignPendingComplaints($this->db, self::ADMIN_ID);
        } finally {
            mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        }
    }

    public function testAutomaticAssignmentRollsBackRejectedStatusTransition(): void
    {
        $this->db->query('DROP TEMPORARY TABLE complaints');
        $this->db->query("CREATE TEMPORARY TABLE complaints (
            id INT NOT NULL PRIMARY KEY,
            reference_number VARCHAR(100) NOT NULL,
            department_id INT NULL,
            status VARCHAR(50) NOT NULL,
            CONSTRAINT reject_under_review CHECK (status <> 'Under Review')
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $this->db->query("INSERT INTO complaints (id, reference_number, department_id, status)
                          VALUES (99111, 'PHPUNIT-99111', " . self::DEPARTMENT_ID . ", 'Pending')");
        mysqli_report(MYSQLI_REPORT_OFF);

        try {
            try {
                autoAssignPendingComplaints($this->db, self::ADMIN_ID);
                self::fail('Expected the rejected status transition to fail.');
            } catch (RuntimeException $error) {
                self::assertSame('Unable to assign a pending complaint.', $error->getMessage());
            }
        } finally {
            mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        }

        $status = $this->db->query('SELECT status FROM complaints WHERE id = 99111')->fetch_assoc()['status'];
        self::assertSame('Pending', $status);
        $this->assertNoAssignmentHistoryOrNotification();
    }

    public function testAutomaticAssignmentRollsBackWhenHistoryCannotBePrepared(): void
    {
        $this->insertComplaint(99111, self::DEPARTMENT_ID);
        $this->db->query('DROP TEMPORARY TABLE complaint_updates');
        $this->db->query("CREATE TEMPORARY TABLE complaint_updates (
            id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            complaint_id INT NOT NULL,
            user_id INT NOT NULL,
            old_status VARCHAR(50) NULL,
            new_status VARCHAR(50) NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        mysqli_report(MYSQLI_REPORT_OFF);

        try {
            try {
                autoAssignPendingComplaints($this->db, self::ADMIN_ID);
                self::fail('Expected the missing history schema to fail.');
            } catch (RuntimeException $error) {
                self::assertSame('Unable to record automatic complaint assignment.', $error->getMessage());
            }
        } finally {
            mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        }

        $status = $this->db->query('SELECT status FROM complaints WHERE id = 99111')->fetch_assoc()['status'];
        self::assertSame('Pending', $status);
        $this->assertNoAssignmentHistoryOrNotification();
    }

    private function assertNoAssignmentHistoryOrNotification(): void
    {
        $history = $this->db->query('SELECT COUNT(*) AS total FROM complaint_updates');
        self::assertSame(0, (int) $history->fetch_assoc()['total']);
        $notifications = $this->db->query('SELECT COUNT(*) AS total FROM notifications');
        self::assertSame(0, (int) $notifications->fetch_assoc()['total']);
    }
}
