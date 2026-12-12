<?php

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

final class ApplicationPageSmokeTest extends TestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testDatabaseBootstrapKeepsAnInjectedTestConnection(): void
    {
        $db = $this->openTestDatabase();
        $connectionId = $db->thread_id;

        require __DIR__ . '/../db.php';

        self::assertSame($connectionId, $db->thread_id);
        self::assertSame(
            'zppsu_complaint_test',
            $db->query('SELECT DATABASE() AS name')->fetch_assoc()['name']
        );
        $db->close();
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testSessionBootstrapStartsASecurelyConfiguredSession(): void
    {
        $_SERVER['HTTPS'] = 'on';
        $_SERVER['SERVER_PORT'] = 443;

        require __DIR__ . '/../session_bootstrap.php';

        self::assertSame(PHP_SESSION_ACTIVE, session_status());
        self::assertTrue((bool)ini_get('session.use_strict_mode'));
        self::assertTrue((bool)ini_get('session.use_only_cookies'));
        self::assertTrue(session_get_cookie_params()['secure']);
        self::assertTrue(session_get_cookie_params()['httponly']);
        self::assertSame('Lax', session_get_cookie_params()['samesite']);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testLoginPageRendersForAnUnauthenticatedGetRequest(): void
    {
        $db = $this->openTestDatabase();
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SESSION = [];

        ob_start();
        require __DIR__ . '/../index.php';
        $html = ob_get_clean();

        self::assertStringContainsString('<title>Login | Complaint and Feedback System</title>', $html);
        self::assertStringContainsString('name="username"', $html);
        self::assertStringContainsString('name="password"', $html);
        self::assertNotEmpty($_SESSION['csrf_token'] ?? '');
        $db->close();
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testNotificationsEndpointReturnsOnlyTheSignedInUsersNotifications(): void
    {
        $db = $this->openTestDatabase();
        $db->query("CREATE TEMPORARY TABLE notifications (
            id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            title VARCHAR(150) NOT NULL,
            message TEXT NOT NULL,
            notification_type VARCHAR(80) NOT NULL DEFAULT 'Complaint',
            is_read TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $db->query("INSERT INTO notifications (user_id, title, message, is_read)
                    VALUES (7123, 'Visible', 'Belongs to this user', 0),
                           (7123, 'Read', 'Already seen', 1),
                           (7999, 'Private', 'Belongs to someone else', 0)");
        session_start();
        $_SESSION = ['user_id' => 7123];
        session_write_close();
        $_SERVER['REQUEST_METHOD'] = 'GET';

        ob_start();
        require __DIR__ . '/../notifications.php';
        $response = ob_get_clean();
        $payload = json_decode($response, true);

        self::assertIsArray($payload);
        self::assertSame(1, $payload['unread']);
        self::assertCount(2, $payload['notifications']);
        self::assertSame(['Read', 'Visible'], array_column($payload['notifications'], 'title'));
        self::assertNotEmpty($payload['csrf_token']);
        $db->close();
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testRegistrationPageRendersProgramChoices(): void
    {
        $db = $this->openTestDatabase();
        $existingTables = $db->query(
            "SELECT TABLE_NAME FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME IN ('academic_programs', 'academic_colleges', 'academic_program_migrations')"
        );
        self::assertSame(
            0,
            $existingTables->num_rows,
            'Refusing to alter existing academic-program tables in the test database.'
        );
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SESSION = [];

        try {
            ob_start();
            require __DIR__ . '/../register.php';
            $html = ob_get_clean();

            self::assertStringContainsString('<title>Student Registration | Complaint and Feedback System</title>', $html);
            self::assertStringContainsString('name="student_number"', $html);
            self::assertStringContainsString('BS INFOTECH', $html);
            self::assertNotEmpty($programs);
        } finally {
            foreach (['academic_program_migrations', 'academic_colleges', 'academic_programs'] as $table) {
                $db->query("DROP TABLE IF EXISTS `$table`");
            }
            $db->close();
        }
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
}
