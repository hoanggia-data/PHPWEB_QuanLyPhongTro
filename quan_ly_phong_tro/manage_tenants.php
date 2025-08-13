<?php
session_start();
require 'db_connect.php'; // Kết nối CSDL

// Kiểm tra đăng nhập và vai trò admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

$admin_username = $_SESSION['username'];
$message = '';
$error_message = '';

// --- PHẦN XỬ LÝ THÊM/SỬA/XÓA KHÁCH THUÊ (USER) GIỮ NGUYÊN NHƯ PHIÊN BẢN TRƯỚC ĐÃ SỬA LỖI ARGUMENTCOUNERROR ---
// Xử lý Thêm/Sửa Khách Thuê (User với role 'tenant')
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // ... (Toàn bộ code xử lý POST từ phiên bản đã sửa lỗi ArgumentCountError trước đó) ...
    // ... (Đảm bảo logic thêm/sửa user hoạt động chính xác) ...
    $user_tenant_id = isset($_POST['user_tenant_id']) ? (int)$_POST['user_tenant_id'] : null;
    $username = trim($_POST['username']);
    $email = trim($_POST['email']);
    $password_input = $_POST['password'] ?? null;
    $full_name = trim($_POST['full_name']);
    $phone_number = trim($_POST['phone_number']);
    $id_card_number = trim($_POST['id_card_number']);
    $address = trim($_POST['address']);
    $date_of_birth = !empty($_POST['date_of_birth']) ? $_POST['date_of_birth'] : null;
    $occupation = trim($_POST['occupation']);
    $emergency_contact_name = trim($_POST['emergency_contact_name']);
    $emergency_contact_phone = trim($_POST['emergency_contact_phone']);
    $notes = trim($_POST['notes']);

    if (empty($full_name)) {
        $error_message = "Họ và tên khách thuê không được để trống.";
    } elseif (!$user_tenant_id && (empty($username) || empty($email))) {
        $error_message = "Tên đăng nhập và email là bắt buộc khi tạo khách thuê mới.";
    } elseif (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error_message = "Địa chỉ email không hợp lệ.";
    } else {
        $is_duplicate = false;
        // Kiểm tra trùng lặp username (chỉ khi thêm mới)
        if (!$user_tenant_id) {
            $stmt_check_username = $conn->prepare("SELECT id FROM users WHERE username = ?");
            $stmt_check_username->bind_param("s", $username);
            $stmt_check_username->execute();
            $stmt_check_username->store_result();
            if ($stmt_check_username->num_rows > 0) {
                $error_message = "Tên đăng nhập này đã tồn tại.";
                $is_duplicate = true;
            }
            $stmt_check_username->close();
        }

        // Kiểm tra trùng lặp email
        if (!$is_duplicate) {
            $stmt_check_email = $conn->prepare("SELECT id FROM users WHERE email = ? AND (? IS NULL OR id != ?)");
            $stmt_check_email->bind_param("sii", $email, $user_tenant_id, $user_tenant_id);
            $stmt_check_email->execute();
            $stmt_check_email->store_result();
            if ($stmt_check_email->num_rows > 0) {
                $error_message = "Email này đã được sử dụng.";
                $is_duplicate = true;
            }
            $stmt_check_email->close();
        }

        // (Tùy chọn) Thêm kiểm tra trùng lặp cho phone_number, id_card_number nếu chúng là UNIQUE
        // ...

        if (!$is_duplicate) {
            $role = 'tenant';
            if ($user_tenant_id) { // Sửa thông tin
                $update_fields = [
                    "full_name = ?", "phone_number = ?", "email = ?", "id_card_number = ?",
                    "address = ?", "date_of_birth = ?", "occupation = ?",
                    "emergency_contact_name = ?", "emergency_contact_phone = ?", "notes = ?"
                ];
                $types_update = "ssssssssss";
                $params_update = [
                    $full_name, $phone_number, $email, $id_card_number, $address,
                    $date_of_birth, $occupation, $emergency_contact_name,
                    $emergency_contact_phone, $notes
                ];

                if (!empty($password_input)) {
                    $hashed_password = password_hash($password_input, PASSWORD_DEFAULT);
                    $update_fields[] = "password = ?";
                    $types_update .= "s";
                    $params_update[] = $hashed_password;
                }

                $params_update[] = $user_tenant_id;
                $types_update .= "i";

                $sql_update = "UPDATE users SET " . implode(", ", $update_fields) . " WHERE id = ? AND role = 'tenant'";
                $stmt = $conn->prepare($sql_update);

                if ($stmt) {
                    $stmt->bind_param($types_update, ...$params_update);
                    if ($stmt->execute()) {
                        $message = "Cập nhật thông tin khách thuê thành công!";
                    } else {
                        $error_message = "Lỗi khi cập nhật khách thuê: " . $stmt->error;
                    }
                } else {
                    $error_message = "Lỗi khi chuẩn bị câu lệnh cập nhật: " . $conn->error;
                }

            } else { // Thêm khách thuê mới
                if (empty($password_input)) {
                    $error_message = "Mật khẩu là bắt buộc khi tạo khách thuê mới.";
                }
                if (empty($error_message)) {
                    $hashed_password = password_hash($password_input, PASSWORD_DEFAULT);
                    $stmt = $conn->prepare("INSERT INTO users (username, email, password, role, full_name, phone_number, id_card_number, address, date_of_birth, occupation, emergency_contact_name, emergency_contact_phone, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    if ($stmt) {
                        $stmt->bind_param("sssssssssssss", $username, $email, $hashed_password, $role, $full_name, $phone_number, $id_card_number, $address, $date_of_birth, $occupation, $emergency_contact_name, $emergency_contact_phone, $notes);
                        if ($stmt->execute()) {
                            $message = "Thêm khách thuê mới thành công!";
                        } else {
                            $error_message = "Lỗi khi thêm khách thuê: " . $stmt->error;
                        }
                    } else {
                        $error_message = "Lỗi khi chuẩn bị câu lệnh thêm mới: " . $conn->error;
                    }
                }
            }
            if (isset($stmt)) $stmt->close();
        }
    }
}

