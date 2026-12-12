<?php
session_start();
require_once '../db.php';
require_once '../auth.php';
require_once '../notification_helper.php';
require_once '../user_settings_helper.php';
require_once '../feedback_helper.php';
require_once '../department_helper.php';

require_login('student');
ensureUserSettingsSchema($db);
ensureFeedbackSchema($db);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: feedback.php");
    exit;
}
require_valid_csrf();

$office = trim($_POST['office'] ?? '');
$isAnonymous = ($_POST['anonymous'] ?? '') === '1' ? 1 : 0;
$rating = filter_input(INPUT_POST, 'rating', FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1, 'max_range' => 5]
]);
$message = trim($_POST['message'] ?? '');

if ($office === '' || $rating === false || $rating === null || $message === '') {
    $_SESSION['feedback_error'] = 'Please select an office, rating, and message.';
    header("Location: feedback.php");
    exit;
}

$departmentCheck = mysqli_prepare($db, 'SELECT id FROM departments WHERE department_name = ? LIMIT 1');
if (!$departmentCheck) {
    throw new RuntimeException('Unable to validate feedback department: ' . mysqli_error($db));
}
mysqli_stmt_bind_param($departmentCheck, 's', $office);
if (!mysqli_stmt_execute($departmentCheck)) {
    $error = mysqli_stmt_error($departmentCheck);
    mysqli_stmt_close($departmentCheck);
    throw new RuntimeException('Unable to validate feedback department: ' . $error);
}
$department = mysqli_fetch_assoc(mysqli_stmt_get_result($departmentCheck));
mysqli_stmt_close($departmentCheck);

if (!$department) {
    $_SESSION['feedback_error'] = 'Please select a valid department.';
    header("Location: feedback.php");
    exit;
}

$stmt = mysqli_prepare(
    $db,
    "INSERT INTO feedback (user_id, is_anonymous, subject, message, rating, status)
     VALUES (?, ?, ?, ?, ?, 'New')"
);
mysqli_stmt_bind_param($stmt, 'iissi', $_SESSION['user_id'], $isAnonymous, $office, $message, $rating);

if (mysqli_stmt_execute($stmt)) {
    $_SESSION['feedback_success'] = 'Thank you. Your feedback was submitted successfully.';
    $feedbackId = (int)mysqli_insert_id($db);
    $preference = mysqli_prepare($db, 'SELECT feedback_updates FROM user_settings WHERE user_id = ? LIMIT 1');
    if (!$preference) {
        throw new RuntimeException('Unable to load feedback notification preference: ' . mysqli_error($db));
    }
    mysqli_stmt_bind_param($preference, 'i', $_SESSION['user_id']);
    mysqli_stmt_execute($preference);
    $settings = mysqli_fetch_assoc(mysqli_stmt_get_result($preference));
    mysqli_stmt_close($preference);
    if ($settings && (int)$settings['feedback_updates'] === 1) {
        createNotification(
            $db,
            (int)$_SESSION['user_id'],
            'Feedback received',
            'Your feedback submission #' . $feedbackId . ' was received successfully.',
            'Feedback Update'
        );
    }
} else {
    $_SESSION['feedback_error'] = 'Your feedback could not be saved. Please try again.';
}

mysqli_stmt_close($stmt);
header("Location: feedback.php");
exit;
