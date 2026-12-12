<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../complaint_category_helper.php';
require_once __DIR__ . '/../department_helper.php';
require_once __DIR__ . '/../feedback_helper.php';
require_once __DIR__ . '/../user_settings_helper.php';

final class AdditionalHelpersTest extends TestCase
{
    private mysqli $db;

    protected function setUp(): void
    {
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        $this->db = new mysqli('localhost', 'root', '', 'zppsu_complaint_test');
        $this->db->set_charset('utf8mb4');

        $database = $this->db->query('SELECT DATABASE() AS db_name')->fetch_assoc()['db_name'] ?? '';
        if ($database !== 'zppsu_complaint_test') {
            throw new RuntimeException('Safety stop: tests must use zppsu_complaint_test.');
        }
    }

    protected function tearDown(): void
    {
        if (isset($this->db) && $this->db instanceof mysqli) {
            $this->db->close();
        }
    }

    public function testDepartmentOptionsAreReturnedInNameOrderWithIntegerIds(): void
    {
        $this->db->query('CREATE TEMPORARY TABLE departments (id INT PRIMARY KEY, department_name VARCHAR(100) NOT NULL, is_active TINYINT(1) NOT NULL DEFAULT 1)');
        $this->db->query("INSERT INTO departments (id, department_name, is_active) VALUES (2, 'Zeta', 1), (1, 'Alpha', 1), (3, 'Hidden', 0)");

        $this->assertSame([
            ['id' => 1, 'department_name' => 'Alpha'],
            ['id' => 2, 'department_name' => 'Zeta'],
        ], getDepartmentOptions($this->db));
    }

    public function testDepartmentOptionsReturnAnEmptyListWhenNoActiveDepartmentsExist(): void
    {
        $this->db->query('CREATE TEMPORARY TABLE departments (id INT PRIMARY KEY, department_name VARCHAR(100) NOT NULL, is_active TINYINT(1) NOT NULL DEFAULT 1)');
        $this->db->query("INSERT INTO departments (id, department_name, is_active) VALUES (1, 'Inactive', 0)");

        $this->assertSame([], getDepartmentOptions($this->db));
    }

    public function testDepartmentAndCategoryHelpersReportSchemaErrors(): void
    {
        mysqli_report(MYSQLI_REPORT_OFF);
        try {
            $this->assertRuntimeException(fn() => getDepartmentOptions($this->db));
            $this->assertRuntimeException(fn() => getComplaintCategories($this->db));
        } finally {
            mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        }
    }

    public function testComplaintCategoriesAreReturnedInNameOrder(): void
    {
        $this->db->query('CREATE TEMPORARY TABLE complaint_categories (id INT PRIMARY KEY, category_name VARCHAR(100) NOT NULL, is_active TINYINT(1) NOT NULL DEFAULT 1)');
        $this->db->query("INSERT INTO complaint_categories (id, category_name, is_active) VALUES (2, 'Facilities', 1), (1, 'Academic', 1), (3, 'Hidden', 0)");

        $this->assertSame([
            ['id' => '1', 'category_name' => 'Academic'],
            ['id' => '2', 'category_name' => 'Facilities'],
        ], getComplaintCategories($this->db));
    }

    public function testComplaintCategoriesReturnAnEmptyListWhenNoActiveCategoriesExist(): void
    {
        $this->db->query('CREATE TEMPORARY TABLE complaint_categories (id INT PRIMARY KEY, category_name VARCHAR(100) NOT NULL, is_active TINYINT(1) NOT NULL DEFAULT 1)');
        $this->db->query("INSERT INTO complaint_categories (id, category_name, is_active) VALUES (1, 'Inactive', 0)");

        $this->assertSame([], getComplaintCategories($this->db));
    }

    public function testUserSettingsSchemaCreatesAllPreferenceColumns(): void
    {
        $this->db->query('CREATE TEMPORARY TABLE user_settings (user_id INT PRIMARY KEY)');
        ensureUserSettingsSchema($this->db);
        ensureUserSettingsSchema($this->db);

        $columns = $this->db->query('SHOW COLUMNS FROM user_settings');
        $names = [];
        while ($row = $columns->fetch_assoc()) {
            $names[] = $row['Field'];
        }

        $this->assertContains('complaint_updates', $names);
        $this->assertContains('complaint_responses', $names);
        $this->assertContains('feedback_updates', $names);
        $this->assertContains('email_notifications', $names);
    }

    public function testFeedbackSchemaAddsAnonymousPreferenceWhenMissing(): void
    {
        $this->db->query('CREATE TEMPORARY TABLE feedback (id INT PRIMARY KEY, user_id INT NOT NULL)');
        ensureFeedbackSchema($this->db);

        $result = $this->db->query("SHOW COLUMNS FROM feedback LIKE 'is_anonymous'");
        $this->assertSame(1, $result->num_rows);
    }

    public function testFeedbackSchemaDoesNotDuplicateExistingAnonymousColumn(): void
    {
        $this->db->query('CREATE TEMPORARY TABLE feedback (id INT PRIMARY KEY, user_id INT NOT NULL, is_anonymous TINYINT(1) NOT NULL DEFAULT 0)');
        ensureFeedbackSchema($this->db);

        $result = $this->db->query("SHOW COLUMNS FROM feedback LIKE 'is_anonymous'");
        $this->assertSame(1, $result->num_rows);
    }

    public function testFeedbackStatementBinderBindsMixedTypedParameters(): void
    {
        $statement = $this->db->prepare('SELECT ? AS department_id, ? AS department_name');
        $parameters = [42, 'Student Affairs'];

        bindFeedbackStatement($statement, 'is', $parameters);
        $this->assertTrue($statement->execute());
        $row = $statement->get_result()->fetch_assoc();

        $this->assertSame(42, $row['department_id']);
        $this->assertSame('Student Affairs', $row['department_name']);
        $statement->close();
    }

