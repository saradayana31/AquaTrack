<?php
$host = "localhost";
$user = "root";
<<<<<<< Updated upstream
$pass = "root123";
=======
$pass = "";
>>>>>>> Stashed changes
$dbname = "aquatrack_db";

$conn = new mysqli($host, $user, $pass, $dbname);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
