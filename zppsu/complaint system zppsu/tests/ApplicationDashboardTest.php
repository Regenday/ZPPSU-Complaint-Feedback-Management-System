<?php

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

final class ApplicationDashboardTest extends TestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAdminDashboardRendersComplaintAndFeedbackRecords(): void
    {
        $db = $this->openTestDatabase();
        $this->createDashboardFixtures($db);
        session_start();
        $_SESSION = [
            'user_id' => 801,
            'role' => 'admin',
            'full_name' => 'Test Administrator',
        ];
        session_write_close();
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $html = $this->renderPage(__DIR__ . '/../admin/dashboard.php', $db);

        self::assertStringContainsString('<title>Admin Dashboard | Complaint and Feedback System</title>', $html);
        self::assertStringContainsString('REF-TEST-001', $html);
        self::assertStringContainsString('Broken projector &lt;script&gt;', $html);
        self::assertStringContainsString('Feedback subject', $html);
        self::assertStringContainsString('Test Department', $html);
        $db->close();
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testStudentDashboardRendersOwnComplaintsAndAvailableOptions(): void
    {
        $db = $this->openTestDatabase();
        $this->createDashboardFixtures($db);
        session_start();
        $_SESSION = [
            'user_id' => 802,
            'role' => 'student',
            'full_name' => 'Test Student <script>',
            'course' => 'BS Information Technology',
            'year_level' => '2nd Year',
            'section' => 'A',
        ];
        session_write_close();
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $html = $this->renderPage(__DIR__ . '/../user/dashboard.php', $db);

        self::assertStringContainsString('<title>Student Dashboard | Complaint and Feedback System</title>', $html);
        self::assertStringContainsString('REF-TEST-001', $html);
        self::assertStringContainsString('Assigned', $html);
        self::assertStringContainsString('Facilities', $html);
        self::assertStringContainsString('Test Department', $html);
        self::assertStringContainsString('Test Student &lt;script&gt;', $html);
        $db->close();
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testDepartmentDashboardRendersOnlyItsAssignedWorkload(): void
    {
        $db = $this->openTestDatabase();
        $this->createDashboardFixtures($db);
        session_start();
        $_SESSION = [
            'user_id' => 803,
            'role' => 'department',
            'department_id' => 88,
            'full_name' => 'Department Tester',
        ];
        session_write_close();
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = [];

        $html = $this->renderPage(__DIR__ . '/../department/dashboard.php', $db);

        self::assertStringContainsString('<title>Department Workspace | Complaint and Feedback System</title>', $html);
        self::assertStringContainsString('Test Department', $html);
        self::assertStringContainsString('<span>Assigned complaints</span><span class="stat-icon blue">▤</span></div><div class="stat-value">2</div>', $html);
        self::assertStringContainsString('class="nav-count">1</span>', $html);
        $db->close();
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testStudentComplaintListAppliesSearchAndStatusFilters(): void
    {
        $db = $this->openTestDatabase();
        $this->createDashboardFixtures($db);
        $this->startSession([
            'user_id' => 802,
            'role' => 'student',
            'full_name' => 'Test Student',
            'username' => 'student-test',
        ]);
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = [
            'search' => 'REF-TEST-001',
            'status' => 'Assigned',
            'sort' => 'oldest',
        ];

        $html = $this->renderPage(__DIR__ . '/../user/my_complaints.php', $db);

        self::assertStringContainsString('<title>My Complaints | Complaint and Feedback System</title>', $html);
        self::assertStringContainsString('REF-TEST-001', $html);
        self::assertStringNotContainsString('REF-TEST-002', $html);
        self::assertStringNotContainsString('REF-OTHER-DEPT', $html);
        self::assertStringContainsString('Assigned', $html);
        $db->close();
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testStudentCanViewOwnedComplaintTrackingHistory(): void
    {
        $db = $this->openTestDatabase();
        $this->createDashboardFixtures($db);
        $this->startSession([
            'user_id' => 802,
            'role' => 'student',
            'full_name' => 'Test Student',
            'username' => 'student-test',
        ]);
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = ['reference' => 'REF-TEST-001'];

        $html = $this->renderPage(__DIR__ . '/../user/track_complaint.php', $db);

        self::assertStringContainsString('<title>Track a Complaint | Complaint and Feedback System</title>', $html);
        self::assertStringContainsString('REF-TEST-001', $html);
        self::assertStringContainsString('Technician assigned', $html);
        self::assertStringContainsString('In progress', $html);
        $db->close();
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAdminCategoryManagementRendersCurrentUsageSafely(): void
    {
        $db = $this->openTestDatabase();
        $this->createDashboardFixtures($db);
        $this->startSession([
            'user_id' => 801,
            'role' => 'admin',
            'full_name' => 'Test Administrator',
        ]);
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $html = $this->renderPage(__DIR__ . '/../admin/categories.php', $db);

        self::assertStringContainsString('<title>Complaint Categories | Admin</title>', $html);
        self::assertStringContainsString('Facilities', $html);
        self::assertStringContainsString('4 complaint(s)', $html);
        self::assertStringContainsString('This category is used by existing complaints', $html);
        $db->close();
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAdminDepartmentManagementRendersLinkedRecordCounts(): void
    {
        $db = $this->openTestDatabase();
        $this->createDashboardFixtures($db);
        $this->startSession([
            'user_id' => 801,
            'role' => 'admin',
            'full_name' => 'Test Administrator',
        ]);
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $html = $this->renderPage(__DIR__ . '/../admin/departments.php', $db);

        self::assertStringContainsString('<title>Departments | Admin</title>', $html);
        self::assertStringContainsString('Test Department', $html);
        self::assertStringContainsString('This department is linked to an account, complaint, or feedback record', $html);
        $db->close();
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAdminComplaintsPageRendersForwardingAndStatusActions(): void
    {
        $db = $this->openTestDatabase();
        $this->createDashboardFixtures($db);
        $this->startSession([
            'user_id' => 801,
            'role' => 'admin',
            'full_name' => 'Test Administrator',
        ]);
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $html = $this->renderPage(__DIR__ . '/../admin/complaints.php', $db);

        self::assertStringContainsString('<title>Complaints | Admin</title>', $html);
        self::assertStringContainsString('REF-TEST-001', $html);
        self::assertStringContainsString('Forward', $html);
        self::assertStringContainsString('Test Department', $html);
        self::assertStringContainsString('Update status', $html);
        $db->close();
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAdminAnalyticsAppliesCategoryStatusAndDateFilters(): void
    {
        $db = $this->openTestDatabase();
        $this->createDashboardFixtures($db);
        $this->startSession([
            'user_id' => 801,
            'role' => 'admin',
            'full_name' => 'Test Administrator',
        ]);
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = [
            'category' => 'Facilities',
            'status' => 'In Progress',
            'year' => '2025',
            'month' => '01',
        ];

        $html = $this->renderPage(__DIR__ . '/../admin/analytics.php', $db);

        self::assertStringContainsString('<title>Analytics | Admin</title>', $html);
        self::assertStringContainsString('Category: Facilities', $html);
        self::assertStringContainsString('Status: In Progress', $html);
        self::assertStringContainsString('Month: January', $html);
        self::assertStringContainsString('REF-TEST-001', $html);
        self::assertStringNotContainsString('REF-TEST-002', $html);
        $db->close();
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testStudentFeedbackPageSearchesOnlyMatchingFeedback(): void
    {
        $db = $this->openTestDatabase();
        $this->createDashboardFixtures($db);
        $this->startSession([
            'user_id' => 802,
            'role' => 'student',
            'full_name' => 'Test Student',
            'username' => 'student-test',
            'course' => 'BS Information Technology',
            'year_level' => '2nd Year',
        ]);
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = ['feedback_search' => 'Feedback'];

        $html = $this->renderPage(__DIR__ . '/../user/feedback.php', $db);

        self::assertStringContainsString('<title>Feedback | Complaint and Feedback System</title>', $html);
        self::assertStringContainsString('Feedback subject', $html);
        self::assertStringContainsString('Feedback search results', $html);
        self::assertStringContainsString('average rating out of 5', $html);
        $db->close();
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testStudentReportsBuildSelectedMonthSummaries(): void
    {
        $db = $this->openTestDatabase();
        $this->createDashboardFixtures($db);
        $this->startSession([
            'user_id' => 802,
            'role' => 'student',
            'full_name' => 'Test Student',
            'username' => 'student-test',
        ]);
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = ['month' => '2025-01'];

        $html = $this->renderPage(__DIR__ . '/../user/reports.php', $db);

        self::assertStringContainsString('<title>Reports | Complaint and Feedback System</title>', $html);
        self::assertStringContainsString('2025-01', $html);
        self::assertStringContainsString('Test Department', $html);
        self::assertStringContainsString('Facilities', $html);
        $db->close();
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testDepartmentAssignedComplaintsFiltersToDepartmentAndStatus(): void
    {
        $db = $this->openTestDatabase();
        $this->createDashboardFixtures($db);
        $this->startSession([
            'user_id' => 803,
            'role' => 'department',
            'department_id' => 88,
            'full_name' => 'Department Tester',
        ]);
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = [
            'category' => 'Facilities',
            'status' => 'In Progress',
            'year' => '2025',
        ];

        $html = $this->renderPage(__DIR__ . '/../department/assigned_complaints.php', $db);

        self::assertStringContainsString('<title>Complaints | Department</title>', $html);
        self::assertStringContainsString('REF-TEST-001', $html);
        self::assertStringNotContainsString('REF-TEST-002', $html);
        self::assertStringNotContainsString('REF-OTHER-DEPT', $html);
        self::assertStringContainsString('Test Department', $html);
        $db->close();
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testStudentHelpCenterRendersAuthenticatedAccountDetails(): void
    {
        $db = $this->openTestDatabase();
        $this->startSession([
            'user_id' => 802,
            'role' => 'student',
            'username' => 'student-test',
        ]);
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $html = $this->renderPage(__DIR__ . '/../user/help_center.php', $db);

        self::assertStringContainsString('<title>Help Center | Complaint and Feedback System</title>', $html);
        self::assertStringContainsString('Frequently asked questions', $html);
        self::assertStringContainsString('student-test', $html);
        $db->close();
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testStudentSettingsRendersProgramAndNotificationPreferences(): void
    {
        $db = $this->openTestDatabase();
        $this->createDashboardFixtures($db);
        $this->startSession([
            'user_id' => 802,
            'role' => 'student',
            'full_name' => 'Test Student',
            'username' => 'student-test',
        ]);
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $catalogTablesMayExist = false;
        try {
            $this->assertNoPersistentAcademicCatalogTables($db);
            $catalogTablesMayExist = true;
            $html = $this->renderPage(__DIR__ . '/../user/settings.php', $db);

            self::assertStringContainsString('<title>Settings | Complaint and Feedback System</title>', $html);
            self::assertStringContainsString('BS INFOTECH', $html);
            self::assertStringContainsString('Notification preferences', $html);
            self::assertStringContainsString('name="complaint_updates" value="1" checked', $html);
            self::assertStringNotContainsString('name="email_notifications" value="1" checked', $html);
        } finally {
            if ($catalogTablesMayExist) {
                $this->dropAcademicCatalogTables($db);
            }
            $db->close();
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAdminProgramManagementRendersConfiguredCatalog(): void
    {
        $db = $this->openTestDatabase();
        $this->createDashboardFixtures($db);
        $this->startSession([
            'user_id' => 801,
            'role' => 'admin',
            'full_name' => 'Test Administrator',
        ]);
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $catalogTablesMayExist = false;
        try {
            $this->assertNoPersistentAcademicCatalogTables($db);
            $catalogTablesMayExist = true;
            $html = $this->renderPage(__DIR__ . '/../admin/programs.php', $db);

            self::assertStringContainsString('<title>Academic Programs | Admin</title>', $html);
            self::assertStringContainsString('BS INFOTECH', $html);
            self::assertStringContainsString('COLLEGE OF INFORMATION COMPUTING STUDIES (CICS)', $html);
        } finally {
            if ($catalogTablesMayExist) {
                $this->dropAcademicCatalogTables($db);
            }
            $db->close();
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAdminPeopleSearchAndRoleFiltersReturnMatchingAccounts(): void
    {
        $db = $this->openTestDatabase();
        $this->createDashboardFixtures($db);
        $this->startSession([
            'user_id' => 801,
            'role' => 'admin',
            'full_name' => 'Test Administrator',
        ]);
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = [
            'search' => 'Department Tester',
            'role' => 'department',
            'status' => 'active',
        ];

        $html = $this->renderPage(__DIR__ . '/../admin/people.php', $db);

        self::assertStringContainsString('<title>User Management | Admin</title>', $html);
        self::assertStringContainsString('Department Tester', $html);
        self::assertStringNotContainsString('Test Student</td>', $html);
        self::assertStringContainsString('department-test', $html);
        $db->close();
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAdminSettingsRendersForwardingAndAccountPreferences(): void
    {
        $db = $this->openTestDatabase();
        $this->createDashboardFixtures($db);
        $this->startSession([
            'user_id' => 801,
            'role' => 'admin',
            'full_name' => 'Test Administrator',
        ]);
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $html = $this->renderPage(__DIR__ . '/../admin/settings.php', $db);

        self::assertStringContainsString('<title>Settings | Complaint and Feedback System</title>', $html);
        self::assertStringContainsString('Manual admin forwarding', $html);
        self::assertStringContainsString('admin-test', $html);
        self::assertStringContainsString('manual', $html);
        $db->close();
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testDepartmentAnalyticsSummarizesOnlyAssignedComplaints(): void
    {
        $db = $this->openTestDatabase();
        $this->createDashboardFixtures($db);
        $this->startSession([
            'user_id' => 803,
            'role' => 'department',
            'department_id' => 88,
            'full_name' => 'Department Tester',
        ]);
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $html = $this->renderPage(__DIR__ . '/../department/analytics.php', $db);

        self::assertStringContainsString('<title>Data Analytics | Department</title>', $html);
        self::assertStringContainsString('Test Department', $html);
        self::assertStringContainsString('REF-TEST-001', $html);
        self::assertStringNotContainsString('REF-OTHER-DEPT', $html);
        self::assertStringContainsString('50%', $html);
        $db->close();
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAdminFeedbackReportRendersFilteredDepartmentResults(): void
    {
        $db = $this->openTestDatabase();
        $this->createDashboardFixtures($db);
        $this->startSession([
            'user_id' => 801,
            'role' => 'admin',
            'full_name' => 'Test Administrator',
        ]);
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = ['department' => 'Test Department'];

        $html = $this->renderPage(__DIR__ . '/../admin/feedback.php', $db);

        self::assertStringContainsString('<title>Feedback | Admin</title>', $html);
        self::assertStringContainsString('Feedback for Test Department', $html);
        self::assertStringContainsString('Department feedback', $html);
        self::assertStringContainsString('Test Student', $html);
        $db->close();
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAdminActivityPageRendersTheSignedInAdministratorsUpdates(): void
    {
        $db = $this->openTestDatabase();
        $this->createDashboardFixtures($db);
        $this->startSession([
            'user_id' => 801,
            'role' => 'admin',
            'full_name' => 'Test Administrator',
        ]);
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = [];

        $html = $this->renderPage(__DIR__ . '/../admin/activity.php', $db);

        self::assertStringContainsString('<title>Recent Activity | Admin</title>', $html);
        self::assertStringContainsString('REF-TEST-001', $html);
        self::assertStringContainsString('Admin status review', $html);
        $db->close();
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testDepartmentActivityPageRendersAssignedComplaintUpdates(): void
    {
        $db = $this->openTestDatabase();
        $this->createDashboardFixtures($db);
        $this->startSession([
            'user_id' => 803,
            'role' => 'department',
            'department_id' => 88,
            'full_name' => 'Department Tester',
        ]);
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = [];

        $html = $this->renderPage(__DIR__ . '/../department/activity.php', $db);

        self::assertStringContainsString('<title>Activity History | Department</title>', $html);
        self::assertStringContainsString('REF-TEST-001', $html);
        self::assertStringContainsString('Technician assigned', $html);
        $db->close();
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testStudentAttachmentEndpointListsOnlyOwnedComplaintFiles(): void
    {
        $db = $this->openTestDatabase();
        $this->createDashboardFixtures($db);
        $db->query('CREATE TEMPORARY TABLE complaint_attachments (
            id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            complaint_id INT NOT NULL,
            original_name VARCHAR(255) NOT NULL,
            stored_name VARCHAR(255) NOT NULL,
            file_type VARCHAR(100) NOT NULL,
            file_size INT UNSIGNED NOT NULL,
            uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )');
        $db->query("INSERT INTO complaint_attachments
                    (id, complaint_id, original_name, stored_name, file_type, file_size)
                    VALUES (1, 901, 'evidence.png', 'stored-evidence.png', 'image/png', 1234)");
        $this->startSession([
            'user_id' => 802,
            'role' => 'student',
            'full_name' => 'Test Student',
        ]);
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = ['complaint_id' => 901];

        $response = $this->renderPage(__DIR__ . '/../complaint_attachments.php', $db);
        $payload = json_decode($response, true);

        self::assertIsArray($payload);
        self::assertSame([[
            'id' => 1,
            'original_name' => 'evidence.png',
            'file_type' => 'image/png',
            'file_size' => 1234,
        ]], $payload['attachments']);
        $db->close();
    }

    private function openTestDatabase(): mysqli
    {
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        $db = new mysqli('localhost', 'root', '', 'zppsu_complaint_test');
        $db->set_charset('utf8mb4');

        $database = $db->query('SELECT DATABASE() AS name')->fetch_assoc()['name'] ?? '';
        if ($database !== 'zppsu_complaint_test') {
            $db->close();
            throw new RuntimeException('Safety stop: page tests must use zppsu_complaint_test.');
        }

        return $db;
    }

    private function createDashboardFixtures(mysqli $db): void
    {
        $db->query('CREATE TEMPORARY TABLE users (
            id INT PRIMARY KEY,
            full_name VARCHAR(150) NOT NULL,
            username VARCHAR(80) NOT NULL,
            student_number VARCHAR(50) NOT NULL,
            email VARCHAR(150) NOT NULL,
            password VARCHAR(255) NOT NULL DEFAULT "",
            course VARCHAR(100) NULL,
            year_level VARCHAR(30) NULL,
            section VARCHAR(30) NULL,
            phone_number VARCHAR(50) NULL,
            role VARCHAR(30) NOT NULL,
            account_status VARCHAR(30) NOT NULL DEFAULT "active",
            department_id INT NULL
        )');
        $db->query('CREATE TEMPORARY TABLE departments (
            id INT PRIMARY KEY,
            department_name VARCHAR(100) NOT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1
        )');
        $db->query('CREATE TEMPORARY TABLE complaint_categories (
            id INT PRIMARY KEY,
            category_name VARCHAR(100) NOT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1
        )');
        $db->query('CREATE TEMPORARY TABLE complaints (
            id INT PRIMARY KEY,
            reference_number VARCHAR(50) NOT NULL,
            user_id INT NOT NULL,
            department_id INT NULL,
            subject VARCHAR(150) NOT NULL,
            category VARCHAR(100) NOT NULL,
            description TEXT NOT NULL,
            is_anonymous TINYINT(1) NOT NULL DEFAULT 0,
            status VARCHAR(30) NOT NULL,
            submitted_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL
        )');
        $db->query('CREATE TEMPORARY TABLE complaint_updates (
            id INT PRIMARY KEY,
            complaint_id INT NOT NULL,
            user_id INT NOT NULL,
            old_status VARCHAR(30) NOT NULL,
            new_status VARCHAR(30) NOT NULL,
            remarks TEXT NOT NULL,
            created_at DATETIME NOT NULL
        )');
        $db->query('CREATE TEMPORARY TABLE feedback (
            id INT PRIMARY KEY,
            user_id INT NOT NULL,
            subject VARCHAR(150) NOT NULL,
            message TEXT NOT NULL,
            rating TINYINT NULL,
            status VARCHAR(30) NOT NULL,
            submitted_at DATETIME NOT NULL,
            is_anonymous TINYINT(1) NOT NULL DEFAULT 0
        )');
        $db->query('CREATE TEMPORARY TABLE complaint_system_settings (
            setting_key VARCHAR(100) PRIMARY KEY,
            setting_value VARCHAR(100) NOT NULL
        )');
        $db->query('CREATE TEMPORARY TABLE user_settings (
            user_id INT PRIMARY KEY,
            complaint_updates TINYINT(1) NOT NULL DEFAULT 1,
            complaint_responses TINYINT(1) NOT NULL DEFAULT 1,
            feedback_updates TINYINT(1) NOT NULL DEFAULT 1,
            email_notifications TINYINT(1) NOT NULL DEFAULT 1
        )');
        $db->query("INSERT INTO users
                    (id, full_name, username, student_number, email, password, course, year_level, section, phone_number, role, department_id)
                    VALUES (801, 'Test Administrator', 'admin-test', '', 'admin@example.test', '', NULL, NULL, NULL, NULL, 'admin', NULL),
                           (802, 'Test Student', 'student-test', 'S-802', 'student@example.test', '', 'BS INFOTECH', '2nd Year', 'A', '09000000000', 'student', NULL),
                           (803, 'Department Tester', 'department-test', '', 'department@example.test', '', NULL, NULL, NULL, NULL, 'department', 88)");
        $db->query("INSERT INTO departments (id, department_name) VALUES (88, 'Test Department')");
        $db->query("INSERT INTO complaint_system_settings (setting_key, setting_value)
                    VALUES ('complaint_forwarding_mode', 'manual')");
        $db->query("INSERT INTO complaint_categories (id, category_name) VALUES (1, 'Facilities')");
        $db->query("INSERT INTO complaints
                    (id, reference_number, user_id, department_id, subject, category, description, is_anonymous, status, submitted_at, updated_at)
                    VALUES
                    (901, 'REF-TEST-001', 802, 88, 'Broken projector <script>', 'Facilities', '<script>alert(1)</script>', 0, 'In Progress', '2025-01-02 10:00:00', '2025-01-03 10:00:00'),
                    (902, 'REF-TEST-002', 802, 88, 'Resolved concern', 'Facilities', 'Completed repair', 0, 'Resolved', '2025-01-01 10:00:00', '2025-01-04 10:00:00'),
                    (903, 'REF-OTHER-DEPT', 802, 99, 'Other department concern', 'Facilities', 'Not assigned here', 0, 'In Progress', '2025-01-06 10:00:00', '2025-01-06 10:00:00'),
                    (904, 'REF-PENDING-001', 802, NULL, 'Unassigned pending concern', 'Facilities', 'Awaiting routing', 0, 'Pending', '2025-01-07 10:00:00', '2025-01-07 10:00:00')");
        $db->query("INSERT INTO complaint_updates
                    (id, complaint_id, user_id, old_status, new_status, remarks, created_at)
                    VALUES (1, 901, 803, 'Under Review', 'In Progress', 'Technician assigned', '2025-01-03 10:00:00'),
                           (2, 901, 801, 'In Progress', 'In Progress', 'Admin status review', '2025-01-04 10:00:00')");
        $db->query("INSERT INTO feedback (id, user_id, subject, message, rating, status, submitted_at)
                    VALUES (1, 802, 'Feedback subject', 'The process was clear.', 5, 'New', '2025-01-05 10:00:00'),
                           (2, 802, 'Test Department', 'Department feedback', 4, 'Reviewed', '2025-01-06 10:00:00')");
    }

    private function renderPage(string $path, mysqli $db): string
    {
        $originalDirectory = getcwd();
        $originalBufferLevel = ob_get_level();
        chdir(dirname($path));
        ob_start();

        try {
            require $path;
            return (string)ob_get_clean();
        } finally {
            while (ob_get_level() > $originalBufferLevel) {
                ob_end_clean();
            }
            chdir($originalDirectory);
        }
    }

    private function startSession(array $session): void
    {
        session_start();
        $_SESSION = $session;
        session_write_close();
    }

    private function assertNoPersistentAcademicCatalogTables(mysqli $db): void
    {
        $result = $db->query(
            "SELECT TABLE_NAME FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME IN ('academic_programs', 'academic_colleges', 'academic_program_migrations')"
        );
        if ($result->num_rows !== 0) {
            throw new RuntimeException('Refusing to alter existing academic-program tables in the test database.');
        }
    }

    private function dropAcademicCatalogTables(mysqli $db): void
    {
        foreach (['academic_program_migrations', 'academic_colleges', 'academic_programs'] as $table) {
            $db->query("DROP TABLE IF EXISTS `{$table}`");
        }
    }
}
