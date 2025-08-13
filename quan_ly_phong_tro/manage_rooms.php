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

// Lấy danh sách các tòa nhà để hiển thị trong dropdown
$buildings_list = [];
$sql_buildings = "SELECT id, name FROM buildings ORDER BY name ASC";
$result_buildings = $conn->query($sql_buildings);
if ($result_buildings && $result_buildings->num_rows > 0) {
    while ($row = $result_buildings->fetch_assoc()) {
        $buildings_list[] = $row;
    }
}

// Xử lý Thêm/Sửa Phòng trọ
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $room_id = isset($_POST['room_id']) ? (int)$_POST['room_id'] : null;
    $building_id = (int)$_POST['building_id'];
    $room_number = trim($_POST['room_number']);
    $room_type = trim($_POST['room_type']);
    $area = !empty($_POST['area']) ? (float)$_POST['area'] : null;
    $price = (float)$_POST['price'];
    $status = $_POST['status']; // 'available', 'rented', 'maintenance'
    $description = trim($_POST['description']);

    if (empty($building_id) || empty($room_number) || empty($price) || empty($status)) {
        $error_message = "Vui lòng điền đầy đủ các trường bắt buộc (Tòa nhà, Số phòng, Giá thuê, Trạng thái).";
    } else {
        // Kiểm tra xem số phòng đã tồn tại trong cùng tòa nhà chưa (khi thêm mới, hoặc khi sửa mà đổi số phòng)
        $check_sql = "SELECT id FROM rooms WHERE room_number = ? AND building_id = ? AND (? IS NULL OR id != ?)";
        $stmt_check = $conn->prepare($check_sql);
        $stmt_check->bind_param("siii", $room_number, $building_id, $room_id, $room_id);
        $stmt_check->execute();
        $stmt_check->store_result();

        if ($stmt_check->num_rows > 0) {
            $error_message = "Số phòng này đã tồn tại trong tòa nhà đã chọn.";
        } else {
            if ($room_id) { // Sửa phòng
                $stmt = $conn->prepare("UPDATE rooms SET building_id = ?, room_number = ?, room_type = ?, area = ?, price = ?, status = ?, description = ? WHERE id = ?");
                $stmt->bind_param("issddssi", $building_id, $room_number, $room_type, $area, $price, $status, $description, $room_id);
                if ($stmt->execute()) {
                    $message = "Cập nhật thông tin phòng thành công!";
                } else {
                    $error_message = "Lỗi khi cập nhật phòng: " . $stmt->error;
                }
            } else { // Thêm phòng mới
                $stmt = $conn->prepare("INSERT INTO rooms (building_id, room_number, room_type, area, price, status, description) VALUES (?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("issddss", $building_id, $room_number, $room_type, $area, $price, $status, $description);
                if ($stmt->execute()) {
                    $message = "Thêm phòng mới thành công!";
                } else {
                    $error_message = "Lỗi khi thêm phòng: " . $stmt->error;
                }
            }
            if(isset($stmt)) $stmt->close();
        }
        $stmt_check->close();
    }
}

// Xử lý Xóa Phòng
if (isset($_GET['action']) && $_GET['action'] == 'delete' && isset($_GET['id'])) {
    $delete_id = (int)$_GET['id'];
    // (Thêm) Kiểm tra xem phòng có đang được thuê không trước khi xóa (nếu có bảng Hợp đồng)
    // Ví dụ: SELECT COUNT(*) FROM contracts WHERE room_id = ? AND status = 'active'
    // Nếu có hợp đồng active, không cho xóa hoặc cảnh báo.

    $stmt = $conn->prepare("DELETE FROM rooms WHERE id = ?");
    $stmt->bind_param("i", $delete_id);
    if ($stmt->execute()) {
        $message = "Xóa phòng thành công!";
    } else {
        $error_message = "Lỗi khi xóa phòng: " . $stmt->error;
    }
    $stmt->close();
    header("Location: manage_rooms.php?message=" . urlencode($message) . "&error_message=" . urlencode($error_message));
    exit();
}

