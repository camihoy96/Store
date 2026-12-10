<?php
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$servername = "localhost";                
$username   = "u381839678_SJE_app";
$password   = "@SJEapp2026!";
$dbname     = "u381839678_sje";

$conn = new mysqli($servername, $username, $password, $dbname);
$conn->set_charset("utf8mb4");
?>
