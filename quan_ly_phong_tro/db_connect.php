<?php
$servername = "localhost";
$username_db = "root"; // Thay bằng username CSDL của bạn
$password_db = "1234";   // Thay bằng password CSDL của bạn
$dbname = "quan_ly_phong_tro";

// Tạo kết nối
$conn = new mysqli($servername, $username_db, $password_db, $dbname);

// Kiểm tra kết nối
if ($conn->connect_error) {
    die("Kết nối thất bại: " . $conn->connect_error);
}
// echo "Kết nối thành công!"; // Bỏ comment để test
?>