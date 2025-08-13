<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
require 'db_connect.php'; // Kết nối CSDL

// Kiểm tra đăng nhập và vai trò admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

$admin_username = $_SESSION['username'];
$message = ''; // Cho các thông báo (nếu có từ các trang khác redirect về)
$error_message = '';

// Lấy thông báo từ session (nếu có)
if (isset($_SESSION['message_redirect'])) {
    $message = htmlspecialchars($_SESSION['message_redirect']);
    unset($_SESSION['message_redirect']);
}
if (isset($_SESSION['error_message_redirect'])) {
    $error_message = htmlspecialchars($_SESSION['error_message_redirect']);
    unset($_SESSION['error_message_redirect']);
}


// --- LẤY DỮ LIỆU CHO WIDGETS ---
$total_buildings = 0;
$total_rooms = 0;
$rented_rooms = 0;
$available_rooms = 0;
$current_tenants_count = 0;
$total_revenue_this_month = 0;
$occupancy_rate = 'N/A';

// 1. Tổng số Tòa nhà
$sql_buildings_count = "SELECT COUNT(*) as count FROM buildings";
$result_buildings_count = $conn->query($sql_buildings_count);
if ($result_buildings_count) {
    $total_buildings = (int)$result_buildings_count->fetch_assoc()['count'];
} else {
    $error_message .= " Lỗi lấy số lượng tòa nhà: " . $conn->error;
}

// 2. Tổng số Phòng
$sql_rooms_count = "SELECT COUNT(*) as count FROM rooms";
$result_rooms_total_count = $conn->query($sql_rooms_count);
if ($result_rooms_total_count) {
    $total_rooms = (int)$result_rooms_total_count->fetch_assoc()['count'];
} else {
    $error_message .= " Lỗi lấy tổng số phòng: " . $conn->error;
}

// 3. Số phòng đang cho thuê (status = 'rented' trong bảng rooms)
$sql_rented_rooms_count = "SELECT COUNT(*) as count FROM rooms WHERE status = 'rented'";
$result_rented_rooms_count = $conn->query($sql_rented_rooms_count);
if ($result_rented_rooms_count) {
    $rented_rooms = (int)$result_rented_rooms_count->fetch_assoc()['count'];
} else {
    $error_message .= " Lỗi lấy số phòng đang thuê: " . $conn->error;
}

// 4. Số phòng trống (status = 'available' trong bảng rooms)
$sql_available_rooms_count = "SELECT COUNT(*) as count FROM rooms WHERE status = 'available'";
$result_available_rooms_count = $conn->query($sql_available_rooms_count);
if ($result_available_rooms_count) {
    $available_rooms = (int)$result_available_rooms_count->fetch_assoc()['count'];
} else {
    $error_message .= " Lỗi lấy số phòng trống: " . $conn->error;
}


// 5. Số khách thuê hiện tại (đang có hợp đồng active)
$sql_current_tenants_count = "SELECT COUNT(DISTINCT tenant_user_id) as count FROM contracts WHERE status = 'active'";
$result_current_tenants_count = $conn->query($sql_current_tenants_count);
if ($result_current_tenants_count) {
    $current_tenants_count = (int)$result_current_tenants_count->fetch_assoc()['count'];
} else {
    $error_message .= " Lỗi lấy số khách thuê hiện tại: " . $conn->error;
}

// 6. Doanh thu tháng này từ các hóa đơn đã thanh toán
$current_month_start = date('Y-m-01');
$current_month_end = date('Y-m-t');
$sql_revenue_this_month = "SELECT SUM(amount_paid) as total_revenue FROM invoices WHERE status = 'paid' AND payment_date BETWEEN ? AND ?";
$stmt_revenue = $conn->prepare($sql_revenue_this_month);
if ($stmt_revenue) {
    $stmt_revenue->bind_param("ss", $current_month_start, $current_month_end);
    $stmt_revenue->execute();
    $result_revenue = $stmt_revenue->get_result();
    if ($result_revenue) {
        $revenue_data = $result_revenue->fetch_assoc();
        $total_revenue_this_month = (float)($revenue_data['total_revenue'] ?? 0);
    } else {
        $error_message .= " Lỗi lấy doanh thu tháng: " . $stmt_revenue->error;
    }
    $stmt_revenue->close();
} else {
    $error_message .= " Lỗi chuẩn bị lấy doanh thu tháng: " . $conn->error;
}

