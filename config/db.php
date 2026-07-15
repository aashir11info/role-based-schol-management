<?php
// ==========================================================
// DATABASE CONNECTION
// Default XAMPP MySQL credentials: user "root", no password
// ==========================================================
$conn = new mysqli("localhost", "root", "", "school_system");

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
