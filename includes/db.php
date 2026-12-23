<?php
// =====================================================================
// db.php
// Connects PHP to the MySQL database. Every page includes this file,
// so the connection settings live in ONE place.
// =====================================================================

// ---------------------------------------------------------------------
// DATABASE SETTINGS: the only lines you need to change.
//
// On XAMPP (your own computer) keep them as they are:
//     host "localhost", user "root", empty password, database "smart_pharmacy".
//
// On an online host (for example InfinityFree), copy the four values
// from the host's MySQL Databases page, for example:
//     $db_host     = "sql123.infinityfree.com";
//     $db_user     = "if0_12345678";
//     $db_password = "your MySQL password";
//     $db_name     = "if0_12345678_pharmacy";
// Change them in the host's File Manager only. Do not put your real
// online password on GitHub, because the repository is public.
// ---------------------------------------------------------------------
$db_host     = "localhost";
$db_user     = "root";
$db_password = "";
$db_name     = "smart_pharmacy";

// Use Bangladesh time for PHP dates (online servers often use another time zone).
date_default_timezone_set('Asia/Dhaka');

// Make MySQL errors show up as PHP errors (exceptions),
// so we can catch them with try { } catch { }.
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// Open the connection. $conn is used by every page to run SQL.
// If it fails (wrong settings), show a short, clear message and stop.
try {
    $conn = new mysqli($db_host, $db_user, $db_password, $db_name);
} catch (mysqli_sql_exception $error) {
    die("Could not connect to the database. Please check the settings at the top of includes/db.php.");
}

// Use utf8mb4 so names in any language are saved correctly.
$conn->set_charset("utf8mb4");

// Use Bangladesh time (UTC+6) for MySQL too, so NOW() and CURDATE() match PHP.
$conn->query("SET time_zone = '+06:00'");
