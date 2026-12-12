<?php

function verify_password($password, $stored_password)
{
    $stored_password = (string) $stored_password;

    if (password_verify($password, $stored_password)) {
        return true;
    }

    $info = password_get_info($stored_password);
    $isPasswordHash = !empty($info['algo'])
        || strpos($stored_password, '$2y$') === 0
        || strpos($stored_password, '$2a$') === 0
        || strpos($stored_password, '$argon2') === 0;

    return !$isPasswordHash && hash_equals($stored_password, (string) $password);
}

function csrf_field()
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return '<input type="hidden" name="csrf_token" value="' .
        htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') .
        '">';
}

function require_valid_csrf()
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return;
    }

    if (
        session_status() !== PHP_SESSION_ACTIVE ||
        empty($_SESSION['csrf_token']) ||
        !isset($_POST['csrf_token']) ||
        !is_string($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        http_response_code(403);
        exit('Invalid CSRF token.');
    }
}

function require_login($role = null)
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    if (!isset($_SESSION['user_id'])) {
        header("Location: ../index.php");
        exit;
    }

    if ($role !== null && ($_SESSION['role'] ?? '') !== $role) {
        header("Location: ../index.php");
        exit;
    }
}
