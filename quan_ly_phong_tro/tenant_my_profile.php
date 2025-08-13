<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
require 'db_connect.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'tenant') {
    header("Location: login.php");
    exit();
}

$tenant_user_id = $_SESSION['user_id'];
$tenant_username = $_SESSION['username']; // Dùng để hiển thị nếu full_name chưa có
$message = '';
$error_message = '';

// Xử lý cập nhật thông tin cá nhân
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action_type']) && $_POST['action_type'] == 'update_profile') {
    $full_name = trim($_POST['full_name']);
    $phone_number = trim($_POST['phone_number']);
    $email = trim($_POST['email']); // Cho phép cập nhật email
    $id_card_number = trim($_POST['id_card_number']);
    $address = trim($_POST['address']);
    $date_of_birth = !empty($_POST['date_of_birth']) ? $_POST['date_of_birth'] : null;
    $occupation = trim($_POST['occupation']);
    $emergency_contact_name = trim($_POST['emergency_contact_name']);
    $emergency_contact_phone = trim($_POST['emergency_contact_phone']);
    $notes = trim($_POST['notes']); // Khách thuê có thể tự ghi chú cho mình (ít dùng) hoặc bỏ trường này

    // Validate dữ liệu
    if (empty($full_name)) {
        $error_message = "Họ và tên không được để trống.";
    } elseif (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error_message = "Địa chỉ email không hợp lệ.";
    } else {
        // Kiểm tra trùng lặp email (nếu email thay đổi và là UNIQUE)
        $stmt_check_email = $conn->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
        if (!$stmt_check_email) {
            $error_message = "Lỗi chuẩn bị kiểm tra email: " . $conn->error;
        } else {
            $stmt_check_email->bind_param("si", $email, $tenant_user_id);
            $stmt_check_email->execute();
            $stmt_check_email->store_result();
            if ($stmt_check_email->num_rows > 0) {
                $error_message = "Địa chỉ email này đã được sử dụng bởi người dùng khác.";
            }
            $stmt_check_email->close();
        }

        // (Tùy chọn) Kiểm tra trùng lặp SĐT, CMND nếu chúng là UNIQUE và thay đổi
        // ...

        if (empty($error_message)) { // Nếu không có lỗi validate hoặc trùng lặp
            $stmt_update = $conn->prepare("UPDATE users SET
                                            full_name = ?,
                                            phone_number = ?,
                                            email = ?,
                                            id_card_number = ?,
                                            address = ?,
                                            date_of_birth = ?,
                                            occupation = ?,
                                            emergency_contact_name = ?,
                                            emergency_contact_phone = ?,
                                            notes = ?
                                        WHERE id = ? AND role = 'tenant'");
            if (!$stmt_update) {
                $error_message = "Lỗi chuẩn bị cập nhật thông tin: " . $conn->error;
            } else {
                $stmt_update->bind_param("ssssssssssi",
                    $full_name, $phone_number, $email, $id_card_number, $address,
                    $date_of_birth, $occupation, $emergency_contact_name, $emergency_contact_phone,
                    $notes, $tenant_user_id
                );

                if ($stmt_update->execute()) {
                    $message = "Cập nhật thông tin cá nhân thành công!";
                    // Cập nhật lại email trong session nếu nó thay đổi
                    if ($_SESSION['email'] != $email) { // Giả sử bạn lưu email trong session
                        $_SESSION['email'] = $email;
                    }
                } else {
                    $error_message = "Lỗi khi cập nhật thông tin: " . $stmt_update->error;
                }
                $stmt_update->close();
            }
        }
    }
}