// 7. Tỷ lệ lấp đầy
if ($total_rooms > 0) {
    $occupancy_rate = round(($rented_rooms / $total_rooms) * 100, 1) . '%';
}


// --- LẤY HOẠT ĐỘNG GẦN ĐÂY (Ví dụ đơn giản từ các bảng chính) ---
$recent_activities = [];

// Hợp đồng mới nhất
$sql_latest_contracts = "SELECT c.id, c.start_date, u.full_name as tenant_name, r.room_number, b.name as building_name, c.created_at
                         FROM contracts c
                         JOIN users u ON c.tenant_user_id = u.id
                         JOIN rooms r ON c.room_id = r.id
                         JOIN buildings b ON r.building_id = b.id
                         ORDER BY c.created_at DESC LIMIT 2"; // Lấy 2 hợp đồng mới nhất
$result_latest_contracts = $conn->query($sql_latest_contracts);
if ($result_latest_contracts) {
    while ($contract = $result_latest_contracts->fetch_assoc()) {
        $recent_activities[] = [
            'type' => 'new_contract',
            'icon' => 'fas fa-file-signature',
            'description' => "Hợp đồng mới cho " . htmlspecialchars($contract['tenant_name']) . " tại phòng " . htmlspecialchars($contract['room_number']) . " (" . htmlspecialchars($contract['building_name']) . ").",
            'meta' => "Bắt đầu: " . date("d/m/Y", strtotime($contract['start_date'])),
            'timestamp' => $contract['created_at'],
            'link' => 'manage_contracts.php?action=edit&id=' . $contract['id']
        ];
    }
}

// Thanh toán hóa đơn gần nhất
$sql_latest_payments = "SELECT i.id, i.payment_date, i.amount_paid, u.full_name as tenant_name, r.room_number, i.updated_at
                        FROM invoices i
                        JOIN users u ON i.tenant_user_id = u.id
                        JOIN rooms r ON i.room_id = r.id
                        WHERE i.status = 'paid' AND i.payment_date IS NOT NULL
                        ORDER BY i.payment_date DESC, i.updated_at DESC LIMIT 2"; // Lấy 2 thanh toán mới nhất
$result_latest_payments = $conn->query($sql_latest_payments);
if ($result_latest_payments) {
    while ($payment = $result_latest_payments->fetch_assoc()) {
        $recent_activities[] = [
            'type' => 'invoice_paid',
            'icon' => 'fas fa-check-circle',
            'description' => htmlspecialchars($payment['tenant_name']) . " đã thanh toán " . number_format($payment['amount_paid'], 0, ',', '.') . " VNĐ cho hóa đơn phòng " . htmlspecialchars($payment['room_number']) . ".",
            'meta' => "Ngày TT: " . date("d/m/Y", strtotime($payment['payment_date'])),
            'timestamp' => $payment['updated_at'], // Hoặc payment_date nếu bạn chỉ quan tâm ngày thanh toán
            'link' => 'manage_invoices.php?action=pay&id=' . $payment['id'] // Hoặc link xem chi tiết hóa đơn
        ];
    }
}

// Sắp xếp lại hoạt động theo thời gian giảm dần (nếu lấy từ nhiều nguồn)
if (!empty($recent_activities)) {
    usort($recent_activities, function ($a, $b) {
        return strtotime($b['timestamp']) - strtotime($a['timestamp']);
    });
    $recent_activities = array_slice($recent_activities, 0, 5); // Chỉ giữ lại 5 hoạt động mới nhất
}


