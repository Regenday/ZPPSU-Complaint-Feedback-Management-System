<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../auth.php';

final class AuthTest extends TestCase
{
    private array $originalSession;

    protected function setUp(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        $this->originalSession = $_SESSION;
        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->originalSession;
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_POST = [];
    }

    public function testPasswordVerificationSupportsHashedAndLegacyCredentials(): void
    {
        $hash = password_hash('correct-password', PASSWORD_DEFAULT);

        self::assertTrue(verify_password('correct-password', $hash));
        self::assertFalse(verify_password('incorrect-password', $hash));
        self::assertTrue(verify_password('legacy-password', 'legacy-password'));
        self::assertFalse(verify_password('incorrect-password', 'legacy-password'));
        self::assertFalse(verify_password('password', '$2y$not-a-valid-hash'));
    }

    public function testCsrfFieldCreatesAndReusesSessionToken(): void
    {
        $field = csrf_field();
        $token = $_SESSION['csrf_token'] ?? '';

        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $token);
        self::assertStringContainsString('name="csrf_token"', $field);
        self::assertStringContainsString('value="' . $token . '"', $field);
        self::assertStringContainsString($field, csrf_field());
    }

    public function testValidPostCsrfTokenIsAcceptedAndNonPostSkipsValidation(): void
    {
        $_SESSION['csrf_token'] = str_repeat('a', 64);
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST['csrf_token'] = $_SESSION['csrf_token'];

        require_valid_csrf();

        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_POST = [];
        require_valid_csrf();
        self::assertTrue(true);
    }

    public function testRequireLoginAllowsMatchingSessionRole(): void
    {
        $_SESSION['user_id'] = 1001;
        $_SESSION['role'] = 'student';

        require_login('student');

        self::assertSame(1001, $_SESSION['user_id']);
    }
}