// Lấy thông tin phòng để Sửa (nếu có)
$edit_room = null;
if (isset($_GET['action']) && $_GET['action'] == 'edit' && isset($_GET['id'])) {
    $edit_id = (int)$_GET['id'];
    $stmt = $conn->prepare("SELECT * FROM rooms WHERE id = ?");
    $stmt->bind_param("i", $edit_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        $edit_room = $result->fetch_assoc();
    }
    $stmt->close();
}

// Lấy thông báo từ URL
if (isset($_GET['message'])) $message = htmlspecialchars($_GET['message']);
if (isset($_GET['error_message'])) $error_message = htmlspecialchars($_GET['error_message']);

// Lấy danh sách phòng để hiển thị (JOIN với bảng buildings để lấy tên tòa nhà)
$rooms = [];
$filter_building_id = isset($_GET['filter_building_id']) ? (int)$_GET['filter_building_id'] : null;
$filter_status = isset($_GET['filter_status']) ? $_GET['filter_status'] : null;

$sql_select_rooms = "SELECT r.*, b.name as building_name 
                     FROM rooms r
                     JOIN buildings b ON r.building_id = b.id";
$where_clauses = [];
$params = [];
$types = "";

if ($filter_building_id) {
    $where_clauses[] = "r.building_id = ?";
    $params[] = $filter_building_id;
    $types .= "i";
}
if ($filter_status) {
    $where_clauses[] = "r.status = ?";
    $params[] = $filter_status;
    $types .= "s";
}

if (!empty($where_clauses)) {
    $sql_select_rooms .= " WHERE " . implode(" AND ", $where_clauses);
}
$sql_select_rooms .= " ORDER BY b.name ASC, r.room_number ASC";

if (!empty($params)) {
    $stmt_select_rooms = $conn->prepare($sql_select_rooms);
    $stmt_select_rooms->bind_param($types, ...$params);
    $stmt_select_rooms->execute();
    $result_select_rooms = $stmt_select_rooms->get_result();
} else {
    $result_select_rooms = $conn->query($sql_select_rooms);
}


if ($result_select_rooms && $result_select_rooms->num_rows > 0) {
    while ($row = $result_select_rooms->fetch_assoc()) {
        $rooms[] = $row;
    }
}
if(isset($stmt_select_rooms)) $stmt_select_rooms->close();

