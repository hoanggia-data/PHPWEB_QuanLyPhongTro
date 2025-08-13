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
}

// --- LẤY TẤT CẢ HỢP ĐỒNG CỦA KHÁCH THUÊ HIỆN TẠI ---
$contracts_list = [];
$sql_contracts = "SELECT c.id as contract_id, c.start_date, c.end_date, c.rent_price, c.deposit_amount, c.status as contract_status, c.notes as contract_notes,
                         r.room_number, b.name as building_name, b.address as building_address
                  FROM contracts c
                  JOIN rooms r ON c.room_id = r.id
                  JOIN buildings b ON r.building_id = b.id
                  WHERE c.tenant_user_id = ?
                  ORDER BY c.start_date DESC, c.created_at DESC"; // Sắp xếp theo ngày bắt đầu mới nhất

$stmt_contracts = $conn->prepare($sql_contracts);
if ($stmt_contracts) {
    $stmt_contracts->bind_param("i", $tenant_user_id);
    $stmt_contracts->execute();
    $result_contracts = $stmt_contracts->get_result();
    while ($contract = $result_contracts->fetch_assoc()) {
        $contracts_list[] = $contract;
    }
    $stmt_contracts->close();
} else {
    // Ghi log lỗi hoặc hiển thị thông báo lỗi chung
    error_log("Lỗi chuẩn bị lấy danh sách hợp đồng: " . $conn->error);
    $error_message = "Không thể tải danh sách hợp đồng của bạn. Vui lòng thử lại sau.";
}

// Lấy thông báo từ session (nếu có)
$message = '';
if (isset($_SESSION['message_redirect'])) {
    $message = htmlspecialchars($_SESSION['message_redirect']);
    unset($_SESSION['message_redirect']);
}
$error_message = $error_message ?? ''; // Đảm bảo biến tồn tại
if (isset($_SESSION['error_message_redirect'])) {
    $error_message .= ($error_message ? "<br>" : "") . htmlspecialchars($_SESSION['error_message_redirect']);
    unset($_SESSION['error_message_redirect']);
}


