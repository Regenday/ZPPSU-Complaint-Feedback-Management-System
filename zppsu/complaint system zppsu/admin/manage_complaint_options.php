<?php
session_start();
require_once '../db.php';
require_once '../auth.php';
require_login('admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $_SESSION['category_management_flash'] = [
        'type' => 'error',
        'message' => 'Complaint categories and departments are managed separately now. No submitted options were changed.',
    ];
}

header('Location: categories.php');
exit;
