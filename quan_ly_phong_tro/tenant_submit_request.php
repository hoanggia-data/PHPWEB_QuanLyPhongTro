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
$message = '';
$error_message = '';

// --- LẤY TÊN KHÁCH THUÊ ---
$tenant_full_name = $tenant_username;
// ... (Code lấy $tenant_full_name như các trang tenant khác) ...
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
}


// --- LẤY THÔNG TIN PHÒNG VÀ HỢP ĐỒNG HIỆN TẠI CỦA KHÁCH THUÊ ---
$current_room_id = null;
$current_contract_id = null;
$current_room_info_display = "Bạn hiện không có hợp đồng thuê phòng nào đang hoạt động.";

$sql_current_rental = "SELECT r.id as room_id, r.room_number, b.name as building_name, c.id as contract_id
                       FROM contracts c
                       JOIN rooms r ON c.room_id = r.id
                       JOIN buildings b ON r.building_id = b.id
                       WHERE c.tenant_user_id = ? AND c.status = 'active'
                       ORDER BY c.start_date DESC LIMIT 1";
$stmt_current_rental = $conn->prepare($sql_current_rental);
if ($stmt_current_rental) {
    $stmt_current_rental->bind_param("i", $tenant_user_id);
    $stmt_current_rental->execute();
    $result_current_rental = $stmt_current_rental->get_result();
    if ($result_current_rental->num_rows > 0) {
        $rental_data = $result_current_rental->fetch_assoc();
        $current_room_id = $rental_data['room_id'];
        $current_contract_id = $rental_data['contract_id'];
        $current_room_info_display = "Phòng hiện tại: " . htmlspecialchars($rental_data['room_number']) . " - Tòa nhà: " . htmlspecialchars($rental_data['building_name']);
    }
    $stmt_current_rental->close();
} else {
    $error_message .= " Lỗi lấy thông tin phòng hiện tại: " . $conn->error;
}


// --- XỬ LÝ GỬI YÊU CẦU MỚI ---
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action_type']) && $_POST['action_type'] == 'submit_request') {
    if (!$current_room_id) {
        $error_message = "Bạn cần có hợp đồng thuê phòng đang hoạt động để gửi yêu cầu.";
    } else {
        $request_type = trim($_POST['request_type']);
        $title = trim($_POST['title']);
        $description = trim($_POST['description']);
        $priority = $_POST['priority'] ?? 'medium'; // Mặc định là medium nếu không chọn
        // Xử lý upload ảnh (nếu có)
        $image_path_request = null;
        if (isset($_FILES['request_image']) && $_FILES['request_image']['error'] == UPLOAD_ERR_OK && $_FILES['request_image']['size'] > 0) {
            $target_dir_req = "uploads/requests/";
            if (!is_dir($target_dir_req)) {
                mkdir($target_dir_req, 0777, true);
            }
            // Tạo tên file duy nhất để tránh ghi đè
            $file_extension = strtolower(pathinfo($_FILES["request_image"]["name"], PATHINFO_EXTENSION));
            $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif'];
            if (!in_array($file_extension, $allowed_extensions)) {
                $error_message = "Chỉ cho phép tải lên file ảnh (JPG, JPEG, PNG, GIF).";
            } else {
                $unique_filename = uniqid('req_img_', true) . '.' . $file_extension;
                $target_file_req = $target_dir_req . $unique_filename;
                if (move_uploaded_file($_FILES["request_image"]["tmp_name"], $target_file_req)) {
                    $image_path_request = $target_file_req;
                } else {
                    $error_message = "Có lỗi khi tải ảnh lên. Vui lòng thử lại.";
                }
            }
        }

        if (empty($title) || empty($description)) {
            $error_message = "Vui lòng nhập Tiêu đề và Mô tả chi tiết cho yêu cầu.";
        }

        if (empty($error_message)) { // Chỉ tiến hành insert nếu không có lỗi validate hoặc upload
            $stmt_insert_req = $conn->prepare("INSERT INTO maintenance_requests
                                                (tenant_user_id, room_id, contract_id, request_type, title, description, image_path, priority, status)
                                              VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending')");
            if (!$stmt_insert_req) {
                $error_message = "Lỗi chuẩn bị gửi yêu cầu: " . $conn->error;
            } else {
                $stmt_insert_req->bind_param("iiisssss",
                    $tenant_user_id, $current_room_id, $current_contract_id,
                    $request_type, $title, $description, $image_path_request, $priority
                );
                if ($stmt_insert_req->execute()) {
                    $_SESSION['message_redirect'] = "Yêu cầu của bạn đã được gửi thành công! Chúng tôi sẽ sớm xử lý.";
                    header("Location: tenant_submit_request.php");
                    exit();
                } else {
                    $error_message = "Lỗi khi gửi yêu cầu: " . $stmt_insert_req->error;
                }
                $stmt_insert_req->close();
            }
        }
    }
}

