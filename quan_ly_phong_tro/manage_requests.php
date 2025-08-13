<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
require 'db_connect.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

$admin_username = $_SESSION['username'];
$message = '';
$error_message = '';

// --- DỮ LIỆU CHO BỘ LỌC (Tùy chọn) ---
$filter_tenants_list = [];
// ... (Code lấy $filter_tenants_list như các trang admin khác nếu cần) ...
$sql_f_tenants = "SELECT id, full_name FROM users WHERE role = 'tenant' ORDER BY full_name ASC";
$res_f_tenants = $conn->query($sql_f_tenants);
if ($res_f_tenants && $res_f_tenants->num_rows > 0) {
    while ($r = $res_f_tenants->fetch_assoc()) $filter_tenants_list[] = $r;
}

$filter_buildings_list = [];
// ... (Code lấy $filter_buildings_list) ...
$sql_f_buildings = "SELECT id, name FROM buildings ORDER BY name ASC";
$res_f_buildings = $conn->query($sql_f_buildings);
if ($res_f_buildings && $res_f_buildings->num_rows > 0) {
    while ($b = $res_f_buildings->fetch_assoc()) $filter_buildings_list[] = $b;
}


// --- XỬ LÝ CẬP NHẬT TRẠNG THÁI VÀ GHI CHÚ CỦA ADMIN ---
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action_type']) && $_POST['action_type'] == 'update_request_status') {
    $request_id_to_update = (int)$_POST['request_id'];
    $new_status = $_POST['new_status'];
    $admin_notes_update = trim($_POST['admin_notes']);

    // Validate new_status (đảm bảo nó là một trong các giá trị ENUM hợp lệ)
    $valid_statuses = ['pending', 'processing', 'completed', 'cancelled', 'rejected'];
    if (!in_array($new_status, $valid_statuses)) {
        $error_message = "Trạng thái cập nhật không hợp lệ.";
    } else {
        $stmt_update = $conn->prepare("UPDATE maintenance_requests SET status = ?, admin_notes = ? WHERE id = ?");
        if (!$stmt_update) {
            $error_message = "Lỗi chuẩn bị cập nhật yêu cầu: " . $conn->error;
        } else {
            $stmt_update->bind_param("ssi", $new_status, $admin_notes_update, $request_id_to_update);
            if ($stmt_update->execute()) {
                $_SESSION['message_redirect'] = "Cập nhật trạng thái cho yêu cầu #" . $request_id_to_update . " thành công!";
                // (Tùy chọn) Gửi thông báo cho khách thuê về việc cập nhật này
            } else {
                $_SESSION['error_message_redirect'] = "Lỗi khi cập nhật yêu cầu: " . $stmt_update->error;
            }
            $stmt_update->close();
            header("Location: manage_requests.php"); // Tải lại trang để thấy thay đổi
            exit();
        }
    }
}