$conn->close();
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hợp đồng của tôi - <?php echo htmlspecialchars($tenant_full_name); ?></title>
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

        .contracts-section { background-color: #fff; padding: 25px; margin-bottom: 25px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); }
        .contracts-section h2 { margin-top: 0; margin-bottom: 20px; color: #34495e; font-size: 1.6em; border-bottom: 1px solid #ecf0f1; padding-bottom: 10px; }
        .contracts-section h2 i { margin-right: 10px; color: #3498db; }

        .contract-item {
            border: 1px solid #e0e0e0;
            border-radius: 8px;
            margin-bottom: 20px;
            background-color: #fdfdfd;
            box-shadow: 0 1px 3px rgba(0,0,0,0.05);
            overflow: hidden; /* Để bo góc cho header */
        }
        .contract-item-header {
            background-color: #ecf0f1;
            padding: 12px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 1px solid #e0e0e0;
        }
        .contract-item-header h3 { margin: 0; font-size: 1.1em; color: #2c3e50; }
        .contract-status-tag {
            padding: 5px 10px;
            border-radius: 15px;
            font-size: 0.8em;
            font-weight: bold;
            color: white;
        }
        .status-active { background-color: #2ecc71; }
        .status-expired { background-color: #95a5a6; }
        .status-terminated { background-color: #e74c3c; }
        .status-pending_payment { background-color: #f39c12; }

        .contract-item-body { padding: 20px; }
        .contract-details-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 10px 20px; /* row-gap column-gap */
        }
        .contract-details-grid p { margin: 0 0 8px 0; font-size: 0.95em; }
        .contract-details-grid strong { color: #555; min-width: 110px; display: inline-block; }
        .contract-item-footer {
            padding: 10px 20px;
            text-align: right;
            background-color: #f9f9f9;
            border-top: 1px solid #e0e0e0;
        }
        .btn-view-contract-detail {
            padding: 7px 14px;
            background-color: #3498db;
            color: white;
            text-decoration: none;
            border-radius: 5px;
            font-size: 0.9em;
            transition: background-color 0.2s;
            border:none;
            cursor:pointer;
        }
        .btn-view-contract-detail:hover { background-color: #2980b9; }

        .message.success { background-color: #d4edda; color: #155724; padding: 10px; margin-bottom: 15px; border-radius: 5px; border: 1px solid #c3e6cb;}
        .message.error { background-color: #f8d7da; color: #721c24; padding: 10px; margin-bottom: 15px; border-radius: 5px; border: 1px solid #f5c6cb;}
        .no-data { color: #7f8c8d; font-style: italic; text-align: center; padding: 20px; }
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
            <a href="tenant_my_contracts.php" class="active"><i class="fas fa-file-contract"></i> Hợp đồng của tôi</a>
            <a href="tenant_submit_request.php"><i class="fas fa-tools"></i> Gửi Yêu cầu Sửa chữa</a>
            <a href="tenant_notifications.php"><i class="fas fa-bell"></i> Thông báo</a>
            <a href="logout.php"><i class="fas fa-sign-out-alt"></i> Đăng xuất</a>
        </nav>
    </div>

    <div class="tenant-main-content">
        <div class="tenant-header">
            <h1>Hợp đồng Thuê Nhà của bạn</h1>
            <a href="logout.php" class="logout-link"><i class="fas fa-sign-out-alt"></i> Đăng xuất</a>
        </div>

        <?php if ($message): ?>
            <div class="message success"><?php echo $message; ?></div>
        <?php endif; ?>
        <?php if (!empty($error_message)): // Kiểm tra error_message có giá trị không ?>
            <div class="message error"><?php echo $error_message; ?></div>
        <?php endif; ?>

        <div class="contracts-section">
            <h2><i class="fas fa-history"></i> Lịch sử Hợp đồng</h2>
            <?php if (!empty($contracts_list)): ?>
                <?php foreach ($contracts_list as $contract): ?>
                <div class="contract-item">
                    <div class="contract-item-header">
                        <h3>Hợp đồng #<?php echo $contract['contract_id']; ?> - Phòng <?php echo htmlspecialchars($contract['room_number']); ?></h3>
                        <span class="contract-status-tag status-<?php echo str_replace('_', '-', $contract['contract_status']); ?>">
                            <?php
                                switch ($contract['contract_status']) {
                                    case 'active': echo 'Đang hiệu lực'; break;
                                    case 'expired': echo 'Đã hết hạn'; break;
                                    case 'terminated': echo 'Đã chấm dứt'; break;
                                    case 'pending_payment': echo 'Chờ thanh toán cọc'; break;
                                    default: echo htmlspecialchars($contract['contract_status']);
                                }
                            ?>
                        </span>
                    </div>
                    <div class="contract-item-body">
                        <div class="contract-details-grid">
                            <p><strong>Tòa nhà:</strong> <?php echo htmlspecialchars($contract['building_name']); ?></p>
                            <p><strong>Địa chỉ tòa nhà:</strong> <?php echo htmlspecialchars($contract['building_address']); ?></p>
                            <p><strong>Ngày bắt đầu:</strong> <?php echo date("d/m/Y", strtotime($contract['start_date'])); ?></p>
                            <p><strong>Ngày kết thúc:</strong> <?php echo date("d/m/Y", strtotime($contract['end_date'])); ?></p>
                            <p><strong>Giá thuê hàng tháng:</strong> <?php echo number_format($contract['rent_price'], 0, ',', '.'); ?> VNĐ</p>
                            <p><strong>Tiền cọc:</strong> <?php echo number_format($contract['deposit_amount'], 0, ',', '.'); ?> VNĐ</p>
                        </div>
                        <?php if (!empty($contract['contract_notes'])): ?>
                            <p style="margin-top: 10px;"><strong>Ghi chú hợp đồng:</strong><br><?php echo nl2br(htmlspecialchars($contract['contract_notes'])); ?></p>
                        <?php endif; ?>
                    </div>
                    <div class="contract-item-footer">
                        <!-- Nút này có thể dẫn đến một trang chi tiết hơn hoặc mở popup hiển thị toàn bộ điều khoản -->
                        <button type="button" class="btn-view-contract-detail" onclick="alert('Chức năng xem chi tiết hợp đồng (ví dụ: file PDF hoặc nội dung đầy đủ) sẽ được phát triển sau. ID Hợp đồng: <?php echo $contract['contract_id']; ?>');">
                            <i class="fas fa-eye"></i> Xem Chi Tiết
                        </button>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php else: ?>
            <p class="no-data">Bạn chưa có hợp đồng thuê nhà nào.</p>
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