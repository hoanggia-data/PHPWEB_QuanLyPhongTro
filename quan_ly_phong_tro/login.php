<?php
session_start();
require 'db_connect.php';

$error_message = '';
$registration_success_message = '';
$username_or_email_value = ''; // Giữ lại giá trị người dùng nhập

if (isset($_SESSION['registration_success'])) {
    $registration_success_message = $_SESSION['registration_success'];
    unset($_SESSION['registration_success']);
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $username_or_email = trim($_POST['username_or_email']);
    $password_input = $_POST['password'];
    $remember_me = isset($_POST['remember_me']); // Kiểm tra checkbox Ghi nhớ

    $username_or_email_value = $username_or_email; // Lưu lại để hiển thị nếu lỗi

    if (empty($username_or_email) || empty($password_input)) {
        $error_message = "Vui lòng nhập tên đăng nhập/email và mật khẩu.";
    } else {
        $sql = "SELECT id, username, password, role, email FROM users WHERE username = ? OR email = ?"; // Thêm email để dùng cho session
        $stmt = $conn->prepare($sql);

        if ($stmt) {
            $stmt->bind_param("ss", $username_or_email, $username_or_email);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($result->num_rows == 1) {
                $user = $result->fetch_assoc();
                if (password_verify($password_input, $user['password'])) {
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['role'] = $user['role'];
                    $_SESSION['full_name'] = $user['full_name'] ?? $user['username']; // Giả sử có cột full_name
                    $_SESSION['email'] = $user['email'];


                    if ($remember_me) {
                        // Tạo cookie để ghi nhớ đăng nhập (ví dụ: 30 ngày)
                        // Cần cơ chế an toàn hơn (ví dụ: token selector/verifier) cho remember me thực tế
                        $cookie_name = "remember_user_token";
                        // Đây là ví dụ đơn giản, không nên dùng ID trực tiếp cho production
                        $cookie_value = base64_encode($user['id'] . "::" . hash('sha256', $user['username'] . "SOME_SECRET_KEY"));
                        setcookie($cookie_name, $cookie_value, time() + (86400 * 30), "/"); // 86400 = 1 day
                    }

                    if ($user['role'] == 'admin') {
                        header("Location: admin_dashboard.php");
                        exit();
                    } else {
                        header("Location: tenant_dashboard.php");
                        exit();
                    }
                } else {
                    $error_message = "Sai mật khẩu. Vui lòng thử lại.";
                }
            } else {
                $error_message = "Tên đăng nhập hoặc email không tồn tại.";
            }
            $stmt->close();
        } else {
            $error_message = "Lỗi hệ thống. Vui lòng thử lại sau.";
            error_log("Login prepare error: " . $conn->error); // Ghi log lỗi
        }
    }
}

// Xử lý "Ghi nhớ đăng nhập" nếu có cookie (đặt trước khi có output HTML)
// Cần logic để xác minh cookie và tự động đăng nhập.
// Ví dụ đơn giản (cần cải thiện bảo mật):
/*
if (!isset($_SESSION['user_id']) && isset($_COOKIE['remember_user_token'])) {
    list($user_id_cookie, $hashed_username_cookie) = explode("::", base64_decode($_COOKIE['remember_user_token']), 2);
    $user_id_cookie = (int)$user_id_cookie;

    if ($user_id_cookie > 0) {
        $stmt_cookie = $conn->prepare("SELECT id, username, role, email, full_name FROM users WHERE id = ?");
        if ($stmt_cookie) {
            $stmt_cookie->bind_param("i", $user_id_cookie);
            $stmt_cookie->execute();
            $result_cookie = $stmt_cookie->get_result();
            if ($result_cookie->num_rows == 1) {
                $user_cookie = $result_cookie->fetch_assoc();
                if (hash('sha256', $user_cookie['username'] . "SOME_SECRET_KEY") === $hashed_username_cookie) {
                    // Tự động đăng nhập
                    $_SESSION['user_id'] = $user_cookie['id'];
                    $_SESSION['username'] = $user_cookie['username'];
                    $_SESSION['role'] = $user_cookie['role'];
                    $_SESSION['full_name'] = $user_cookie['full_name'] ?? $user_cookie['username'];
                    $_SESSION['email'] = $user_cookie['email'];

                    // Tạo lại cookie để gia hạn
                    $new_cookie_value = base64_encode($user_cookie['id'] . "::" . hash('sha256', $user_cookie['username'] . "SOME_SECRET_KEY"));
                    setcookie("remember_user_token", $new_cookie_value, time() + (86400 * 30), "/");

                    if ($user_cookie['role'] == 'admin') {
                        header("Location: admin_dashboard.php");
                        exit();
                    } else {
                        header("Location: tenant_dashboard.php");
                        exit();
                    }
                } else {
                    // Cookie không hợp lệ, xóa nó
                    setcookie("remember_user_token", "", time() - 3600, "/");
                }
            }
            $stmt_cookie->close();
        }
    }
}
*/
// Phần tự động đăng nhập bằng cookie nên được kiểm tra và phát triển cẩn thận hơn về bảo mật.

if (isset($conn) && $conn instanceof mysqli) {
    $conn->close();
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Đăng Nhập - Quản Lý Phòng Trọ</title>
    <link rel="stylesheet" href="css/login_style.css"> <!-- Hoặc css/style.css nếu dùng chung -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <!-- Bỏ thẻ <style> nội bộ vì đã chuyển sang file CSS -->
</head>
<body class="login-page"> <!-- Thêm class cho body -->
    <div class="login-container">
        <h2><i class="fas fa-sign-in-alt" style="margin-right:10px; color:#3498db;"></i>Đăng Nhập</h2>

        <?php if (!empty($error_message)): ?>
            <p class="message error"><i class="fas fa-exclamation-circle" style="margin-right:5px;"></i> <?php echo htmlspecialchars($error_message); ?></p>
        <?php endif; ?>
        <?php if (!empty($registration_success_message)): ?>
            <p class="message success"><i class="fas fa-check-circle" style="margin-right:5px;"></i> <?php echo htmlspecialchars($registration_success_message); ?></p>
        <?php endif; ?>

        <form method="post" action="login.php">
            <div class="form-group">
                <label for="username_or_email">Tên đăng nhập hoặc Email</label>
                <i class="fas fa-user input-icon"></i>
                <input type="text" id="username_or_email" name="username_or_email" value="<?php echo htmlspecialchars($username_or_email_value); ?>" required placeholder="Nhập tên đăng nhập hoặc email">
            </div>
            <div class="form-group">
                <label for="password">Mật khẩu</label>
                <i class="fas fa-lock input-icon"></i>
                <input type="password" id="password" name="password" required placeholder="Nhập mật khẩu">
            </div>

            <div class="options">
                <div class="remember-me">
                    <input type="checkbox" id="remember_me" name="remember_me" value="1">
                    <label for="remember_me">Ghi nhớ đăng nhập</label>
                </div>
                <a href="forgot_password.php">Quên mật khẩu?</a> <!-- Bạn cần tạo trang forgot_password.php -->
            </div>

            <button type="submit">Đăng Nhập</button>
        </form>
        <div class="links">
            <p>Chưa có tài khoản? <a href="register.php">Đăng ký ngay</a></p>
        </div>
    </div>
</body>
</html>