// --- LẤY THÔNG TIN YÊU CẦU ĐỂ CHỈNH SỬA (HIỂN THỊ TRONG MODAL HOẶC FORM RIÊNG) ---
$request_to_edit = null;
if (isset($_GET['action']) && $_GET['action'] == 'edit_request' && isset($_GET['id'])) {
    $edit_req_id = (int)$_GET['id'];
    $stmt_edit_req = $conn->prepare("SELECT mr.*, u.full_name as tenant_name, r.room_number, b.name as building_name
                                     FROM maintenance_requests mr
                                     JOIN users u ON mr.tenant_user_id = u.id
                                     JOIN rooms r ON mr.room_id = r.id
                                     JOIN buildings b ON r.building_id = b.id
                                     WHERE mr.id = ?");
    if ($stmt_edit_req) {
        $stmt_edit_req->bind_param("i", $edit_req_id);
        $stmt_edit_req->execute();
        $result_edit_req = $stmt_edit_req->get_result();
        if ($result_edit_req->num_rows > 0) {
            $request_to_edit = $result_edit_req->fetch_assoc();
        } else {
            $error_message = "Không tìm thấy yêu cầu để chỉnh sửa.";
        }
        $stmt_edit_req->close();
    } else {
        $error_message = "Lỗi chuẩn bị lấy thông tin yêu cầu: " . $conn->error;
    }
}


// Lấy thông báo từ session/URL
if (isset($_SESSION['message_redirect'])) {
    $message = htmlspecialchars($_SESSION['message_redirect']);
    unset($_SESSION['message_redirect']);
}
if (isset($_SESSION['error_message_redirect'])) {
    $error_message = ($error_message ? $error_message . "<br>" : "") . htmlspecialchars($_SESSION['error_message_redirect']);
    unset($_SESSION['error_message_redirect']);
}

// --- LẤY DANH SÁCH TẤT CẢ YÊU CẦU SỬA CHỮA ---
$all_requests = [];
$filter_request_status = isset($_GET['filter_request_status']) ? $_GET['filter_request_status'] : '';
$filter_request_tenant_id = isset($_GET['filter_request_tenant_id']) ? (int)$_GET['filter_request_tenant_id'] : null;
$filter_request_building_id = isset($_GET['filter_request_building_id']) ? (int)$_GET['filter_request_building_id'] : null;


$sql_all_requests = "SELECT mr.*, u.full_name as tenant_name, r.room_number, b.name as building_name
                     FROM maintenance_requests mr
                     JOIN users u ON mr.tenant_user_id = u.id
                     JOIN rooms r ON mr.room_id = r.id
                     JOIN buildings b ON r.building_id = b.id";

$where_clauses_req = [];
$params_select_req = [];
$types_select_req = "";

if (!empty($filter_request_status)) {
    $where_clauses_req[] = "mr.status = ?";
    $params_select_req[] = $filter_request_status;
    $types_select_req .= "s";
}
if ($filter_request_tenant_id) {
    $where_clauses_req[] = "mr.tenant_user_id = ?";
    $params_select_req[] = $filter_request_tenant_id;
    $types_select_req .= "i";
}
if ($filter_request_building_id) {
    $where_clauses_req[] = "r.building_id = ?"; // Lọc theo building_id của phòng
    $params_select_req[] = $filter_request_building_id;
    $types_select_req .= "i";
}


if (!empty($where_clauses_req)) {
    $sql_all_requests .= " WHERE " . implode(" AND ", $where_clauses_req);
}
$sql_all_requests .= " ORDER BY CASE mr.status
                                WHEN 'pending' THEN 0
                                WHEN 'processing' THEN 1
                                WHEN 'high' THEN 2 -- Nếu có priority
                                ELSE 3
                             END, mr.requested_at DESC";


$stmt_all_requests = $conn->prepare($sql_all_requests);
if ($stmt_all_requests) {
    if (!empty($params_select_req)) {
        $stmt_all_requests->bind_param($types_select_req, ...$params_select_req);
    }
    if ($stmt_all_requests->execute()) {
        $result_all_requests = $stmt_all_requests->get_result();
        while ($req = $result_all_requests->fetch_assoc()) {
            $all_requests[] = $req;
        }
    } else {
         $error_message .= " Lỗi khi lấy danh sách yêu cầu: " . $stmt_all_requests->error;
    }
    $stmt_all_requests->close();
} else {
    $error_message .= " Lỗi chuẩn bị lấy danh sách yêu cầu: " . $conn->error;
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quản Lý Yêu Cầu Sửa Chữa - Admin Panel</title>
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

        .filter-container, .table-container, .edit-request-form-container {
            background-color: #fff; padding: 20px; margin-bottom: 20px;
            border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        .filter-container h3, .table-container h3, .edit-request-form-container h3 { margin-top: 0; margin-bottom: 15px; color: #2c3e50; }
        .filter-group { display: inline-block; margin-right: 15px; min-width: 200px; vertical-align: top; margin-bottom:10px;}
        .filter-group label { display: block; margin-bottom: 5px; font-weight: bold; color: #34495e; font-size: 0.9em;}
        .filter-group select, .filter-group input[type="date"] { width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px; box-sizing: border-box; }

        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; margin-bottom: 5px; font-weight: bold; color: #34495e; }
        .form-group select, .form-group textarea { width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 4px; box-sizing: border-box; }
        .form-group textarea { min-height: 100px; resize: vertical; }

        .btn { padding: 8px 12px; border: none; border-radius: 4px; cursor: pointer; font-size: 0.95em; text-decoration: none; display: inline-block; margin-right: 5px; margin-bottom:5px; transition: background-color 0.3s ease; }
        .btn-sm { padding: 5px 10px; font-size: 0.85em; }
        .btn-primary { background-color: #3498db; color: white; } .btn-primary:hover { background-color: #2980b9; }
        .btn-info { background-color: #5bc0de; color: white; } .btn-info:hover { background-color: #31b0d5; }
        .btn-warning { background-color: #f39c12; color: white; } .btn-warning:hover { background-color: #e67e22; }
        .btn-danger { background-color: #e74c3c; color: white; } .btn-danger:hover { background-color: #c0392b; }
        .btn-cancel { background-color: #95a5a6; color: white; } .btn-cancel:hover { background-color: #7f8c8d; }

        table { width: 100%; border-collapse: collapse; margin-top: 20px; font-size: 0.9em;}
        th, td { border: 1px solid #ddd; padding: 10px; text-align: left; word-break: break-word;}
        th { background-color: #f2f2f2; color: #333; }
        tr:nth-child(even) { background-color: #f9f9f9; }

        .status-label { padding: 3px 8px; border-radius: 12px; font-size: 0.8em; color: white; font-weight: bold; text-align:center; display:inline-block;}
        .status-pending { background-color: #f39c12; }      /* Orange */
        .status-processing { background-color: #3498db; }   /* Blue */
        .status-completed { background-color: #2ecc71; }    /* Green */
        .status-cancelled { background-color: #bdc3c7; }    /* Gray */
        .status-rejected { background-color: #e74c3c; }     /* Red */

        .priority-low { color: #27ae60; }
        .priority-medium { color: #f39c12; }
        .priority-high { color: #c0392b; font-weight: bold; }

        .message.success { background-color: #d4edda; color: #155724; padding: 12px; margin-bottom: 20px; border-radius: 5px; border: 1px solid #c3e6cb;}
        .message.error { background-color: #f8d7da; color: #721c24; padding: 12px; margin-bottom: 20px; border-radius: 5px; border: 1px solid #f5c6cb;}
        .request-image-thumb { max-width: 100px; max-height: 70px; object-fit: cover; border-radius: 4px; cursor: pointer; }
        .no-data { color: #7f8c8d; font-style: italic; text-align: center; padding: 20px; }

        /* Modal for image preview */
        .image-modal { display: none; position: fixed; z-index: 1001; padding-top: 50px; left: 0; top: 0; width: 100%; height: 100%; overflow: auto; background-color: rgba(0,0,0,0.8); }
        .image-modal-content { margin: auto; display: block; width: 80%; max-width: 700px; }
        .image-modal-close { position: absolute; top: 15px; right: 35px; color: #f1f1f1; font-size: 40px; font-weight: bold; transition: 0.3s; }
        .image-modal-close:hover, .image-modal-close:focus { color: #bbb; text-decoration: none; cursor: pointer; }
    </style>
</head>
<body class="page-manage page-manage-requests"> <!-- Class định danh -->
    <div class="sidebar">
        <h2>Admin Panel</h2>
        <a href="admin_dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
        <a href="manage_buildings.php"><i class="fas fa-building"></i> Quản lý Tòa nhà</a>
        <a href="manage_rooms.php"><i class="fas fa-door-open"></i> Quản lý Phòng trọ</a>
        <a href="manage_tenants.php"><i class="fas fa-users"></i> Quản lý Khách thuê</a>
        <a href="manage_contracts.php"><i class="fas fa-file-contract"></i> Quản lý Hợp đồng</a>
        <a href="manage_invoices.php"><i class="fas fa-file-invoice-dollar"></i> Quản lý Hóa đơn</a>
        <a href="manage_services.php"><i class="fas fa-concierge-bell"></i> Quản lý Dịch vụ</a>
        <a href="manage_notifications.php"><i class="fas fa-chart-bar"></i> Đăng thông báo</a>
        <a href="manage_requests.php" class="active"><i class="fas fa-tools"></i>Yêu cầu sửa chữa</a>
        <a href="logout.php" id="logout-link"><i class="fas fa-sign-out-alt"></i> Đăng xuất</a>
    </div>

    <div class="main-content">
        <header>
            <h1>Quản Lý Yêu Cầu Sửa Chữa / Hỗ Trợ</h1>
            <p>Xem xét và xử lý các yêu cầu từ khách thuê.</p>
        </header>

        <?php if ($message): ?>
            <div class="message success"><?php echo $message; ?></div>
        <?php endif; ?>
        <?php if (!empty($error_message)): ?>
            <div class="message error"><?php echo $error_message; ?></div>
        <?php endif; ?>

        <!-- Form chỉnh sửa yêu cầu (nếu có action=edit_request) -->
        <?php if ($request_to_edit): ?>
        <div class="edit-request-form-container">
            <h3><i class="fas fa-edit"></i> Cập nhật Yêu Cầu #<?php echo $request_to_edit['id']; ?></h3>
            <p><strong>Khách thuê:</strong> <?php echo htmlspecialchars($request_to_edit['tenant_name']); ?> -
               <strong>Phòng:</strong> <?php echo htmlspecialchars($request_to_edit['room_number']); ?> (<?php echo htmlspecialchars($request_to_edit['building_name']); ?>)</p>
            <p><strong>Tiêu đề:</strong> <?php echo htmlspecialchars($request_to_edit['title']); ?></p>
            <p><strong>Mô tả của khách:</strong><br><?php echo nl2br(htmlspecialchars($request_to_edit['description'])); ?></p>
            <?php if (!empty($request_to_edit['image_path']) && file_exists($request_to_edit['image_path'])): ?>
                <p><strong>Ảnh khách gửi:</strong> <img src="<?php echo htmlspecialchars($request_to_edit['image_path']); ?>" alt="Ảnh yêu cầu" class="request-image-thumb" onclick="openImageModal('<?php echo htmlspecialchars($request_to_edit['image_path']); ?>')"></p>
            <?php endif; ?>

            <form action="manage_requests.php" method="post">
                <input type="hidden" name="action_type" value="update_request_status">
                <input type="hidden" name="request_id" value="<?php echo $request_to_edit['id']; ?>">

                <div class="form-group">
                    <label for="new_status">Cập Nhật Trạng Thái Yêu Cầu (*):</label>
                    <select id="new_status" name="new_status" required>
                        <option value="pending" <?php echo ($request_to_edit['status'] == 'pending') ? 'selected' : ''; ?>>Chờ xử lý</option>
                        <option value="processing" <?php echo ($request_to_edit['status'] == 'processing') ? 'selected' : ''; ?>>Đang xử lý</option>
                        <option value="completed" <?php echo ($request_to_edit['status'] == 'completed') ? 'selected' : ''; ?>>Đã hoàn thành</option>
                        <option value="rejected" <?php echo ($request_to_edit['status'] == 'rejected') ? 'selected' : ''; ?>>Từ chối</option>
                        <option value="cancelled" <?php echo ($request_to_edit['status'] == 'cancelled') ? 'selected' : ''; ?>>Khách hủy (Không nên chọn ở đây)</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="admin_notes">Ghi Chú / Phản Hồi của Admin:</label>
                    <textarea id="admin_notes" name="admin_notes" placeholder="Nhập ghi chú về quá trình xử lý, lý do từ chối, hoặc kết quả..."><?php echo htmlspecialchars($request_to_edit['admin_notes'] ?? ''); ?></textarea>
                </div>
                <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Lưu Cập Nhật</button>
                <a href="manage_requests.php" class="btn btn-cancel">Đóng</a>
            </form>
        </div>
        <?php endif; ?>


        <div class="filter-container">
            <h3><i class="fas fa-filter"></i> Bộ Lọc Yêu Cầu</h3>
            <form action="manage_requests.php" method="get">
                <div class="filter-group">
                    <label for="filter_request_status">Trạng Thái:</label>
                    <select id="filter_request_status" name="filter_request_status" onchange="this.form.submit()">
                        <option value="">-- Tất cả --</option>
                        <option value="pending" <?php echo ($filter_request_status == 'pending') ? 'selected' : ''; ?>>Chờ xử lý</option>
                        <option value="processing" <?php echo ($filter_request_status == 'processing') ? 'selected' : ''; ?>>Đang xử lý</option>
                        <option value="completed" <?php echo ($filter_request_status == 'completed') ? 'selected' : ''; ?>>Đã hoàn thành</option>
                        <option value="rejected" <?php echo ($filter_request_status == 'rejected') ? 'selected' : ''; ?>>Bị từ chối</option>
                        <option value="cancelled" <?php echo ($filter_request_status == 'cancelled') ? 'selected' : ''; ?>>Khách hủy</option>
                    </select>
                </div>
                <div class="filter-group">
                    <label for="filter_request_tenant_id">Khách Thuê:</label>
                    <select id="filter_request_tenant_id" name="filter_request_tenant_id" onchange="this.form.submit()">
                        <option value="">-- Tất cả --</option>
                        <?php foreach ($filter_tenants_list as $tenant): ?>
                            <option value="<?php echo $tenant['id']; ?>" <?php echo ($filter_request_tenant_id == $tenant['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($tenant['full_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-group">
                    <label for="filter_request_building_id">Tòa Nhà:</label>
                    <select id="filter_request_building_id" name="filter_request_building_id" onchange="this.form.submit()">
                        <option value="">-- Tất cả --</option>
                        <?php foreach ($filter_buildings_list as $building): ?>
                            <option value="<?php echo $building['id']; ?>" <?php echo ($filter_request_building_id == $building['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($building['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <a href="manage_requests.php" class="btn btn-cancel" style="vertical-align: bottom;">Xóa bộ lọc</a>
            </form>
        </div>

        <div class="table-container">
            <h3><i class="fas fa-list-alt"></i> Danh Sách Yêu Cầu</h3>
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Khách Thuê</th>
                        <th>Phòng - Tòa Nhà</th>
                        <th>Tiêu Đề</th>
                        <th>Loại Yêu Cầu</th>
                        <th>Ưu tiên</th>
                        <th>Ngày Gửi</th>
                        <th>Trạng Thái</th>
                        <th>Ảnh</th>
                        <th>Hành Động</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($all_requests) > 0): ?>
                        <?php foreach ($all_requests as $request): ?>
                            <tr class="<?php if($request['status'] == 'pending' && $request['priority'] == 'high') echo 'priority-high-row'; elseif($request['status'] == 'pending') echo 'pending-row';?>">
                                <td><?php echo $request['id']; ?></td>
                                <td><?php echo htmlspecialchars($request['tenant_name']); ?></td>
                                <td>P.<?php echo htmlspecialchars($request['room_number']); ?> - <?php echo htmlspecialchars($request['building_name']); ?></td>
                                <td><?php echo htmlspecialchars($request['title']); ?></td>
                                <td><?php echo htmlspecialchars($request['request_type'] ?: 'N/A'); ?></td>
                                <td class="priority-<?php echo strtolower($request['priority']); ?>">
                                     <?php
                                        switch ($request['priority']) {
                                            case 'low': echo 'Thấp'; break;
                                            case 'medium': echo 'Bình thường'; break;
                                            case 'high': echo 'Cao'; break;
                                            default: echo htmlspecialchars($request['priority']);
                                        }
                                    ?>
                                </td>
                                <td><?php echo date("d/m/Y H:i", strtotime($request['requested_at'])); ?></td>
                                <td>
                                    <span class="status-label status-<?php echo str_replace('_', '-', $request['status']); ?>">
                                    <?php
                                        switch ($request['status']) {
                                            case 'pending': echo 'Chờ xử lý'; break;
                                            case 'processing': echo 'Đang xử lý'; break;
                                            case 'completed': echo 'Hoàn thành'; break;
                                            case 'cancelled': echo 'Khách hủy'; break;
                                            case 'rejected': echo 'Bị từ chối'; break;
                                            default: echo htmlspecialchars($request['status']);
                                        }
                                    ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if (!empty($request['image_path']) && file_exists($request['image_path'])): ?>
                                        <img src="<?php echo htmlspecialchars($request['image_path']); ?>" alt="Ảnh YC" class="request-image-thumb" onclick="openImageModal('<?php echo htmlspecialchars($request['image_path']); ?>')">
                                    <?php else: ?>
                                        Không có
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a href="manage_requests.php?action=edit_request&id=<?php echo $request['id']; ?>" class="btn btn-sm btn-warning"><i class="fas fa-edit"></i> Cập nhật</a>
                                    <!-- Nút Xóa yêu cầu (nếu cần) -->
                                    <!-- <a href="manage_requests.php?action=delete_request&id=<?php echo $request['id']; ?>" class="btn btn-sm btn-danger" onclick="return confirm('Xóa yêu cầu này?');"><i class="fas fa-trash"></i> Xóa</a> -->
                                </td>
                            </tr>
                             <?php if ($request['status'] == 'pending' && !empty($request['description'])): ?>
                            <tr>
                                <td colspan="10" style="background-color: #fdf5e6; padding-left: 30px; font-size:0.85em;">
                                    <strong>Mô tả:</strong> <?php echo nl2br(htmlspecialchars($request['description'])); ?>
                                    <?php if (!empty($request['admin_notes'])): ?>
                                        <br><strong>Admin note:</strong> <span style="color: #007bff;"><?php echo nl2br(htmlspecialchars($request['admin_notes'])); ?></span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="10" style="text-align: center;">Không có yêu cầu nào.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Modal xem ảnh lớn -->
    <div id="imageModal" class="image-modal">
        <span class="image-modal-close" onclick="closeImageModal()">×</span>
        <img class="image-modal-content" id="modalImage">
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const sidebarLinks = document.querySelectorAll('.sidebar a');
            const currentRequestLink = document.querySelector('.sidebar a[href="manage_requests.php"]');
            sidebarLinks.forEach(link => link.classList.remove('active'));
            if(currentRequestLink) currentRequestLink.classList.add('active');
        });

        function openImageModal(src) {
            document.getElementById('modalImage').src = src;
            document.getElementById('imageModal').style.display = "block";
        }

        function closeImageModal() {
            document.getElementById('imageModal').style.display = "none";
        }
         // Đóng modal khi click bên ngoài ảnh
        window.onclick = function(event) {
            const modal = document.getElementById('imageModal');
            if (event.target == modal) {
                modal.style.display = "none";
            }
        }
    </script>
</body>
</html>