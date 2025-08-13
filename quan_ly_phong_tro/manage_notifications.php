<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
require 'db_connect.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

$admin_user_id = $_SESSION['user_id']; // ID của admin đang đăng nhập
$message = '';
$error_message = '';

// --- LẤY DỮ LIỆU CHO DROPDOWN ---
$tenants_list = [];
$sql_tenants = "SELECT id, full_name, username FROM users WHERE role = 'tenant' ORDER BY full_name ASC";
$result_tenants = $conn->query($sql_tenants);
if ($result_tenants && $result_tenants->num_rows > 0) {
    while ($row = $result_tenants->fetch_assoc()) {
        $tenants_list[] = $row;
    }
}

$buildings_list = [];
$sql_buildings = "SELECT id, name FROM buildings ORDER BY name ASC";
$result_buildings = $conn->query($sql_buildings);
if ($result_buildings && $result_buildings->num_rows > 0) {
    while ($row = $result_buildings->fetch_assoc()) {
        $buildings_list[] = $row;
    }
}
// --- KẾT THÚC LẤY DỮ LIỆU DROPDOWN ---


// --- XỬ LÝ GỬI THÔNG BÁO MỚI ---
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action_type']) && $_POST['action_type'] == 'send_notification') {
    $title = trim($_POST['title']);
    $message_content = trim($_POST['message_content']); // Đổi tên biến để không trùng với $message
    $role_target = $_POST['role_target'];
    $specific_user_id = ($_POST['role_target'] == 'specific_tenant' && !empty($_POST['specific_user_id'])) ? (int)$_POST['specific_user_id'] : null;
    $specific_building_id = ($_POST['role_target'] == 'specific_building' && !empty($_POST['specific_building_id'])) ? (int)$_POST['specific_building_id'] : null;

    if (empty($title) || empty($message_content)) {
        $error_message = "Tiêu đề và nội dung thông báo không được để trống.";
    } elseif ($role_target == 'specific_tenant' && empty($specific_user_id)) {
        $error_message = "Vui lòng chọn khách thuê cụ thể.";
    } elseif ($role_target == 'specific_building' && empty($specific_building_id)) {
        $error_message = "Vui lòng chọn tòa nhà cụ thể.";
    } else {
        $stmt_insert = $conn->prepare("INSERT INTO notifications (user_id, building_id, role_target, title, message, created_by)
                                       VALUES (?, ?, ?, ?, ?, ?)");
        if (!$stmt_insert) {
            $error_message = "Lỗi chuẩn bị gửi thông báo: " . $conn->error;
        } else {
            $stmt_insert->bind_param("iisssi", $specific_user_id, $specific_building_id, $role_target, $title, $message_content, $admin_user_id);
            if ($stmt_insert->execute()) {
                $_SESSION['message_redirect'] = "Thông báo đã được gửi thành công!";
                header("Location: manage_notifications.php");
                exit();
            } else {
                $error_message = "Lỗi khi gửi thông báo: " . $stmt_insert->error;
            }
            $stmt_insert->close();
        }
    }
}

// --- XỬ LÝ XÓA THÔNG BÁO (TÙY CHỌN) ---
if (isset($_GET['action']) && $_GET['action'] == 'delete_notification' && isset($_GET['id'])) {
    $delete_id = (int)$_GET['id'];
    // Trước khi xóa, có thể cân nhắc xóa các bản ghi trong notification_reads nếu bạn dùng bảng đó
    $stmt_delete = $conn->prepare("DELETE FROM notifications WHERE id = ?");
    if (!$stmt_delete) {
        $_SESSION['error_message_redirect'] = "Lỗi chuẩn bị xóa thông báo: " . $conn->error;
    } else {
        $stmt_delete->bind_param("i", $delete_id);
        if ($stmt_delete->execute()) {
            if ($stmt_delete->affected_rows > 0) {
                $_SESSION['message_redirect'] = "Xóa thông báo thành công!";
            } else {
                $_SESSION['error_message_redirect'] = "Không tìm thấy thông báo để xóa.";
            }
        } else {
            $_SESSION['error_message_redirect'] = "Lỗi khi xóa thông báo: " . $stmt_delete->error;
        }
        $stmt_delete->close();
    }
    header("Location: manage_notifications.php");
    exit();
}