    public function testFeedbackStatementBinderAllowsQueriesWithoutParameters(): void
    {
        $statement = $this->db->prepare('SELECT 7 AS value');
        $parameters = [];

        bindFeedbackStatement($statement, '', $parameters);

        $this->assertTrue($statement->execute());
        $this->assertSame(7, $statement->get_result()->fetch_assoc()['value']);
        $statement->close();
    }

    public function testAdminFeedbackReportFiltersSummariesAndPaginatesResults(): void
    {
        $this->createFeedbackReportFixtures();

        $allFeedback = loadAdminFeedbackReport($this->db, '', 0, 1, 10);
        $this->assertSame(12, $allFeedback['totalFeedback']);
        $this->assertSame(3.0, (float)$allFeedback['feedbackSummary']['average_rating']);
        $this->assertSame(3, $allFeedback['ratingCounts'][1]);
        $this->assertSame(3, $allFeedback['ratingCounts'][5]);
        $this->assertSame(12, $allFeedback['filteredFeedbackCount']);
        $this->assertSame(2, $allFeedback['totalPages']);
        $this->assertCount(10, $allFeedback['feedback']);
        $this->assertSame('Name 12', $allFeedback['feedback'][0]['full_name']);

        $secondPage = loadAdminFeedbackReport($this->db, '', 0, 2, 10);
        $this->assertSame(2, $secondPage['page']);
        $this->assertCount(2, $secondPage['feedback']);

        $filtered = loadAdminFeedbackReport($this->db, 'Office A', 5, 1, 1);
        $this->assertSame(11, $filtered['totalFeedback']);
        $this->assertSame(2, $filtered['ratingCounts'][5]);
        $this->assertSame(2, $filtered['filteredFeedbackCount']);
        $this->assertSame(2, $filtered['totalPages']);
        $this->assertCount(1, $filtered['feedback']);
        $this->assertSame(5, (int)$filtered['feedback'][0]['rating']);

        $clamped = loadAdminFeedbackReport($this->db, 'Office A', 99, 99, 10);
        $this->assertSame(0, $clamped['ratingFilter']);
        $this->assertSame(2, $clamped['page']);
        $this->assertSame(11, $clamped['filteredFeedbackCount']);
        $this->assertSame(0, loadAdminFeedbackReport($this->db, "Office A' OR 1=1 --", 0)['filteredFeedbackCount']);
    }

    public function testFeedbackSchemaCanBeEnsuredRepeatedly(): void
    {
        $this->db->query('CREATE TEMPORARY TABLE feedback (id INT PRIMARY KEY, user_id INT NOT NULL)');

        ensureFeedbackSchema($this->db);
        ensureFeedbackSchema($this->db);

        $result = $this->db->query("SHOW COLUMNS FROM feedback LIKE 'is_anonymous'");
        $this->assertSame(1, $result->num_rows);
    }

    public function testFeedbackSchemaReportsMissingRequiredColumn(): void
    {
        $this->db->query('CREATE TEMPORARY TABLE feedback (id INT NOT NULL PRIMARY KEY)');
        mysqli_report(MYSQLI_REPORT_OFF);

        try {
            $this->assertRuntimeException(fn() => ensureFeedbackSchema($this->db));
        } finally {
            mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        }
    }

    private function assertRuntimeException(callable $operation): void
    {
        try {
            $operation();
            self::fail('Expected a RuntimeException.');
        } catch (RuntimeException $error) {
            self::assertNotSame('', $error->getMessage());
        }
    }

    private function createFeedbackReportFixtures(): void
    {
        $this->db->query('CREATE TEMPORARY TABLE users (id INT NOT NULL PRIMARY KEY, full_name VARCHAR(150) NOT NULL)');
        $this->db->query("CREATE TEMPORARY TABLE feedback (
            id INT NOT NULL PRIMARY KEY,
            user_id INT NULL,
            is_anonymous TINYINT(1) NOT NULL DEFAULT 0,
            subject VARCHAR(150) NOT NULL,
            message TEXT NOT NULL,
            rating TINYINT UNSIGNED NOT NULL,
            status VARCHAR(30) NOT NULL,
            submitted_at DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $user = $this->db->prepare('INSERT INTO users (id, full_name) VALUES (?, ?)');
        $feedback = $this->db->prepare(
            'INSERT INTO feedback (id, user_id, subject, message, rating, status, submitted_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );

        for ($id = 1; $id <= 11; $id++) {
            $userId = $id;
            $name = 'Name ' . $id;
            $user->bind_param('is', $userId, $name);
            $user->execute();

            $subject = 'Office A';
            $message = 'Feedback ' . $id;
            $rating = (($id - 1) % 5) + 1;
            $status = 'New';
            $submittedAt = sprintf('2026-01-%02d 12:00:00', $id);
            $feedback->bind_param('iississ', $id, $userId, $subject, $message, $rating, $status, $submittedAt);
            $feedback->execute();
        }

        $id = 12;
        $userId = 12;
        $name = 'Name 12';
        $user->bind_param('is', $userId, $name);
        $user->execute();
        $subject = 'Office B';
        $message = 'Feedback 12';
        $rating = 5;
        $status = 'New';
        $submittedAt = '2026-02-01 12:00:00';
        $feedback->bind_param('iississ', $id, $userId, $subject, $message, $rating, $status, $submittedAt);
        $feedback->execute();

        $user->close();
        $feedback->close();
    }
}