$conn->close();
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quản Lý Phòng Trọ - Admin Panel</title>
    <link rel="stylesheet" href="css/admin_style.css">
    <style>
        /* CSS cho trang này, nên đưa vào file CSS riêng nếu nhiều */
        .form-container, .table-container, .filter-container {
            background-color: #fff; padding: 20px; margin-bottom: 20px;
            border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        .form-container h3, .table-container h3, .filter-container h3 {
            margin-top: 0; margin-bottom: 15px; color: #2c3e50;
        }
        .form-group, .filter-group { margin-bottom: 15px; }
        .form-group label, .filter-group label {
            display: block; margin-bottom: 5px; font-weight: bold; color: #34495e;
        }
        .form-group input[type="text"],
        .form-group input[type="number"],
        .form-group select,
        .form-group textarea,
        .filter-group select {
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
        th, td { border: 1px solid #ddd; padding: 10px; text-align: left; }
        th { background-color: #f2f2f2; color: #333; }
        tr:nth-child(even) { background-color: #f9f9f9; }
        .status-available { color: green; font-weight: bold; }
        .status-rented { color: red; font-weight: bold; }
        .status-maintenance { color: orange; font-weight: bold; }

        .message, .error-message {
            padding: 10px; margin-bottom: 15px; border-radius: 4px; font-weight: bold;
        }
        .message { background-color: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .error-message { background-color: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .filter-container .filter-group { display: inline-block; margin-right: 15px; min-width: 200px; }
    </style>
</head>
<body>
    <div class="sidebar">
        <h2>Admin Panel</h2>
        <a href="admin_dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
        <a href="manage_buildings.php"><i class="fas fa-building"></i> Quản lý Tòa nhà</a>
        <a href="manage_rooms.php" class="active"><i class="fas fa-door-open"></i> Quản lý Phòng trọ</a>
        <a href="manage_tenants.php"><i class="fas fa-users"></i> Quản lý Khách thuê</a>
        <a href="manage_contracts.php"><i class="fas fa-file-contract"></i> Quản lý Hợp đồng</a>
        <a href="manage_invoices.php"><i class="fas fa-file-invoice-dollar"></i> Quản lý Hóa đơn</a>
        <a href="manage_services.php"><i class="fas fa-concierge-bell"></i> Quản lý Dịch vụ</a>
        <a href="manage_notifications.php"><i class="fas fa-chart-bar"></i> Đăng thông báo</a>
        <a href="manage_requests.php"><i class="fas fa-cog"></i> Yêu cầu sửa chữa</a>
        <a href="logout.php"><i class="fas fa-sign-out-alt"></i> Đăng xuất</a>
    </div>

    <div class="main-content">
        <header>
            <h1>Quản Lý Phòng Trọ</h1>
            <p>Thêm mới, chỉnh sửa hoặc xóa thông tin các phòng trọ.</p>
        </header>

        <?php if ($message): ?>
            <div class="message"><?php echo htmlspecialchars($message); ?></div>
        <?php endif; ?>
        <?php if ($error_message): ?>
            <div class="error-message"><?php echo htmlspecialchars($error_message); ?></div>
        <?php endif; ?>

        <div class="form-container">
            <h3><?php echo $edit_room ? 'Chỉnh Sửa Phòng Trọ' : 'Thêm Phòng Trọ Mới'; ?></h3>
            <form action="manage_rooms.php" method="post">
                <?php if ($edit_room): ?>
                    <input type="hidden" name="room_id" value="<?php echo $edit_room['id']; ?>">
                <?php endif; ?>

                <div class="form-group">
                    <label for="building_id">Tòa Nhà (*):</label>
                    <select id="building_id" name="building_id" required>
                        <option value="">-- Chọn Tòa Nhà --</option>
                        <?php foreach ($buildings_list as $building): ?>
                            <option value="<?php echo $building['id']; ?>" <?php echo ($edit_room && $edit_room['building_id'] == $building['id']) || (!$edit_room && isset($_POST['building_id']) && $_POST['building_id'] == $building['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($building['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="room_number">Số Phòng (*):</label>
                    <input type="text" id="room_number" name="room_number" value="<?php echo htmlspecialchars($edit_room['room_number'] ?? $_POST['room_number'] ?? ''); ?>" required>
                </div>

                <div class="form-group">
                    <label for="room_type">Loại Phòng:</label>
                    <input type="text" id="room_type" name="room_type" value="<?php echo htmlspecialchars($edit_room['room_type'] ?? $_POST['room_type'] ?? ''); ?>" placeholder="Ví dụ: Phòng đơn, Studio...">
                </div>

                <div class="form-group">
                    <label for="area">Diện Tích (m²):</label>
                    <input type="number" id="area" name="area" step="0.01" value="<?php echo htmlspecialchars($edit_room['area'] ?? $_POST['area'] ?? ''); ?>" placeholder="Ví dụ: 25.5">
                </div>

                <div class="form-group">
                    <label for="price">Giá Thuê (VNĐ/tháng) (*):</label>
                    <input type="number" id="price" name="price" step="1000" value="<?php echo htmlspecialchars($edit_room['price'] ?? $_POST['price'] ?? ''); ?>" required>
                </div>

                <div class="form-group">
                    <label for="status">Trạng Thái (*):</label>
                    <select id="status" name="status" required>
                        <option value="available" <?php echo ($edit_room && $edit_room['status'] == 'available') || (!$edit_room && (isset($_POST['status']) && $_POST['status'] == 'available' || !isset($_POST['status']))) ? 'selected' : ''; ?>>Trống</option>
                        <option value="rented" <?php echo ($edit_room && $edit_room['status'] == 'rented') || (!$edit_room && isset($_POST['status']) && $_POST['status'] == 'rented') ? 'selected' : ''; ?>>Đã cho thuê</option>
                        <option value="maintenance" <?php echo ($edit_room && $edit_room['status'] == 'maintenance') || (!$edit_room && isset($_POST['status']) && $_POST['status'] == 'maintenance') ? 'selected' : ''; ?>>Đang sửa chữa</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="description">Mô Tả (tiện nghi, nội thất,...):</label>
                    <textarea id="description" name="description"><?php echo htmlspecialchars($edit_room['description'] ?? $_POST['description'] ?? ''); ?></textarea>
                </div>

                <button type="submit" class="btn btn-primary"><?php echo $edit_room ? 'Lưu Thay Đổi' : 'Thêm Phòng'; ?></button>
                <?php if ($edit_room): ?>
                    <a href="manage_rooms.php" class="btn btn-cancel">Hủy</a>
                <?php endif; ?>
            </form>
        </div>

        <div class="filter-container">
            <h3>Bộ Lọc Danh Sách Phòng</h3>
            <form action="manage_rooms.php" method="get">
                <div class="filter-group">
                    <label for="filter_building_id">Lọc theo Tòa Nhà:</label>
                    <select id="filter_building_id" name="filter_building_id" onchange="this.form.submit()">
                        <option value="">-- Tất cả Tòa Nhà --</option>
                        <?php foreach ($buildings_list as $building): ?>
                            <option value="<?php echo $building['id']; ?>" <?php echo ($filter_building_id == $building['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($building['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-group">
                    <label for="filter_status">Lọc theo Trạng Thái:</label>
                    <select id="filter_status" name="filter_status" onchange="this.form.submit()">
                        <option value="">-- Tất cả Trạng Thái --</option>
                        <option value="available" <?php echo ($filter_status == 'available') ? 'selected' : ''; ?>>Trống</option>
                        <option value="rented" <?php echo ($filter_status == 'rented') ? 'selected' : ''; ?>>Đã cho thuê</option>
                        <option value="maintenance" <?php echo ($filter_status == 'maintenance') ? 'selected' : ''; ?>>Đang sửa chữa</option>
                    </select>
                </div>
                 <noscript><button type="submit" class="btn btn-info">Lọc</button></noscript>
                 <a href="manage_rooms.php" class="btn btn-cancel">Xóa bộ lọc</a>
            </form>
        </div>


        <div class="table-container">
            <h3>Danh Sách Phòng Trọ</h3>
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Tòa Nhà</th>
                        <th>Số Phòng</th>
                        <th>Loại Phòng</th>
                        <th>Diện Tích (m²)</th>
                        <th>Giá Thuê</th>
                        <th>Trạng Thái</th>
                        <th>Hành Động</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($rooms) > 0): ?>
                        <?php foreach ($rooms as $room): ?>
                            <tr>
                                <td><?php echo $room['id']; ?></td>
                                <td><?php echo htmlspecialchars($room['building_name']); ?></td>
                                <td><?php echo htmlspecialchars($room['room_number']); ?></td>
                                <td><?php echo htmlspecialchars($room['room_type'] ?: 'N/A'); ?></td>
                                <td><?php echo $room['area'] ? htmlspecialchars(number_format($room['area'], 1)) : 'N/A'; ?></td>
                                <td><?php echo htmlspecialchars(number_format($room['price'], 0, ',', '.')); ?> VNĐ</td>
                                <td class="status-<?php echo htmlspecialchars($room['status']); ?>">
                                    <?php
                                    switch ($room['status']) {
                                        case 'available': echo 'Trống'; break;
                                        case 'rented': echo 'Đã cho thuê'; break;
                                        case 'maintenance': echo 'Đang sửa chữa'; break;
                                        default: echo htmlspecialchars($room['status']);
                                    }
                                    ?>
                                </td>
                                <td>
                                    <a href="manage_rooms.php?action=edit&id=<?php echo $room['id']; ?>" class="btn btn-edit">Sửa</a>
                                    <a href="manage_rooms.php?action=delete&id=<?php echo $room['id']; ?>" class="btn btn-delete" onclick="return confirm('Bạn có chắc chắn muốn xóa phòng này không?');">Xóa</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="8" style="text-align: center;">Không tìm thấy phòng nào phù hợp với bộ lọc hoặc chưa có phòng nào.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <script>
        // JS cụ thể cho trang này (nếu cần, hoặc đưa vào admin_script.js)
        document.addEventListener('DOMContentLoaded', function() {
            const sidebarLinks = document.querySelectorAll('.sidebar a');
            const currentRoomLink = document.querySelector('.sidebar a[href="manage_rooms.php"]');
            sidebarLinks.forEach(link => link.classList.remove('active'));
            if(currentRoomLink) currentRoomLink.classList.add('active');
        });
    </script>
</body>
</html>