// --- LẤY DANH SÁCH CÁC YÊU CẦU ĐÃ GỬI CỦA KHÁCH THUÊ ---
$submitted_requests = [];
$sql_submitted_requests = "SELECT mr.*, r.room_number, b.name as building_name
                           FROM maintenance_requests mr
                           JOIN rooms r ON mr.room_id = r.id
                           JOIN buildings b ON r.building_id = b.id
                           WHERE mr.tenant_user_id = ?
                           ORDER BY mr.requested_at DESC";
$stmt_submitted_requests = $conn->prepare($sql_submitted_requests);
if ($stmt_submitted_requests) {
    $stmt_submitted_requests->bind_param("i", $tenant_user_id);
    $stmt_submitted_requests->execute();
    $result_submitted_requests = $stmt_submitted_requests->get_result();
    while ($req = $result_submitted_requests->fetch_assoc()) {
        $submitted_requests[] = $req;
    }
    $stmt_submitted_requests->close();
} else {
    $error_message .= " Lỗi lấy danh sách yêu cầu đã gửi: " . $conn->error;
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


$conn->close();
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gửi Yêu Cầu Sửa Chữa - <?php echo htmlspecialchars($tenant_full_name); ?></title>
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

        .request-form-container, .requests-history-container { background-color: #fff; padding: 25px; margin-bottom: 25px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); }
        .request-form-container h2, .requests-history-container h2 { margin-top: 0; margin-bottom: 20px; color: #34495e; font-size: 1.6em; border-bottom: 1px solid #ecf0f1; padding-bottom: 10px; }
        .request-form-container h2 i, .requests-history-container h2 i { margin-right: 10px; color: #3498db; }

        .form-group { margin-bottom: 18px; }
        .form-group label { display: block; margin-bottom: 6px; font-weight: 600; color: #555; font-size:0.9em; }
        .form-group input[type="text"],
        .form-group input[type="file"],
        .form-group select,
        .form-group textarea {
            width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 5px; box-sizing: border-box; font-size: 0.95em;
        }
        .form-group textarea { min-height: 100px; resize: vertical; }
        .form-actions { margin-top: 25px; text-align: left; }
        .btn { padding: 10px 20px; text-decoration: none; border-radius: 5px; font-size: 1em; transition: background-color 0.2s; border: none; cursor: pointer; }
        .btn-primary { background-color: #3498db; color: white; }
        .btn-primary:hover { background-color: #2980b9; }
        .message.success { background-color: #d4edda; color: #155724; padding: 12px; margin-bottom: 20px; border-radius: 5px; border: 1px solid #c3e6cb;}
        .message.error { background-color: #f8d7da; color: #721c24; padding: 12px; margin-bottom: 20px; border-radius: 5px; border: 1px solid #f5c6cb;}
        .no-data { color: #7f8c8d; font-style: italic; text-align: center; padding: 20px; }

        .request-item { border: 1px solid #eee; border-radius: 5px; padding: 15px; margin-bottom: 15px; background-color: #f9f9f9; }
        .request-item-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; }
        .request-item-header h4 { margin: 0; font-size: 1.1em; color: #2c3e50; }
        .request-status { padding: 3px 8px; border-radius: 12px; font-size: 0.8em; color: white; font-weight: bold; }
        .status-pending { background-color: #f39c12; }      /* Orange */
        .status-processing { background-color: #3498db; }   /* Blue */
        .status-completed { background-color: #2ecc71; }    /* Green */
        .status-cancelled { background-color: #bdc3c7; }    /* Gray */
        .status-rejected { background-color: #e74c3c; }     /* Red */
        .request-item p { margin: 5px 0; font-size: 0.9em; }
        .request-item .request-meta { font-size: 0.8em; color: #7f8c8d; }
        .request-image-preview { max-width: 150px; max-height: 150px; margin-top: 10px; border-radius: 4px; border: 1px solid #ddd; }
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
            <a href="tenant_submit_request.php" class="active"><i class="fas fa-tools"></i> Gửi Yêu cầu Sửa chữa</a>
            <a href="tenant_notifications.php"><i class="fas fa-bell"></i> Thông báo</a>
            <a href="logout.php"><i class="fas fa-sign-out-alt"></i> Đăng xuất</a>
        </nav>
    </div>

    <div class="tenant-main-content">
        <div class="tenant-header">
            <h1>Gửi Yêu Cầu Sửa Chữa / Hỗ Trợ</h1>
            <a href="logout.php" class="logout-link"><i class="fas fa-sign-out-alt"></i> Đăng xuất</a>
        </div>

        <?php if ($message): ?>
            <div class="message success"><?php echo $message; ?></div>
        <?php endif; ?>
        <?php if (!empty($error_message)): ?>
            <div class="message error"><?php echo $error_message; ?></div>
        <?php endif; ?>

        <div class="request-form-container">
            <h2><i class="fas fa-wrench"></i> Tạo Yêu Cầu Mới</h2>
            <?php if ($current_room_id): // Chỉ hiển thị form nếu khách có phòng đang thuê ?>
            <p><strong><?php echo $current_room_info_display; ?></strong></p>
            <form action="tenant_submit_request.php" method="post" enctype="multipart/form-data">
                <input type="hidden" name="action_type" value="submit_request">

                <div class="form-group">
                    <label for="request_type">Loại Yêu Cầu:</label>
                    <select id="request_type" name="request_type">
                        <option value="">-- Chọn loại yêu cầu --</option>
                        <option value="Sửa điện">Sửa điện</option>
                        <option value="Sửa nước">Sửa nước</option>
                        <option value="Sửa điều hòa">Sửa điều hòa / Máy lạnh</option>
                        <option value="Sửa bình nóng lạnh">Sửa bình nóng lạnh</option>
                        <option value="Sửa nội thất">Sửa nội thất (giường, tủ,...)</option>
                        <option value="Vấn đề an ninh">Vấn đề an ninh</option>
                        <option value="Vệ sinh">Vấn đề vệ sinh chung</option>
                        <option value="Khác">Khác (ghi rõ ở mô tả)</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="title">Tiêu Đề Yêu Cầu (*):</label>
                    <input type="text" id="title" name="title" required placeholder="Ví dụ: Vòi nước bị rò rỉ, Điều hòa không mát">
                </div>

                <div class="form-group">
                    <label for="description">Mô Tả Chi Tiết Vấn Đề (*):</label>
                    <textarea id="description" name="description" required placeholder="Vui lòng mô tả rõ ràng vấn đề bạn đang gặp phải, vị trí cụ thể (nếu có)."></textarea>
                </div>

                <div class="form-group">
                    <label for="priority">Mức Độ Ưu Tiên:</label>
                    <select id="priority" name="priority">
                        <option value="medium" selected>Bình thường</option>
                        <option value="low">Thấp</option>
                        <option value="high">Cao (Khẩn cấp)</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="request_image">Ảnh Minh Họa (nếu có):</label>
                    <input type="file" id="request_image" name="request_image" accept="image/jpeg, image/png, image/gif">
                    <small>Định dạng cho phép: JPG, PNG, GIF. Kích thước tối đa: 2MB.</small>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary"><i class="fas fa-paper-plane"></i> Gửi Yêu Cầu</button>
                </div>
            </form>
            <?php else: ?>
            <p class="no-data">Bạn cần có một hợp đồng thuê phòng đang hoạt động để có thể gửi yêu cầu. Vui lòng liên hệ quản lý nếu bạn cho rằng đây là lỗi.</p>
            <?php endif; ?>
        </div>

        <div class="requests-history-container">
            <h2><i class="fas fa-history"></i> Lịch Sử Yêu Cầu Của Bạn</h2>
            <?php if (!empty($submitted_requests)): ?>
                <?php foreach ($submitted_requests as $request): ?>
                <div class="request-item">
                    <div class="request-item-header">
                        <h4><?php echo htmlspecialchars($request['title']); ?> (Phòng <?php echo htmlspecialchars($request['room_number']); ?>)</h4>
                        <span class="request-status status-<?php echo str_replace('_', '-', $request['status']); ?>">
                             <?php
                                switch ($request['status']) {
                                    case 'pending': echo 'Chờ xử lý'; break;
                                    case 'processing': echo 'Đang xử lý'; break;
                                    case 'completed': echo 'Hoàn thành'; break;
                                    case 'cancelled': echo 'Đã hủy'; break;
                                    case 'rejected': echo 'Bị từ chối'; break;
                                    default: echo htmlspecialchars($request['status']);
                                }
                            ?>
                        </span>
                    </div>
                    <p><strong>Loại yêu cầu:</strong> <?php echo htmlspecialchars($request['request_type'] ?: 'Không xác định'); ?></p>
                    <p><strong>Mô tả:</strong> <?php echo nl2br(htmlspecialchars($request['description'])); ?></p>
                    <?php if (!empty($request['image_path']) && file_exists($request['image_path'])): ?>
                        <p><strong>Ảnh minh họa:</strong> <br><img src="<?php echo htmlspecialchars($request['image_path']); ?>" alt="Ảnh yêu cầu" class="request-image-preview"></p>
                    <?php endif; ?>
                     <?php if (!empty($request['admin_notes'])): ?>
                        <p style="background-color: #f0f8ff; border-left: 3px solid #3498db; padding: 8px; margin-top: 8px;">
                            <strong>Phản hồi từ quản lý:</strong><br><?php echo nl2br(htmlspecialchars($request['admin_notes'])); ?>
                        </p>
                    <?php endif; ?>
                    <p class="request-meta">
                        <i class="far fa-clock"></i> Gửi lúc: <?php echo date("H:i d/m/Y", strtotime($request['requested_at'])); ?> |
                        <i class="fas fa-thermometer-half"></i> Ưu tiên: <?php
                            switch ($request['priority']) {
                                case 'low': echo 'Thấp'; break;
                                case 'medium': echo 'Bình thường'; break;
                                case 'high': echo 'Cao'; break;
                                default: echo htmlspecialchars($request['priority']);
                            }
                        ?>
                    </p>
                    <!-- (Tùy chọn) Thêm nút hủy yêu cầu nếu status là 'pending' -->
                    <?php if ($request['status'] == 'pending'): ?>
                        <!-- <a href="tenant_submit_request.php?action=cancel_request&id=<?php //echo $request['id']; ?>" class="btn btn-danger btn-sm" onclick="return confirm('Bạn có chắc chắn muốn hủy yêu cầu này không?');">Hủy Yêu Cầu</a> -->
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            <?php else: ?>
            <p class="no-data">Bạn chưa gửi yêu cầu nào.</p>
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