$conn->close();
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - Quản Lý Phòng Trọ</title>
    <link rel="stylesheet" href="css/admin_style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <style>
        .dashboard-widgets {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        .widget {
            background-color: #fff;
            padding: 25px 20px; /* Tăng padding */
            border-radius: 10px; /* Bo tròn hơn */
            box-shadow: 0 5px 15px rgba(0,0,0,0.08); /* Bóng đổ rõ hơn */
            text-align: left; /* Căn trái nội dung widget */
            display: flex;
            flex-direction: column;
            justify-content: space-between; /* Phân bố không gian */
            transition: transform 0.2s ease-in-out, box-shadow 0.2s ease-in-out;
        }
        .widget:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 20px rgba(0,0,0,0.12);
        }
        .widget-header {
            display: flex;
            align-items: center;
            margin-bottom: 15px;
        }
        .widget-icon {
            font-size: 1.8em; /* Icon to hơn */
            color: #3498db;
            margin-right: 15px;
            width: 40px; /* Đảm bảo icon có không gian */
            text-align: center;
        }
        .widget-title-group h3 {
            color: #2c3e50;
            margin: 0;
            font-size: 1.05em; /* Tiêu đề nhỏ hơn chút */
            font-weight: 600;
        }
         .widget-title-group p { /* Mô tả nhỏ dưới tiêu đề widget */
            font-size: 0.8em;
            color: #7f8c8d;
            margin: 2px 0 0 0;
        }
        .widget-value {
            font-size: 2.4em; /* Số liệu to rõ */
            font-weight: 700;
            color: #3498db; /* Màu chủ đạo cho số liệu */
            margin-bottom: 10px;
            text-align: right; /* Số liệu căn phải */
        }
        .widget-link {
            display: inline-block; /* Để không chiếm cả dòng */
            margin-top: auto; /* Đẩy link xuống dưới nếu widget cao hơn */
            padding: 6px 10px;
            background-color: #ecf0f1;
            color: #34495e;
            text-decoration: none;
            font-weight: 500;
            font-size: 0.85em;
            border-radius: 5px;
            transition: background-color 0.2s ease, color 0.2s ease;
        }
        .widget-link:hover {
            background-color: #3498db;
            color: #fff;
        }
        .widget-link i {
            margin-left: 5px;
        }

        .recent-activity {
            background-color: #fff;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.08);
        }
        .recent-activity h2 {
            color: #2c3e50;
            margin-top: 0;
            margin-bottom: 20px;
            border-bottom: 1px solid #e0e0e0;
            padding-bottom: 15px;
            font-size: 1.4em;
        }
        #activity-log {
            list-style: none;
            padding: 0;
            max-height: 350px;
            overflow-y: auto;
        }
        #activity-log li {
            padding: 12px 0;
            border-bottom: 1px solid #f0f0f0;
            display: flex;
            align-items: flex-start;
        }
        #activity-log li:last-child {
            border-bottom: none;
        }
        #activity-log .activity-icon {
            margin-right: 15px;
            font-size: 1.3em;
            margin-top: 3px;
            width: 25px; text-align: center;
        }
        .activity-icon.new_contract { color: #2980b9; } /* Màu cho hợp đồng mới */
        .activity-icon.invoice_paid { color: #27ae60; } /* Màu cho thanh toán */
        .activity-icon.tenant_registered { color: #8e44ad; } /* Màu cho đăng ký */

        #activity-log .activity-details {
            flex-grow: 1;
        }
        #activity-log .activity-description {
            display: block;
            color: #34495e;
            font-size: 0.98em;
            line-height: 1.5;
        }
        #activity-log .activity-meta {
            font-size: 0.8em;
            color: #95a5a6;
            margin-top: 5px;
        }
         #activity-log .activity-meta .timestamp {
            margin-right: 15px;
        }
        #activity-log .activity-meta .link a {
            color: #3498db;
            text-decoration: none;
            font-weight: 500;
        }
        #activity-log .activity-meta .link a:hover {
            text-decoration: underline;
        }
        .message.success { background-color: #d4edda; color: #155724; padding: 10px; margin-bottom: 15px; border-radius: 5px; border: 1px solid #c3e6cb;}
        .message.error { background-color: #f8d7da; color: #721c24; padding: 10px; margin-bottom: 15px; border-radius: 5px; border: 1px solid #f5c6cb;}

    </style>
</head>
<body>
    <div class="sidebar">
        <h2>Admin Panel</h2>
        <a href="admin_dashboard.php" class="active"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
        <a href="manage_buildings.php"><i class="fas fa-building"></i> Quản lý Tòa nhà</a>
        <a href="manage_rooms.php"><i class="fas fa-door-open"></i> Quản lý Phòng trọ</a>
        <a href="manage_tenants.php"><i class="fas fa-users"></i> Quản lý Khách thuê</a>
        <a href="manage_contracts.php"><i class="fas fa-file-contract"></i> Quản lý Hợp đồng</a>
        <a href="manage_invoices.php"><i class="fas fa-file-invoice-dollar"></i> Quản lý Hóa đơn</a>
        <a href="manage_services.php"><i class="fas fa-concierge-bell"></i> Quản lý Dịch vụ</a>
        <a href="manage_notifications.php"><i class="fas fa-chart-bar"></i> Đăng thông báo</a>
        <a href="manage_requests.php"><i class="fas fa-cog"></i>Yêu cầu sửa chữa</a>
        <a href="logout.php" id="logout-link"><i class="fas fa-sign-out-alt"></i> Đăng xuất</a>
    </div>

    <div class="main-content">
        <header>
            <h1><i class="fas fa-tachometer-alt"></i> Chào mừng Admin, <?php echo htmlspecialchars($admin_username); ?>!</h1>
            <p>Đây là trang tổng quan hệ thống quản lý phòng trọ của bạn.</p>
        </header>

        <?php if ($message): ?>
            <div class="message success"><?php echo $message; ?></div>
        <?php endif; ?>
        <?php if ($error_message): ?>
            <div class="message error"><?php echo $error_message; ?></div>
        <?php endif; ?>

        <div class="dashboard-widgets">
            <div class="widget">
                <div class="widget-header">
                    <i class="fas fa-building widget-icon"></i>
                    <div class="widget-title-group">
                        <h3>Tổng số Tòa nhà</h3>
                        <p>Số lượng tòa nhà đang quản lý</p>
                    </div>
                </div>
                <p class="widget-value"><?php echo $total_buildings; ?></p>
                <a href="manage_buildings.php" class="widget-link">Quản lý <i class="fas fa-arrow-circle-right"></i></a>
            </div>
            <div class="widget">
                 <div class="widget-header">
                    <i class="fas fa-door-open widget-icon"></i>
                     <div class="widget-title-group">
                        <h3>Tổng số Phòng</h3>
                        <p>Tổng tất cả các phòng</p>
                    </div>
                </div>
                <p class="widget-value"><?php echo $total_rooms; ?></p>
                <a href="manage_rooms.php" class="widget-link">Quản lý <i class="fas fa-arrow-circle-right"></i></a>
            </div>
            <div class="widget">
                <div class="widget-header">
                    <i class="fas fa-house-user widget-icon" style="color: #2ecc71;"></i>
                    <div class="widget-title-group">
                        <h3>Phòng đang thuê</h3>
                        <p>Số phòng hiện có người ở</p>
                    </div>
                </div>
                <p class="widget-value" style="color: #2ecc71;"><?php echo $rented_rooms; ?></p>
                <a href="manage_rooms.php?filter_status=rented" class="widget-link">Xem chi tiết <i class="fas fa-arrow-circle-right"></i></a>
            </div>
             <div class="widget">
                <div class="widget-header">
                    <i class="fas fa-door-closed widget-icon" style="color: #e74c3c;"></i>
                    <div class="widget-title-group">
                        <h3>Phòng còn trống</h3>
                        <p>Số phòng sẵn sàng cho thuê</p>
                    </div>
                </div>
                <p class="widget-value" style="color: #e74c3c;"><?php echo $available_rooms; ?></p>
                <a href="manage_rooms.php?filter_status=available" class="widget-link">Xem chi tiết <i class="fas fa-arrow-circle-right"></i></a>
            </div>
            <div class="widget">
                 <div class="widget-header">
                    <i class="fas fa-users widget-icon"></i>
                    <div class="widget-title-group">
                        <h3>Khách thuê (Active)</h3>
                        <p>Số khách đang có hợp đồng</p>
                    </div>
                </div>
                <p class="widget-value"><?php echo $current_tenants_count; ?></p>
                <a href="manage_tenants.php" class="widget-link">Quản lý <i class="fas fa-arrow-circle-right"></i></a>
            </div>
            <div class="widget">
                 <div class="widget-header">
                    <i class="fas fa-dollar-sign widget-icon" style="color: #f1c40f;"></i>
                     <div class="widget-title-group">
                        <h3>Doanh thu tháng này</h3>
                        <p>Tổng tiền đã thanh toán</p>
                    </div>
                </div>
                <p class="widget-value" style="color: #f1c40f;"><?php echo number_format($total_revenue_this_month, 0, ',', '.'); ?> VNĐ</p>
                <a href="manage_invoices.php?filter_invoice_status=paid&filter_month=<?php echo date('Y-m'); ?>" class="widget-link">Xem hóa đơn <i class="fas fa-arrow-circle-right"></i></a>
            </div>
             <div class="widget">
                <div class="widget-header">
                    <i class="fas fa-chart-pie widget-icon" style="color: #9b59b6;"></i>
                    <div class="widget-title-group">
                        <h3>Tỷ lệ lấp đầy</h3>
                        <p>Phòng đã thuê / Tổng phòng</p>
                    </div>
                </div>
                <p class="widget-value" style="color: #9b59b6;"><?php echo $occupancy_rate; ?></p>
                <a href="reports.php" class="widget-link">Xem báo cáo <i class="fas fa-arrow-circle-right"></i></a>
            </div>
        </div>


        <div class="recent-activity">
            <h2><i class="fas fa-history"></i> Hoạt động gần đây</h2>
            <?php if (!empty($recent_activities)): ?>
            <ul id="activity-log">
                <?php foreach ($recent_activities as $activity): ?>
                <li>
                    <i class="<?php echo htmlspecialchars($activity['icon']); ?> activity-icon <?php echo htmlspecialchars($activity['type']); ?>"></i>
                    <div class="activity-details">
                        <span class="activity-description"><?php echo $activity['description']; // HTML đã được xử lý khi tạo ?></span>
                        <div class="activity-meta">
                            <span class="timestamp"><i class="far fa-clock"></i> <?php echo date("H:i - d/m/Y", strtotime($activity['timestamp'])); ?></span>
                            <?php if (!empty($activity['meta'])): ?>
                            <span class="meta-info"><i class="fas fa-info-circle"></i> <?php echo htmlspecialchars($activity['meta']); ?></span>
                            <?php endif; ?>
                             <?php if (!empty($activity['link'])): ?>
                            <span class="link"><a href="<?php echo $activity['link']; ?>"><i class="fas fa-external-link-alt"></i> Xem chi tiết</a></span>
                            <?php endif; ?>
                        </div>
                    </div>
                </li>
                <?php endforeach; ?>
            </ul>
            <?php else: ?>
            <p>Chưa có hoạt động nào gần đây.</p>
            <?php endif; ?>
        </div>
    </div>

    <script src="js/admin_script.js"></script>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        // Đánh dấu active cho menu dashboard (nếu admin_script.js chưa làm)
        const sidebarLinks = document.querySelectorAll('.sidebar a');
        const currentDashboardLink = document.querySelector('.sidebar a[href="admin_dashboard.php"]');
        if (currentDashboardLink) { // Kiểm tra sự tồn tại trước khi thao tác
            sidebarLinks.forEach(link => link.classList.remove('active'));
            currentDashboardLink.classList.add('active');
        }
    });
    </script>
</body>
</html>