<?php
// db.php - database connection
$host = 'localhost';
$user = 'root';
$pass = '';
$db = 'skillshare_local';


//$conn = new mysqli($host, $user, $pass, $db);
$conn = new mysqli("127.0.0.1", "root", "", "skillshare_local");
if ($conn->connect_error) {
    die('Connection failed: ' . $conn->connect_error);
}

// Set charset to support all characters
$conn->set_charset("utf8mb4");
?>