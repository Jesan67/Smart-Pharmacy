<?php
// =====================================================================
// db.php
// Connects PHP to the MySQL database. Every page includes this file,
// so the connection settings live in ONE place.
// =====================================================================

// XAMPP default settings: user "root" with an empty password.
$db_host     = "localhost";
$db_user     = "root";
$db_password = "";
$db_name     = "smart_pharmacy";

// Make MySQL errors show up as PHP errors (exceptions),
// so we can catch them with try { } catch { }.
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// Open the connection. $conn is used by every page to run SQL.
$conn = new mysqli($db_host, $db_user, $db_password, $db_name);

// Use utf8mb4 so names in any language are saved correctly.
$conn->set_charset("utf8mb4");