// Lấy thông tin cá nhân hiện tại của khách thuê để hiển thị trên form
$tenant_profile_data = null;
$stmt_profile = $conn->prepare("SELECT * FROM users WHERE id = ? AND role = 'tenant'");
if ($stmt_profile) {
    $stmt_profile->bind_param("i", $tenant_user_id);
    $stmt_profile->execute();
    $result_profile = $stmt_profile->get_result();
    if ($result_profile->num_rows > 0) {
        $tenant_profile_data = $result_profile->fetch_assoc();
        $tenant_full_name = $tenant_profile_data['full_name'] ?: $tenant_username; // Cập nhật lại full_name nếu có
    } else {
        // Trường hợp hiếm, user bị xóa hoặc đổi role sau khi đăng nhập
        $error_message = "Không tìm thấy thông tin tài khoản của bạn.";
    }
    $stmt_profile->close();
} else {
    $error_message = "Lỗi khi lấy thông tin cá nhân: " . $conn->error;
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Thông tin cá nhân - <?php echo htmlspecialchars($tenant_full_name); ?></title>
    <link rel="stylesheet" href="css/tenant_style.css"> <!-- File CSS riêng cho trang tenant -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <style>
        /* CSS cơ bản, bạn có thể tùy chỉnh hoặc chuyển vào tenant_style.css */
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background-color: #f4f7f6; color: #333; line-height: 1.6; margin: 0; display: flex; }
        .tenant-sidebar { width: 260px; background-color: #34495e; color: #ecf0f1; padding: 25px 0; height: 100vh; position: fixed; overflow-y: auto; }
        .tenant-sidebar .profile-info { text-align: center; padding: 0 20px 20px 20px; border-bottom: 1px solid #4a627a; margin-bottom: 20px; }
        .tenant-sidebar .profile-info h3 { margin: 0; font-size: 1.2em; color: #fff; padding-top: 15px; }
        .tenant-sidebar nav a { display: block; color: #ecf0f1; padding: 13px 25px; text-decoration: none; font-size: 0.95em; transition: background-color 0.3s ease, padding-left 0.3s ease; border-left: 4px solid transparent; }
        .tenant-sidebar nav a i { margin-right: 12px; width: 20px; text-align: center; }
        .tenant-sidebar nav a:hover, .tenant-sidebar nav a.active { background-color: #4a627a; color: #fff; border-left-color: #3498db; padding-left: 30px; }

        .tenant-main-content { margin-left: 260px; padding: 30px; width: calc(100% - 260px); overflow-y: auto; }
        .tenant-header { background-color: #fff; padding: 20px 30px; margin-bottom: 30px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.07); display: flex; justify-content: space-between; align-items: center; }
        .tenant-header h1 { margin: 0; font-size: 1.8em; color: #2c3e50; }
        .tenant-header .logout-link { color: #e74c3c; text-decoration: none; font-weight: bold; }
        .tenant-header .logout-link:hover { text-decoration: underline; }

        .profile-form-container { background-color: #fff; padding: 25px; margin-bottom: 25px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); }
        .profile-form-container h2 { margin-top: 0; margin-bottom: 20px; color: #34495e; font-size: 1.6em; border-bottom: 1px solid #ecf0f1; padding-bottom: 10px; }
        .profile-form-container h2 i { margin-right: 10px; color: #3498db; }

        .form-grid { display: grid; grid-template-columns: 1fr; gap: 0 20px; /* Chỉ 1 cột cho mobile, gap cột sẽ có tác dụng khi > 1 cột */ }
        @media (min-width: 768px) { /* 2 cột cho tablet trở lên */
            .form-grid { grid-template-columns: 1fr 1fr; }
        }

        .form-group { margin-bottom: 18px; }
        .form-group label { display: block; margin-bottom: 6px; font-weight: 600; color: #555; font-size:0.9em; }
        .form-group input[type="text"],
        .form-group input[type="email"],
        .form-group input[type="tel"],
        .form-group input[type="date"],
        .form-group textarea {
            width: 100%;
            padding: 10px;
            border: 1px solid #ccc;
            border-radius: 5px;
            box-sizing: border-box;
            font-size: 0.95em;
        }
        .form-group input[readonly] { background-color: #f0f0f0; cursor: not-allowed; }
        .form-group textarea { min-height: 80px; resize: vertical; }
        .form-actions { margin-top: 25px; text-align: right; }
        .btn { padding: 10px 20px; text-decoration: none; border-radius: 5px; font-size: 1em; transition: background-color 0.2s; border: none; cursor: pointer; }
        .btn-primary { background-color: #3498db; color: white; }
        .btn-primary:hover { background-color: #2980b9; }
        .message.success { background-color: #d4edda; color: #155724; padding: 12px; margin-bottom: 20px; border-radius: 5px; border: 1px solid #c3e6cb;}
        .message.error { background-color: #f8d7da; color: #721c24; padding: 12px; margin-bottom: 20px; border-radius: 5px; border: 1px solid #f5c6cb;}
    </style>
</head>
<body>
    <div class="tenant-sidebar">
        <div class="profile-info">
            <h3><?php echo htmlspecialchars($tenant_full_name); ?></h3>
        </div>
        <nav>
            <a href="tenant_dashboard.php"><i class="fas fa-file-invoice-dollar"></i> Hóa đơn của tôi</a>
            <a href="tenant_my_profile.php" class="active"><i class="fas fa-user-edit"></i> Thông tin cá nhân</a>
            <a href="tenant_my_contracts.php"><i class="fas fa-file-contract"></i> Hợp đồng của tôi</a>
            <a href="tenant_submit_request.php"><i class="fas fa-tools"></i> Gửi Yêu cầu Sửa chữa</a>
            <a href="tenant_notifications.php"><i class="fas fa-bell"></i> Thông báo</a>
            <a href="logout.php"><i class="fas fa-sign-out-alt"></i> Đăng xuất</a>
        </nav>
    </div>

    <div class="tenant-main-content">
        <div class="tenant-header">
            <h1>Thông tin cá nhân</h1>
            <a href="logout.php" class="logout-link"><i class="fas fa-sign-out-alt"></i> Đăng xuất</a>
        </div>

        <?php if ($message): ?>
            <div class="message success"><?php echo $message; ?></div>
        <?php endif; ?>
        <?php if ($error_message): ?>
            <div class="message error"><?php echo $error_message; ?></div>
        <?php endif; ?>

        <div class="profile-form-container">
            <h2><i class="fas fa-id-card"></i> Cập nhật thông tin của bạn</h2>
            <?php if ($tenant_profile_data): ?>
            <form action="tenant_my_profile.php" method="post">
                <input type="hidden" name="action_type" value="update_profile">

                <div class="form-grid">
                    <div class="form-group">
                        <label for="username">Tên đăng nhập:</label>
                        <input type="text" id="username" name="username_display" value="<?php echo htmlspecialchars($tenant_profile_data['username']); ?>" readonly>
                        <small>Tên đăng nhập không thể thay đổi.</small>
                    </div>

                    <div class="form-group">
                        <label for="full_name">Họ và Tên (*):</label>
                        <input type="text" id="full_name" name="full_name" value="<?php echo htmlspecialchars($tenant_profile_data['full_name'] ?? ''); ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="email">Email (*):</label>
                        <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($tenant_profile_data['email'] ?? ''); ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="phone_number">Số Điện Thoại:</label>
                        <input type="tel" id="phone_number" name="phone_number" value="<?php echo htmlspecialchars($tenant_profile_data['phone_number'] ?? ''); ?>">
                    </div>

                     <div class="form-group">
                        <label for="id_card_number">Số CMND/CCCD:</label>
                        <input type="text" id="id_card_number" name="id_card_number" value="<?php echo htmlspecialchars($tenant_profile_data['id_card_number'] ?? ''); ?>">
                    </div>

                    <div class="form-group">
                        <label for="date_of_birth">Ngày Sinh:</label>
                        <input type="date" id="date_of_birth" name="date_of_birth" value="<?php echo htmlspecialchars($tenant_profile_data['date_of_birth'] ?? ''); ?>">
                    </div>

                    <div class="form-group">
                        <label for="occupation">Nghề Nghiệp:</label>
                        <input type="text" id="occupation" name="occupation" value="<?php echo htmlspecialchars($tenant_profile_data['occupation'] ?? ''); ?>">
                    </div>
                </div> <!-- end .form-grid -->

                <div class="form-group">
                    <label for="address">Địa chỉ thường trú:</label>
                    <textarea id="address" name="address"><?php echo htmlspecialchars($tenant_profile_data['address'] ?? ''); ?></textarea>
                </div>

                <hr style="margin: 20px 0;">
                <h3>Thông tin liên hệ khẩn cấp</h3>

                 <div class="form-grid">
                    <div class="form-group">
                        <label for="emergency_contact_name">Tên người liên hệ:</label>
                        <input type="text" id="emergency_contact_name" name="emergency_contact_name" value="<?php echo htmlspecialchars($tenant_profile_data['emergency_contact_name'] ?? ''); ?>">
                    </div>
                    <div class="form-group">
                        <label for="emergency_contact_phone">SĐT người liên hệ:</label>
                        <input type="tel" id="emergency_contact_phone" name="emergency_contact_phone" value="<?php echo htmlspecialchars($tenant_profile_data['emergency_contact_phone'] ?? ''); ?>">
                    </div>
                </div>

                <div class="form-group">
                    <label for="notes">Ghi Chú thêm (nếu có):</label>
                    <textarea id="notes" name="notes"><?php echo htmlspecialchars($tenant_profile_data['notes'] ?? ''); ?></textarea>
                </div>


                <div class="form-actions">
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Lưu thay đổi</button>
                </div>
            </form>
            <?php else: ?>
                <p class="no-data">Không thể tải dữ liệu cá nhân của bạn. Vui lòng liên hệ quản trị viên.</p>
            <?php endif; ?>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const currentPath = window.location.pathname.split("/").pop();
            const sidebarLinks = document.querySelectorAll('.tenant-sidebar nav a');
            sidebarLinks.forEach(link => {
                link.classList.remove('active');
                if (link.getAttribute('href') === currentPath) {
                    link.classList.add('active');
                }
            });
        });
    </script>
</body>
</html>