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
$tenant_username = $_SESSION['username'];
$message = ''; // <<<<====== KHỞI TẠO BIẾN $message
$error_message = ''; // <<<<====== KHỞI TẠO BIẾN $error_message

// --- LẤY TÊN KHÁCH THUÊ ---
$tenant_full_name = $tenant_username;
$stmt_tenant_name = $conn->prepare("SELECT full_name FROM users WHERE id = ?");
if ($stmt_tenant_name) {
    $stmt_tenant_name->bind_param("i", $tenant_user_id);
    $stmt_tenant_name->execute();
    $result_tenant_name = $stmt_tenant_name->get_result();
    if ($result_tenant_name->num_rows > 0) {
        $tenant_data = $result_tenant_name->fetch_assoc();
        $tenant_full_name = $tenant_data['full_name'] ?: $tenant_username;
    }
    $stmt_tenant_name->close();
} else {
    // Ghi log lỗi nếu prepare thất bại, và có thể gán error_message
    error_log("Lỗi chuẩn bị lấy tên khách thuê: " . $conn->error);
    $error_message .= " Không thể tải tên người dùng. ";
}


// --- ĐÁNH DẤU THÔNG BÁO LÀ ĐÃ ĐỌC (NẾU CÓ ACTION) ---
if (isset($_GET['action']) && $_GET['action'] == 'mark_read' && isset($_GET['id'])) {
    $notification_id_to_mark = (int)$_GET['id'];
    $stmt_mark_read = $conn->prepare("UPDATE notifications SET is_read = TRUE
                                      WHERE id = ? AND user_id = ? AND role_target = 'specific_tenant'");
    if ($stmt_mark_read) {
        $stmt_mark_read->bind_param("ii", $notification_id_to_mark, $tenant_user_id);
        if($stmt_mark_read->execute()){
            // Có thể thêm message thành công vào session nếu muốn thông báo rõ ràng hơn
            // $_SESSION['message_redirect'] = "Đã đánh dấu thông báo là đã đọc.";
        } else {
            // Ghi log lỗi
            error_log("Lỗi execute đánh dấu đã đọc: " . $stmt_mark_read->error);
            $error_message .= " Lỗi khi đánh dấu đã đọc. ";
        }
        $stmt_mark_read->close();
        // Để tránh lỗi lặp lại khi refresh, bạn có thể redirect về trang này không có action
        // header("Location: tenant_notifications.php");
        // exit();
        // Tuy nhiên, việc redirect sẽ làm mất $message/$error_message nếu không dùng session
        // Hiện tại, để đơn giản, cứ để trang tự load lại
    } else {
        error_log("Lỗi chuẩn bị đánh dấu đã đọc: " . $conn->error);
        $error_message .= " Lỗi hệ thống khi đánh dấu đã đọc. ";
    }
}


// --- LẤY DANH SÁCH THÔNG BÁO CHO KHÁCH THUÊ NÀY ---
$tenant_notifications = [];
$current_tenant_building_id = null; // Khởi tạo là null

$sql_tenant_building = "SELECT b.id FROM contracts c
                        JOIN rooms r ON c.room_id = r.id
                        JOIN buildings b ON r.building_id = b.id
                        WHERE c.tenant_user_id = ? AND c.status = 'active'
                        LIMIT 1";
$stmt_tenant_building = $conn->prepare($sql_tenant_building);
if($stmt_tenant_building){
    $stmt_tenant_building->bind_param("i", $tenant_user_id);
    $stmt_tenant_building->execute();
    $res_tenant_building = $stmt_tenant_building->get_result();
    if($res_tenant_building && $res_tenant_building->num_rows > 0){ // Kiểm tra $res_tenant_building
        $current_tenant_building_id = $res_tenant_building->fetch_assoc()['id'];
    }
    $stmt_tenant_building->close();
} else {
    error_log("Lỗi chuẩn bị lấy building ID của tenant: " . $conn->error);
    // $error_message .= " Lỗi lấy thông tin tòa nhà. "; // Có thể bỏ qua lỗi này để trang vẫn chạy
}


$sql_get_notifications = "SELECT n.id, n.title, n.message, n.created_at, n.role_target, n.is_read,
                                 u_creator.username as creator_name
                          FROM notifications n
                          LEFT JOIN users u_creator ON n.created_by = u_creator.id
                          WHERE
                            (n.role_target = 'all_tenants') OR
                            (n.role_target = 'specific_tenant' AND n.user_id = ?) OR
                            (? IS NOT NULL AND n.role_target = 'specific_building' AND n.building_id = ?)
                          ORDER BY n.is_read ASC, n.created_at DESC"; // Ưu tiên chưa đọc lên đầu

$stmt_get_notifications = $conn->prepare($sql_get_notifications);
if ($stmt_get_notifications) {
    $stmt_get_notifications->bind_param("iii", $tenant_user_id, $current_tenant_building_id, $current_tenant_building_id);
    if($stmt_get_notifications->execute()){ // Kiểm tra execute
        $result_get_notifications = $stmt_get_notifications->get_result();
        if($result_get_notifications){ // Kiểm tra get_result
            while ($notification = $result_get_notifications->fetch_assoc()) {
                $tenant_notifications[] = $notification;
            }
        } else {
            error_log("Lỗi get_result khi lấy thông báo: " . $stmt_get_notifications->error);
            $error_message .= " Lỗi khi lấy danh sách thông báo. ";
        }
    } else {
        error_log("Lỗi execute khi lấy thông báo: " . $stmt_get_notifications->error);
        $error_message .= " Lỗi khi thực thi lấy danh sách thông báo. ";
    }
    $stmt_get_notifications->close();
} else {
     $error_message .= " Lỗi khi chuẩn bị lấy danh sách thông báo: " . $conn->error;
}

// Lấy thông báo từ session (nếu có) - ĐẶT SAU CÁC KHỐI CÓ THỂ GÂY LỖI
if (isset($_SESSION['message_redirect'])) {
    $message = htmlspecialchars($_SESSION['message_redirect']); // Ghi đè nếu có
    unset($_SESSION['message_redirect']);
}
if (isset($_SESSION['error_message_redirect'])) {
    $error_message = ($error_message ? $error_message . "<br>" : "") . htmlspecialchars($_SESSION['error_message_redirect']); // Nối vào
    unset($_SESSION['error_message_redirect']);
}

$conn->close();
?>
<!-- HTML của tenant_notifications.php -->
<!-- ... (Giữ nguyên phần HTML) ... -->
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Thông Báo Của Bạn - <?php echo htmlspecialchars($tenant_full_name); ?></title>
    <link rel="stylesheet" href="css/tenant_style.css">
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

        .notifications-container { background-color: #fff; padding: 25px; margin-bottom: 25px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); }
        .notifications-container h2 { margin-top: 0; margin-bottom: 20px; color: #34495e; font-size: 1.6em; border-bottom: 1px solid #ecf0f1; padding-bottom: 10px; }
        .notifications-container h2 i { margin-right: 10px; color: #3498db; }

        .notification-item {
            border: 1px solid #e0e0e0;
            border-radius: 8px;
            margin-bottom: 15px;
            background-color: #fdfdfd;
            box-shadow: 0 1px 3px rgba(0,0,0,0.04);
            padding: 15px 20px;
        }
        .notification-item.unread {
            background-color: #e9f5ff; /* Nền màu xanh nhạt cho thông báo chưa đọc */
            border-left: 5px solid #3498db;
        }
        .notification-item h4 { margin: 0 0 8px 0; font-size: 1.1em; color: #2c3e50; }
        .notification-item .message-content { margin-bottom: 10px; font-size: 0.95em; line-height: 1.7; }
        .notification-item .meta-info { font-size: 0.85em; color: #7f8c8d; }
        .notification-item .meta-info .timestamp { margin-right: 15px; }
        .notification-item .meta-info .sender { font-weight: bold; }
        .notification-item .actions a {
            font-size: 0.85em;
            color: #3498db;
            text-decoration: none;
            margin-left: 10px;
        }
        .notification-item .actions a:hover { text-decoration: underline; }
        .no-data { color: #7f8c8d; font-style: italic; text-align: center; padding: 20px; }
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
            <a href="tenant_my_profile.php"><i class="fas fa-user-edit"></i> Thông tin cá nhân</a>
            <a href="tenant_my_contracts.php"><i class="fas fa-file-contract"></i> Hợp đồng của tôi</a>
            <a href="tenant_submit_request.php"><i class="fas fa-tools"></i> Gửi Yêu cầu Sửa chữa</a>
            <a href="tenant_notifications.php" class="active"><i class="fas fa-bell"></i> Thông báo</a>
            <a href="logout.php"><i class="fas fa-sign-out-alt"></i> Đăng xuất</a>
        </nav>
    </div>

    <div class="tenant-main-content">
        <div class="tenant-header">
            <h1>Thông Báo</h1>
            <a href="logout.php" class="logout-link"><i class="fas fa-sign-out-alt"></i> Đăng xuất</a>
        </div>

        <?php if ($message): ?>
            <div class="message success"><?php echo $message; ?></div>
        <?php endif; ?>
        <?php if (!empty($error_message)): ?>
            <div class="message error"><?php echo $error_message; ?></div>
        <?php endif; ?>

        <div class="notifications-container">
            <h2><i class="fas fa-bullhorn"></i> Thông báo của bạn</h2>
            <?php if (!empty($tenant_notifications)): ?>
                <?php foreach ($tenant_notifications as $notification): ?>
                    <div class="notification-item <?php echo ($notification['role_target'] == 'specific_tenant' && !$notification['is_read']) ? 'unread' : ''; ?>">
                        <h4><?php echo htmlspecialchars($notification['title']); ?></h4>
                        <div class="message-content">
                            <?php echo nl2br(htmlspecialchars($notification['message'])); ?>
                        </div>
                        <div class="meta-info">
                            <span class="timestamp"><i class="far fa-clock"></i> <?php echo date("H:i d/m/Y", strtotime($notification['created_at'])); ?></span>
                            <span class="sender"><i class="fas fa-user-shield"></i> Gửi bởi: <?php echo htmlspecialchars($notification['creator_name'] ?: 'Ban Quản Lý'); ?></span>
                            <?php if ($notification['role_target'] == 'specific_tenant' && !$notification['is_read']): ?>
                                <span class="actions">
                                    <a href="tenant_notifications.php?action=mark_read&id=<?php echo $notification['id']; ?>">Đánh dấu đã đọc</a>
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <p class="no-data">Bạn không có thông báo nào.</p>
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