// Xử lý Xóa Khách Thuê
if (isset($_GET['action']) && $_GET['action'] == 'delete' && isset($_GET['id'])) {
    $delete_id = (int)$_GET['id'];

    // Kiểm tra xem khách thuê có hợp đồng active không
    $stmt_check_contract = $conn->prepare("SELECT COUNT(*) as active_contracts FROM contracts WHERE tenant_user_id = ? AND status = 'active'");
    $stmt_check_contract->bind_param("i", $delete_id);
    $stmt_check_contract->execute();
    $result_check_contract = $stmt_check_contract->get_result();
    $row_check_contract = $result_check_contract->fetch_assoc();
    $stmt_check_contract->close();

    if ($row_check_contract['active_contracts'] > 0) {
        $error_message = "Không thể xóa khách thuê này vì họ đang có hợp đồng thuê nhà còn hiệu lực. Vui lòng chấm dứt hợp đồng trước.";
    } else {
        $stmt = $conn->prepare("DELETE FROM users WHERE id = ? AND role = 'tenant'");
        $stmt->bind_param("i", $delete_id);
        if ($stmt->execute()) {
            if ($stmt->affected_rows > 0) {
                $message = "Xóa khách thuê thành công!";
            } else {
                $error_message = "Không tìm thấy khách thuê để xóa hoặc người dùng không phải là khách thuê.";
            }
        } else {
            $error_message = "Lỗi khi xóa khách thuê: " . $stmt->error;
        }
        $stmt->close();
    }
    header("Location: manage_tenants.php?message=" . urlencode($message) . "&error_message=" . urlencode($error_message));
    exit();
}
// --- KẾT THÚC PHẦN XỬ LÝ THÊM/SỬA/XÓA ---


