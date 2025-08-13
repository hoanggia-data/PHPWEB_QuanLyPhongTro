<?php
session_start();
require 'db_connect.php';

$message = '';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $username = trim($_POST['username']);
    $email = trim($_POST['email']);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];

    if (empty($username) || empty($email) || empty($password) || empty($confirm_password)) {
        $message = "Vui lòng điền đầy đủ thông tin.";
    } elseif ($password !== $confirm_password) {
        $message = "Mật khẩu xác nhận không khớp.";
    } elseif (strtolower($username) === 'admin') { // Không cho đăng ký username 'admin'
        $message = "Tên đăng nhập 'admin' đã được đặt trước.";
    } else {
        // Kiểm tra username hoặc email đã tồn tại chưa
        $stmt = $conn->prepare("SELECT id FROM users WHERE username = ? OR email = ?");
        $stmt->bind_param("ss", $username, $email);
        $stmt->execute();
        $stmt->store_result();

        if ($stmt->num_rows > 0) {
            $message = "Tên đăng nhập hoặc email đã tồn tại.";
        } else {
            // Hash mật khẩu
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $role = 'tenant'; // Mặc định tất cả đăng ký là 'tenant'

            $insert_stmt = $conn->prepare("INSERT INTO users (username, email, password, role) VALUES (?, ?, ?, ?)");
            $insert_stmt->bind_param("ssss", $username, $email, $hashed_password, $role);

            if ($insert_stmt->execute()) {
                $_SESSION['registration_success'] = "Đăng ký thành công! Vui lòng đăng nhập.";
                header("Location: login.php");
                exit();
            } else {
                $message = "Đăng ký thất bại: " . $conn->error;
            }
            $insert_stmt->close();
        }
        $stmt->close();
    }
}
$conn->close();
?>

<!DOCTYPE html>
<html>
<head>
    <title>Đăng Ký</title>
    <link rel="stylesheet" href="css/style.css"> <!-- Tùy chọn -->
</head>
<body>
    <div class="container">
        <h2>Đăng Ký Tài Khoản</h2>
        <?php if (!empty($message)): ?>
            <p class="message error"><?php echo $message; ?></p>
        <?php endif; ?>
        <form method="post" action="register.php">
            <div>
                <label for="username">Tên đăng nhập:</label>
                <input type="text" id="username" name="username" required>
            </div>
            <div>
                <label for="email">Email:</label>
                <input type="email" id="email" name="email" required>
            </div>
            <div>
                <label for="password">Mật khẩu:</label>
                <input type="password" id="password" name="password" required>
            </div>
            <div>
                <label for="confirm_password">Xác nhận mật khẩu:</label>
                <input type="password" id="confirm_password" name="confirm_password" required>
            </div>
            <button type="submit">Đăng Ký</button>
            <p>Đã có tài khoản? <a href="login.php">Đăng nhập ngay</a></p>
        </form>
    </div>
</body>
</html>