<?php
mysqli_report(MYSQLI_REPORT_OFF);

if (!isset($db) || !($db instanceof mysqli)) {
    $db = mysqli_connect('localhost', 'root', '', 'zppsu_complaint_system');

    if (!$db) {
        error_log('Database connection failed: ' . mysqli_connect_error());
        http_response_code(500);
        exit('Unable to connect to the complaint system database. Check your XAMPP MySQL service and db.php settings.');
    }
}

if (!mysqli_set_charset($db, 'utf8mb4')) {
    error_log('Database charset setup failed: ' . mysqli_error($db));
    http_response_code(500);
    exit('Unable to initialize the database connection.');
}