// Lấy thông tin khách thuê (user) để Sửa (nếu có)
$edit_tenant_user = null;
if (isset($_GET['action']) && $_GET['action'] == 'edit' && isset($_GET['id'])) {
    $edit_id = (int)$_GET['id'];
    $stmt = $conn->prepare("SELECT * FROM users WHERE id = ? AND role = 'tenant'");
    $stmt->bind_param("i", $edit_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        $edit_tenant_user = $result->fetch_assoc();
    } else {
        $error_message = "Không tìm thấy thông tin khách thuê để chỉnh sửa.";
    }
    $stmt->close();
}

// Lấy thông báo từ URL
if (isset($_GET['message'])) $message = htmlspecialchars($_GET['message']);
if (isset($_GET['error_message'])) $error_message = htmlspecialchars($_GET['error_message']);

// Lấy danh sách khách thuê (users với role 'tenant') để hiển thị
$tenants_users_data = []; // Đổi tên biến để tránh nhầm lẫn
$search_term = isset($_GET['search']) ? trim($_GET['search']) : '';

// Câu lệnh SQL chính để lấy thông tin user
$sql_select_tenants = "SELECT u.id, u.username, u.email, u.full_name, u.phone_number, u.id_card_number
                       FROM users u
                       WHERE u.role = 'tenant'";

$params_select = [];
$types_select = "";

if (!empty($search_term)) {
    $sql_select_tenants .= " AND (u.full_name LIKE ? OR u.username LIKE ? OR u.phone_number LIKE ? OR u.email LIKE ? OR u.id_card_number LIKE ?)";
    $like_search_term = "%" . $search_term . "%";
    for ($i = 0; $i < 5; $i++) {
        $params_select[] = $like_search_term;
        $types_select .= "s";
    }
}
$sql_select_tenants .= " ORDER BY u.created_at DESC";

// Chuẩn bị và thực thi truy vấn chính
if (!empty($params_select)) {
    $stmt_main_select = $conn->prepare($sql_select_tenants);
    $stmt_main_select->bind_param($types_select, ...$params_select);
    $stmt_main_select->execute();
    $result_main_select = $stmt_main_select->get_result();
} else {
    $result_main_select = $conn->query($sql_select_tenants);
}

// Lấy thông tin hợp đồng cho từng khách thuê
if ($result_main_select && $result_main_select->num_rows > 0) {
    while ($tenant_user = $result_main_select->fetch_assoc()) {
        // Lấy thông tin phòng và tòa nhà đang thuê (hợp đồng active)
        $stmt_contract_info = $conn->prepare(
            "SELECT r.room_number, b.name as building_name
             FROM contracts c
             JOIN rooms r ON c.room_id = r.id
             JOIN buildings b ON r.building_id = b.id
             WHERE c.tenant_user_id = ? AND c.status = 'active'
             ORDER BY c.start_date DESC
             LIMIT 1" // Lấy hợp đồng active gần nhất (nếu có nhiều)
        );
        $stmt_contract_info->bind_param("i", $tenant_user['id']);
        $stmt_contract_info->execute();
        $result_contract_info = $stmt_contract_info->get_result();
        $contract_info = $result_contract_info->fetch_assoc(); // Sẽ là null nếu không có hợp đồng active

        $tenant_user['current_room_number'] = $contract_info['room_number'] ?? null;
        $tenant_user['current_building_name'] = $contract_info['building_name'] ?? null;

        $tenants_users_data[] = $tenant_user;
        $stmt_contract_info->close();
    }
}
if(isset($stmt_main_select)) $stmt_main_select->close();

