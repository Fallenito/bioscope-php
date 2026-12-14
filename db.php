<?php
require_once __DIR__ . '/config.php';

mysqli_report(MYSQLI_REPORT_OFF);

function bioscope_connect_server(): mysqli|false {
    $conn = mysqli_connect(DB_HOST, DB_USER, DB_PASS, '', DB_PORT);
    if (!$conn) {
        return false;
    }
    mysqli_set_charset($conn, 'utf8mb4');
    return $conn;
}

function bioscope_connect_db(): mysqli|false {
    $conn = mysqli_connect(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
    if (!$conn) {
        return false;
    }
    mysqli_set_charset($conn, 'utf8mb4');
    return $conn;
}