<?php
session_start();
require_once '../db.php';
require_once '../auth.php';
require_login('admin');
header('Location: categories.php');
exit;