// Lấy thông báo từ session (nếu có)
if (isset($_SESSION['message_redirect'])) {
    $message = htmlspecialchars($_SESSION['message_redirect']);
    unset($_SESSION['message_redirect']);
}
if (isset($_SESSION['error_message_redirect'])) {
    $error_message = ($error_message ? $error_message . "<br>" : "") . htmlspecialchars($_SESSION['error_message_redirect']);
    unset($_SESSION['error_message_redirect']);
}

// --- LẤY DANH SÁCH THÔNG BÁO ĐÃ GỬI ---
$sent_notifications = [];
$sql_sent_notifications = "SELECT n.*, u_creator.username as creator_username,
                                  u_receiver.full_name as specific_tenant_name,
                                  b.name as specific_building_name
                           FROM notifications n
                           LEFT JOIN users u_creator ON n.created_by = u_creator.id
                           LEFT JOIN users u_receiver ON n.user_id = u_receiver.id AND n.role_target = 'specific_tenant'
                           LEFT JOIN buildings b ON n.building_id = b.id AND n.role_target = 'specific_building'
                           ORDER BY n.created_at DESC";
$result_sent_notifications = $conn->query($sql_sent_notifications);
if ($result_sent_notifications && $result_sent_notifications->num_rows > 0) {
    while ($notification = $result_sent_notifications->fetch_assoc()) {
        $sent_notifications[] = $notification;
    }
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quản Lý Thông Báo - Admin Panel</title>
    <link rel="stylesheet" href="css/admin_style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <style>
        /* CSS chung và CSS cho trang này */
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background-color: #f4f7f6; color: #333; line-height: 1.6; margin: 0; display: flex; }
        .sidebar { width: 250px; background-color: #2c3e50; color: #ecf0f1; padding: 20px 0; height: 100vh; position: fixed; overflow-y: auto; }
        .sidebar h2 { text-align: center; margin-bottom: 30px; color: #fff; font-size: 1.8em; }
        .sidebar a { display: block; color: #ecf0f1; padding: 12px 20px; text-decoration: none; transition: background-color 0.3s ease, padding-left 0.3s ease; border-left: 3px solid transparent; }
        .sidebar a i { margin-right: 10px; width: 20px; text-align: center; }
        .sidebar a:hover, .sidebar a.active { background-color: #34495e; color: #fff; border-left-color: #3498db; padding-left: 25px; }

        .main-content { margin-left: 250px; padding: 30px; width: calc(100% - 250px); overflow-y: auto; }
        .main-content header { background-color: #fff; padding: 20px; margin-bottom: 30px; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
        .main-content header h1 { color: #2c3e50; margin-bottom: 5px; }
        .main-content header p { color: #7f8c8d; }

        .form-container, .table-container {
            background-color: #fff; padding: 20px; margin-bottom: 20px;
            border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        .form-container h3, .table-container h3 { margin-top: 0; margin-bottom: 15px; color: #2c3e50; }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; margin-bottom: 5px; font-weight: bold; color: #34495e; }
        .form-group input[type="text"], .form-group select, .form-group textarea {
            width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 4px; box-sizing: border-box;
        }
        .form-group textarea { min-height: 120px; resize: vertical; }
        .btn { padding: 8px 12px; border: none; border-radius: 4px; cursor: pointer; font-size: 0.95em; text-decoration: none; display: inline-block; margin-right: 5px; margin-bottom:5px; transition: background-color 0.3s ease; }
        .btn-primary { background-color: #3498db; color: white; } .btn-primary:hover { background-color: #2980b9; }
        .btn-danger { background-color: #e74c3c; color: white; } .btn-danger:hover { background-color: #c0392b; }
        .btn-sm { padding: 5px 10px; font-size: 0.85em; }

        table { width: 100%; border-collapse: collapse; margin-top: 20px; font-size: 0.9em;}
        th, td { border: 1px solid #ddd; padding: 10px; text-align: left; word-break: break-word;}
        th { background-color: #f2f2f2; color: #333; }
        tr:nth-child(even) { background-color: #f9f9f9; }
        .message.success { background-color: #d4edda; color: #155724; padding: 12px; margin-bottom: 20px; border-radius: 5px; border: 1px solid #c3e6cb;}
        .message.error { background-color: #f8d7da; color: #721c24; padding: 12px; margin-bottom: 20px; border-radius: 5px; border: 1px solid #f5c6cb;}
        .no-data { color: #7f8c8d; font-style: italic; text-align: center; padding: 20px; }
        .target-details { display: none; margin-top: 10px; } /* Ẩn ban đầu */
    </style>
</head>
<body class="page-manage page-manage-notifications">
    <div class="sidebar">
        <h2>Admin Panel</h2>
        <a href="admin_dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
        <a href="manage_buildings.php"><i class="fas fa-building"></i> Quản lý Tòa nhà</a>
        <a href="manage_rooms.php"><i class="fas fa-door-open"></i> Quản lý Phòng trọ</a>
        <a href="manage_tenants.php"><i class="fas fa-users"></i> Quản lý Khách thuê</a>
        <a href="manage_contracts.php"><i class="fas fa-file-contract"></i> Quản lý Hợp đồng</a>
        <a href="manage_invoices.php"><i class="fas fa-file-invoice-dollar"></i> Quản lý Hóa đơn</a>
        <a href="manage_services.php"><i class="fas fa-concierge-bell"></i> Quản lý Dịch vụ</a>
        <a href="manage_notifications.php" class="active"><i class="fas fa-bullhorn"></i> Quản Lý Thông Báo</a> <!-- THÊM LINK NÀY -->
        <a href="manage_requests.php"><i class="fas fa-tools"></i>Yêu cầu sửa chữa</a>
        <a href="logout.php" id="logout-link"><i class="fas fa-sign-out-alt"></i> Đăng xuất</a>
    </div>

    <div class="main-content">
        <header>
            <h1>Quản Lý Thông Báo</h1>
            <p>Tạo và xem các thông báo đã gửi đến khách thuê.</p>
        </header>

        <?php if ($message): ?>
            <div class="message success"><?php echo $message; ?></div>
        <?php endif; ?>
        <?php if (!empty($error_message)): ?>
            <div class="message error"><?php echo $error_message; ?></div>
        <?php endif; ?>

        <div class="form-container">
            <h3><i class="fas fa-paper-plane"></i> Gửi Thông Báo Mới</h3>
            <form action="manage_notifications.php" method="post" id="sendNotificationForm">
                <input type="hidden" name="action_type" value="send_notification">

                <div class="form-group">
                    <label for="title">Tiêu Đề Thông Báo (*):</label>
                    <input type="text" id="title" name="title" required>
                </div>

                <div class="form-group">
                    <label for="message_content">Nội Dung Thông Báo (*):</label>
                    <textarea id="message_content" name="message_content" required></textarea>
                </div>

                <div class="form-group">
                    <label for="role_target">Gửi Đến (*):</label>
                    <select id="role_target" name="role_target" required onchange="toggleTargetDetails(this.value)">
                        <option value="all_tenants" selected>Tất cả Khách Thuê</option>
                        <option value="specific_tenant">Một Khách Thuê Cụ Thể</option>
                        <option value="specific_building">Khách Thuê trong một Tòa Nhà</option>
                        <!-- <option value="all_users">Tất cả Người Dùng (bao gồm Admin)</option> -->
                    </select>
                </div>

                <div id="specific_tenant_details" class="target-details form-group">
                    <label for="specific_user_id">Chọn Khách Thuê:</label>
                    <select id="specific_user_id" name="specific_user_id">
                        <option value="">-- Chọn khách thuê --</option>
                        <?php foreach ($tenants_list as $tenant): ?>
                            <option value="<?php echo $tenant['id']; ?>">
                                <?php echo htmlspecialchars($tenant['full_name'] . ' (' . $tenant['username'] . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div id="specific_building_details" class="target-details form-group">
                    <label for="specific_building_id">Chọn Tòa Nhà:</label>
                    <select id="specific_building_id" name="specific_building_id">
                        <option value="">-- Chọn tòa nhà --</option>
                        <?php foreach ($buildings_list as $building): ?>
                            <option value="<?php echo $building['id']; ?>">
                                <?php echo htmlspecialchars($building['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <button type="submit" class="btn btn-primary"><i class="fas fa-paper-plane"></i> Gửi Thông Báo</button>
            </form>
        </div>

        <div class="table-container">
            <h3><i class="fas fa-history"></i> Lịch Sử Thông Báo Đã Gửi</h3>
            <?php if (!empty($sent_notifications)): ?>
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Tiêu Đề</th>
                        <th>Đối Tượng</th>
                        <th>Người Gửi</th>
                        <th>Ngày Gửi</th>
                        <th>Hành Động</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($sent_notifications as $notification): ?>
                        <tr>
                            <td><?php echo $notification['id']; ?></td>
                            <td>
                                <?php echo htmlspecialchars($notification['title']); ?>
                                <small style="display:block; color:gray; max-width:300px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;" title="<?php echo htmlspecialchars($notification['message']); ?>">
                                    <?php echo htmlspecialchars(mb_substr($notification['message'], 0, 70) . (mb_strlen($notification['message']) > 70 ? '...' : '')); ?>
                                </small>
                            </td>
                            <td>
                                <?php
                                switch ($notification['role_target']) {
                                    case 'all_tenants': echo 'Tất cả Khách Thuê'; break;
                                    case 'specific_tenant': echo 'Khách thuê: ' . htmlspecialchars($notification['specific_tenant_name'] ?: 'N/A'); break;
                                    case 'specific_building': echo 'Tòa nhà: ' . htmlspecialchars($notification['specific_building_name'] ?: 'N/A'); break;
                                    case 'all_users': echo 'Tất cả Người Dùng'; break;
                                    default: echo htmlspecialchars($notification['role_target']);
                                }
                                ?>
                            </td>
                            <td><?php echo htmlspecialchars($notification['creator_username'] ?: 'Hệ thống'); ?></td>
                            <td><?php echo date("d/m/Y H:i", strtotime($notification['created_at'])); ?></td>
                            <td>
                                <!-- <a href="#" class="btn btn-sm btn-info">Xem</a>  (Có thể tạo trang xem chi tiết thông báo) -->
                                <a href="manage_notifications.php?action=delete_notification&id=<?php echo $notification['id']; ?>"
                                   class="btn btn-sm btn-danger"
                                   onclick="return confirm('Bạn có chắc chắn muốn xóa thông báo này không?');">
                                   <i class="fas fa-trash"></i> Xóa
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php else: ?>
            <p class="no-data">Chưa có thông báo nào được gửi.</p>
            <?php endif; ?>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const sidebarLinks = document.querySelectorAll('.sidebar a');
            const currentNotificationLink = document.querySelector('.sidebar a[href="manage_notifications.php"]');
            sidebarLinks.forEach(link => link.classList.remove('active'));
            if(currentNotificationLink) currentNotificationLink.classList.add('active');

            // Ban đầu ẩn các dropdown chi tiết
            toggleTargetDetails(document.getElementById('role_target').value);
        });

        function toggleTargetDetails(selectedValue) {
            document.getElementById('specific_tenant_details').style.display = (selectedValue === 'specific_tenant') ? 'block' : 'none';
            document.getElementById('specific_building_details').style.display = (selectedValue === 'specific_building') ? 'block' : 'none';

            // Reset giá trị của dropdown bị ẩn để không gửi dữ liệu thừa
            if (selectedValue !== 'specific_tenant') {
                document.getElementById('specific_user_id').value = '';
            }
            if (selectedValue !== 'specific_building') {
                document.getElementById('specific_building_id').value = '';
            }
        }
    </script>
</body>
</html>