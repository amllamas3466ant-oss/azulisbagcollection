<?php

define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'azulis_db');

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

if ($conn->connect_error) {
    die(
        'Database connection failed: ' . $conn->connect_error .
        '<br>Open phpMyAdmin and import database.sql first.'
    );
}

// Store names and special characters correctly (₱, em dashes, etc.).
$conn->set_charset('utf8mb4');