$conn->close();
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quản Lý Khách Thuê - Admin Panel</title>
    <link rel="stylesheet" href="css/admin_style.css">
    <style>
        /* CSS tương tự như phiên bản trước, bạn có thể copy từ đó */
        /* ... (giữ lại CSS đã có) ... */
        .form-container, .table-container, .search-container {
            background-color: #fff; padding: 20px; margin-bottom: 20px;
            border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        .form-container h3, .table-container h3, .search-container h3 {
            margin-top: 0; margin-bottom: 15px; color: #2c3e50;
        }
        .form-group { margin-bottom: 15px; }
        .form-group label {
            display: block; margin-bottom: 5px; font-weight: bold; color: #34495e;
        }
        .form-group input[type="text"],
        .form-group input[type="email"],
        .form-group input[type="tel"],
        .form-group input[type="password"],
        .form-group input[type="date"],
        .form-group textarea {
            width: 100%; padding: 10px; border: 1px solid #ddd;
            border-radius: 4px; box-sizing: border-box;
        }
        .form-group textarea { min-height: 80px; resize: vertical; }
        .btn {
            padding: 10px 15px; border: none; border-radius: 4px; cursor: pointer;
            font-size: 1em; text-decoration: none; display: inline-block;
            margin-right: 5px; transition: background-color 0.3s ease;
        }
        .btn-primary { background-color: #3498db; color: white; }
        .btn-primary:hover { background-color: #2980b9; }
        .btn-info { background-color: #5bc0de; color: white; }
        .btn-info:hover { background-color: #31b0d5; }
        .btn-edit { background-color: #f39c12; color: white; }
        .btn-edit:hover { background-color: #e67e22; }
        .btn-delete { background-color: #e74c3c; color: white; }
        .btn-delete:hover { background-color: #c0392b; }
        .btn-cancel { background-color: #95a5a6; color: white; }
        .btn-cancel:hover { background-color: #7f8c8d; }

        table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        th, td { border: 1px solid #ddd; padding: 10px; text-align: left; word-break: break-word; }
        th { background-color: #f2f2f2; color: #333; }
        tr:nth-child(even) { background-color: #f9f9f9; }

        .message, .error-message {
            padding: 10px; margin-bottom: 15px; border-radius: 4px; font-weight: bold;
        }
        .message { background-color: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .error-message { background-color: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .search-container input[type="search"] { width: calc(100% - 100px); padding: 10px; border: 1px solid #ddd; border-radius: 4px 0 0 4px;}
        .search-container button { padding: 10px 15px; border-radius: 0 4px 4px 0; margin-left: -5px; }
        .form-section-title { font-size: 1.1em; font-weight: bold; margin-top: 20px; margin-bottom: 10px; color: #34495e; border-bottom: 1px solid #eee; padding-bottom: 5px;}
        .current-room-info { font-size: 0.9em; color: #555; }
    </style>
</head>
<body>
    <div class="sidebar">
        <!-- Sidebar content -->
        <h2>Admin Panel</h2>
        <a href="admin_dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
        <a href="manage_buildings.php"><i class="fas fa-building"></i> Quản lý Tòa nhà</a>
        <a href="manage_rooms.php"><i class="fas fa-door-open"></i> Quản lý Phòng trọ</a>
        <a href="manage_tenants.php" class="active"><i class="fas fa-users"></i> Quản lý Khách thuê</a>
        <a href="manage_contracts.php"><i class="fas fa-file-contract"></i> Quản lý Hợp đồng</a>
        <a href="manage_invoices.php"><i class="fas fa-file-invoice-dollar"></i> Quản lý Hóa đơn</a>
        <a href="manage_services.php"><i class="fas fa-concierge-bell"></i> Quản lý Dịch vụ</a>
        <a href="manage_notifications.php"><i class="fas fa-chart-bar"></i> Đăng thông báo</a>
        <a href="manage_requests.php"><i class="fas fa-cog"></i> Yêu cầu sửa chữa</a>
        <a href="logout.php"><i class="fas fa-sign-out-alt"></i> Đăng xuất</a>
    </div>

    <div class="main-content">
        <header>
            <h1>Quản Lý Khách Thuê</h1>
            <p>Thêm mới, chỉnh sửa hoặc xóa thông tin khách thuê và xem phòng họ đang thuê.</p>
        </header>

        <?php if ($message): ?>
            <div class="message"><?php echo htmlspecialchars($message); ?></div>
        <?php endif; ?>
        <?php if ($error_message): ?>
            <div class="error-message"><?php echo htmlspecialchars($error_message); ?></div>
        <?php endif; ?>

        <div class="form-container">
            <!-- Form thêm/sửa giữ nguyên như phiên bản trước (đã sửa lỗi ArgumentCountError) -->
             <h3><?php echo $edit_tenant_user ? 'Chỉnh Sửa Thông Tin Khách Thuê' : 'Thêm Khách Thuê Mới'; ?></h3>
            <form action="manage_tenants.php" method="post">
                <?php if ($edit_tenant_user): ?>
                    <input type="hidden" name="user_tenant_id" value="<?php echo $edit_tenant_user['id']; ?>">
                <?php endif; ?>

                <div class="form-section-title">Thông Tin Tài Khoản</div>
                <div class="form-group">
                    <label for="username">Tên đăng nhập <?php echo !$edit_tenant_user ? '(*)' : ''; ?>:</label>
                    <input type="text" id="username" name="username" value="<?php echo htmlspecialchars($edit_tenant_user['username'] ?? $_POST['username'] ?? ''); ?>" <?php echo $edit_tenant_user ? 'readonly' : 'required'; ?>>
                     <?php if ($edit_tenant_user): ?><small>Không thể thay đổi tên đăng nhập.</small><?php endif; ?>
                </div>
                <div class="form-group">
                    <label for="email">Email <?php echo !$edit_tenant_user ? '(*)' : ''; ?>:</label>
                    <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($edit_tenant_user['email'] ?? $_POST['email'] ?? ''); ?>" <?php echo !$edit_tenant_user ? 'required' : ($edit_tenant_user ? '' : 'required'); ?>>
                </div>
                <div class="form-group">
                    <label for="password">Mật khẩu <?php echo !$edit_tenant_user ? '(*)' : '(Để trống nếu không muốn thay đổi)'; ?>:</label>
                    <input type="password" id="password" name="password" <?php echo !$edit_tenant_user ? 'required' : ''; ?>>
                </div>

                <div class="form-section-title">Thông Tin Cá Nhân Khách Thuê</div>
                <div class="form-group">
                    <label for="full_name">Họ và Tên (*):</label>
                    <input type="text" id="full_name" name="full_name" value="<?php echo htmlspecialchars($edit_tenant_user['full_name'] ?? $_POST['full_name'] ?? ''); ?>" required>
                </div>
                <div class="form-group">
                    <label for="phone_number">Số Điện Thoại:</label>
                    <input type="tel" id="phone_number" name="phone_number" value="<?php echo htmlspecialchars($edit_tenant_user['phone_number'] ?? $_POST['phone_number'] ?? ''); ?>">
                </div>
                <div class="form-group">
                    <label for="id_card_number">Số CMND/CCCD:</label>
                    <input type="text" id="id_card_number" name="id_card_number" value="<?php echo htmlspecialchars($edit_tenant_user['id_card_number'] ?? $_POST['id_card_number'] ?? ''); ?>">
                </div>
                <div class="form-group">
                    <label for="address">Địa chỉ thường trú:</label>
                    <textarea id="address" name="address"><?php echo htmlspecialchars($edit_tenant_user['address'] ?? $_POST['address'] ?? ''); ?></textarea>
                </div>
                <div class="form-group">
                    <label for="date_of_birth">Ngày Sinh:</label>
                    <input type="date" id="date_of_birth" name="date_of_birth" value="<?php echo htmlspecialchars($edit_tenant_user['date_of_birth'] ?? $_POST['date_of_birth'] ?? ''); ?>">
                </div>
                <div class="form-group">
                    <label for="occupation">Nghề Nghiệp:</label>
                    <input type="text" id="occupation" name="occupation" value="<?php echo htmlspecialchars($edit_tenant_user['occupation'] ?? $_POST['occupation'] ?? ''); ?>">
                </div>
                <div class="form-group">
                    <label for="emergency_contact_name">Người liên hệ khẩn cấp:</label>
                    <input type="text" id="emergency_contact_name" name="emergency_contact_name" value="<?php echo htmlspecialchars($edit_tenant_user['emergency_contact_name'] ?? $_POST['emergency_contact_name'] ?? ''); ?>">
                </div>
                <div class="form-group">
                    <label for="emergency_contact_phone">SĐT người liên hệ khẩn cấp:</label>
                    <input type="tel" id="emergency_contact_phone" name="emergency_contact_phone" value="<?php echo htmlspecialchars($edit_tenant_user['emergency_contact_phone'] ?? $_POST['emergency_contact_phone'] ?? ''); ?>">
                </div>
                <div class="form-group">
                    <label for="notes">Ghi Chú:</label>
                    <textarea id="notes" name="notes"><?php echo htmlspecialchars($edit_tenant_user['notes'] ?? $_POST['notes'] ?? ''); ?></textarea>
                </div>

                <button type="submit" class="btn btn-primary"><?php echo $edit_tenant_user ? 'Lưu Thay Đổi' : 'Thêm Khách Thuê'; ?></button>
                <?php if ($edit_tenant_user): ?>
                    <a href="manage_tenants.php" class="btn btn-cancel">Hủy</a>
                <?php endif; ?>
            </form>
        </div>

        <div class="search-container">
             <!-- Form tìm kiếm giữ nguyên -->
            <h3>Tìm Kiếm Khách Thuê</h3>
            <form action="manage_tenants.php" method="get">
                <input type="search" name="search" placeholder="Nhập tên, SĐT, email hoặc CMND..." value="<?php echo htmlspecialchars($search_term); ?>">
                <button type="submit" class="btn btn-info">Tìm</button>
                <a href="manage_tenants.php" class="btn btn-cancel" style="vertical-align: top;">Xóa tìm kiếm</a>
            </form>
        </div>

        <div class="table-container">
            <h3>Danh Sách Khách Thuê</h3>
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Tên Đăng Nhập</th>
                        <th>Email</th>
                        <th>Họ Tên</th>
                        <th>SĐT</th>
                        <th>Phòng đang thuê</th> <!-- Cột mới -->
                        <th>Hành Động</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($tenants_users_data) > 0): ?>
                        <?php foreach ($tenants_users_data as $tenant_data): ?>
                            <tr>
                                <td><?php echo $tenant_data['id']; ?></td>
                                <td><?php echo htmlspecialchars($tenant_data['username']); ?></td>
                                <td><?php echo htmlspecialchars($tenant_data['email']); ?></td>
                                <td><?php echo htmlspecialchars($tenant_data['full_name'] ?: 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($tenant_data['phone_number'] ?: 'N/A'); ?></td>
                                <td class="current-room-info">
                                    <?php if ($tenant_data['current_room_number']): ?>
                                        <?php echo htmlspecialchars($tenant_data['current_room_number']); ?>
                                        (<?php echo htmlspecialchars($tenant_data['current_building_name']); ?>)
                                    <?php else: ?>
                                        Chưa có thông tin
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a href="manage_tenants.php?action=edit&id=<?php echo $tenant_data['id']; ?>" class="btn btn-edit">Sửa TT</a>
                                    <a href="manage_contracts.php?tenant_id=<?php echo $tenant_data['id']; ?>" class="btn btn-info">Xem HĐ</a> <!-- Link tới quản lý hợp đồng của khách này -->
                                    <a href="manage_tenants.php?action=delete&id=<?php echo $tenant_data['id']; ?>" class="btn btn-delete" onclick="return confirm('Bạn có chắc chắn muốn xóa khách thuê này không?');">Xóa</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" style="text-align: center;">
                                <?php echo !empty($search_term) ? 'Không tìm thấy khách thuê nào phù hợp.' : 'Chưa có khách thuê nào.'; ?>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const sidebarLinks = document.querySelectorAll('.sidebar a');
            const currentTenantLink = document.querySelector('.sidebar a[href="manage_tenants.php"]');
            sidebarLinks.forEach(link => link.classList.remove('active'));
            if(currentTenantLink) currentTenantLink.classList.add('active');
        });
    </script>
</body>
</html>