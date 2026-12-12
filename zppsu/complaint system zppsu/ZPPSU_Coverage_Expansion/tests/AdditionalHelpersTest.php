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
        $this->db->query('CREATE TEMPORARY TABLE departments (id INT PRIMARY KEY, department_name VARCHAR(100) NOT NULL)');
        $this->db->query("INSERT INTO departments VALUES (2, 'Zeta'), (1, 'Alpha')");

        $this->assertSame([
            ['id' => 1, 'department_name' => 'Alpha'],
            ['id' => 2, 'department_name' => 'Zeta'],
        ], getDepartmentOptions($this->db));
    }

    public function testComplaintCategoriesAreReturnedInNameOrder(): void
    {
        $this->db->query('CREATE TEMPORARY TABLE complaint_categories (id INT PRIMARY KEY, category_name VARCHAR(100) NOT NULL)');
        $this->db->query("INSERT INTO complaint_categories VALUES (2, 'Facilities'), (1, 'Academic')");

        $this->assertSame([
            ['id' => '1', 'category_name' => 'Academic'],
            ['id' => '2', 'category_name' => 'Facilities'],
        ], getComplaintCategories($this->db));
    }

    public function testUserSettingsSchemaCreatesAllPreferenceColumns(): void
    {
        $this->db->query('CREATE TEMPORARY TABLE user_settings (user_id INT PRIMARY KEY)');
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
}
