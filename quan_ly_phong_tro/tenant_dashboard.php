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

// --- XỬ LÝ KHI KHÁCH THUÊ BÁO ĐÃ THANH TOÁN ---
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action_type']) && $_POST['action_type'] == 'tenant_report_payment') {
    $invoice_id_reported = (int)$_POST['invoice_id_reported'];
    $amount_reported = (float)$_POST['amount_reported'];
    $payment_date_reported = $_POST['payment_date_reported'];
    $payment_method_reported = trim($_POST['payment_method_reported']);
    $payment_notes_reported = trim($_POST['payment_notes_reported']); // Ghi chú của khách thuê
    $new_invoice_status_after_report = 'payment_pending_confirmation';

    if (empty($payment_date_reported) || $amount_reported <= 0) {
        $error_message = "Vui lòng nhập ngày thanh toán và số tiền hợp lệ.";
    } else {
        $conn->begin_transaction();
        try {
            // Lấy thông tin hóa đơn để kiểm tra
            $stmt_check_inv = $conn->prepare("SELECT total_amount, amount_paid, status FROM invoices WHERE id = ? AND tenant_user_id = ?");
            if (!$stmt_check_inv) throw new Exception("Lỗi chuẩn bị kiểm tra hóa đơn: " . $conn->error);
            $stmt_check_inv->bind_param("ii", $invoice_id_reported, $tenant_user_id);
            $stmt_check_inv->execute();
            $inv_res = $stmt_check_inv->get_result();
            $invoice_to_report = $inv_res->fetch_assoc();
            
            $stmt_check_inv->close();

            if (!$invoice_to_report) {
                throw new Exception("Không tìm thấy hóa đơn hoặc hóa đơn không thuộc về bạn.");
            }
            if ($invoice_to_report['status'] == 'paid' || $invoice_to_report['status'] == 'cancelled') {
                 throw new Exception("Hóa đơn này đã được thanh toán hoặc đã bị hủy.");
            }

            // Ở đây, bạn có thể:
            // 1. Cập nhật trực tiếp amount_paid và status (nếu tin tưởng)
            // 2. Hoặc: Lưu thông tin báo cáo này vào một bảng riêng (vd: payment_reports) và admin sẽ duyệt
            // 3. Hoặc: Cập nhật một phần, ví dụ, thêm ghi chú vào hóa đơn và đổi status sang 'payment_pending_confirmation'

            // --- VÍ DỤ: Cập nhật ghi chú và đổi status (cần admin xác nhận sau) ---
            $new_notes_for_invoice = "Khách thuê báo đã thanh toán: " . number_format($amount_reported, 0, ',', '.') . " VNĐ vào ngày " . date("d/m/Y", strtotime($payment_date_reported)) . " bằng " . htmlspecialchars($payment_method_reported) . ". Ghi chú thêm: " . htmlspecialchars($payment_notes_reported);

            // Nối với ghi chú cũ nếu có
            $stmt_get_notes = $conn->prepare("SELECT notes FROM invoices WHERE id = ?");
            $stmt_get_notes->bind_param("i", $invoice_id_reported);
            $stmt_get_notes->execute();
            $old_notes = $stmt_get_notes->get_result()->fetch_assoc()['notes'];
            $stmt_get_notes->close();
            $updated_notes = $old_notes ? $old_notes . "\n---\n" . $new_notes_for_invoice : $new_notes_for_invoice;

            // Cập nhật status sang một trạng thái chờ xác nhận (bạn cần thêm status này vào ENUM của bảng invoices)
            // Ví dụ: 'pending_confirmation'
            // Hoặc đơn giản là cập nhật notes và amount_paid (nếu cho phép khách tự cập nhật một phần)
            $new_invoice_status_after_report = 'unpaid'; // Mặc định, admin sẽ đổi
            // Nếu bạn muốn một trạng thái riêng:
            // $new_invoice_status_after_report = 'payment_pending_confirmation';

            // Tạm thời, chúng ta sẽ cập nhật amount_paid và notes, status vẫn để admin quyết định sau
            // Hoặc bạn có thể cho phép khách hàng cập nhật amount_paid, và status sẽ tự động thay đổi
            $current_total_paid_after_report = $invoice_to_report['amount_paid'] + $amount_reported;
            if ($current_total_paid_after_report >= $invoice_to_report['total_amount']) {
                $new_invoice_status_after_report = 'paid'; // Nếu số tiền báo đủ
            } elseif ($current_total_paid_after_report > 0) {
                $new_invoice_status_after_report = 'partially_paid';
            }


            $stmt_report = $conn->prepare("UPDATE invoices SET notes = ?, amount_paid = ?, payment_date = ?, payment_method = ?, status = ? WHERE id = ? AND tenant_user_id = ?");
            if (!$stmt_report) throw new Exception("Lỗi chuẩn bị cập nhật báo cáo thanh toán: " . $conn->error);

            $stmt_report->bind_param("sdsssii", $updated_notes, $current_total_paid_after_report, $payment_date_reported, $payment_method_reported, $new_invoice_status_after_report, $invoice_id_reported, $tenant_user_id);

            if ($stmt_report->execute()) {
                $conn->commit();
                $message = "Đã gửi thông tin thanh toán cho hóa đơn #" . $invoice_id_reported . ". Vui lòng chờ quản trị viên xác nhận.";
            } else {
                throw new Exception("Lỗi khi gửi thông tin thanh toán: " . $stmt_report->error);
            }
            $stmt_report->close();

        } catch (Exception $e) {
            $conn->rollback();
            $error_message = "Lỗi: " . $e->getMessage();
        }
    }
}


// --- LẤY TẤT CẢ HÓA ĐƠN CỦA KHÁCH THUÊ ---
$all_invoices = [];
$sql_all_invoices = "SELECT i.id as invoice_id, i.invoice_date, i.due_date, i.billing_period_start, i.billing_period_end,
                           i.total_amount, i.amount_paid, i.status, i.notes as invoice_main_notes,
                           i.payment_date, i.payment_method,
                           r.room_number, b.name as building_name
                    FROM invoices i
                    JOIN rooms r ON i.room_id = r.id
                    JOIN buildings b ON r.building_id = b.id
                    WHERE i.tenant_user_id = ?
                    ORDER BY CASE i.status
                                WHEN 'overdue' THEN 1
                                WHEN 'unpaid' THEN 2
                                WHEN 'partially_paid' THEN 3
                                WHEN 'paid' THEN 4
                                WHEN 'cancelled' THEN 5
                                ELSE 6
                             END, i.due_date ASC, i.invoice_date DESC";
$stmt_invoices = $conn->prepare($sql_all_invoices);
if ($stmt_invoices) {
    $stmt_invoices->bind_param("i", $tenant_user_id);
    $stmt_invoices->execute();
    $result_invoices = $stmt_invoices->get_result();
    while ($invoice_row = $result_invoices->fetch_assoc()) {
        // Lấy chi tiết các mục trong hóa đơn
        $stmt_items = $conn->prepare("SELECT item_description, quantity, unit_price, amount FROM invoice_items WHERE invoice_id = ?");
        if ($stmt_items) {
            $stmt_items->bind_param("i", $invoice_row['invoice_id']);
            $stmt_items->execute();
            $result_items = $stmt_items->get_result();
            $invoice_row['items'] = [];
            while($item_row = $result_items->fetch_assoc()){
                $invoice_row['items'][] = $item_row;
            }
            $stmt_items->close();
        } else {
             error_log("Lỗi chuẩn bị lấy items cho invoice ID " . $invoice_row['invoice_id'] . ": " . $conn->error);
             $invoice_row['items'] = [];
        }
        $all_invoices[] = $invoice_row;
    }
    $stmt_invoices->close();
} else {
    $error_message .= " Lỗi khi lấy danh sách hóa đơn: " . $conn->error;
}

if (isset($_SESSION['message_redirect'])) {
    $message = htmlspecialchars($_SESSION['message_redirect']);
    unset($_SESSION['message_redirect']);
}
if (isset($_SESSION['error_message_redirect'])) {
    $error_message = htmlspecialchars($_SESSION['error_message_redirect']);
    unset($_SESSION['error_message_redirect']);
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hóa đơn của bạn - <?php echo htmlspecialchars($tenant_full_name); ?></title>
    <link rel="stylesheet" href="css/tenant_style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <style>
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background-color: #f4f7f6; color: #333; line-height: 1.6; margin: 0; display: flex; }
        .tenant-sidebar { width: 260px; background-color: #34495e; color: #ecf0f1; padding: 25px 0; height: 100vh; position: fixed; overflow-y: auto; }
        .tenant-sidebar .profile-info { text-align: center; padding: 0 20px 20px 20px; border-bottom: 1px solid #4a627a; margin-bottom: 20px; }
        /* Bỏ CSS cho avatar img */
        .tenant-sidebar .profile-info h3 { margin: 0; font-size: 1.2em; color: #fff; padding-top: 15px; /* Thêm padding nếu không có avatar */ }
        .tenant-sidebar nav a { display: block; color: #ecf0f1; padding: 13px 25px; text-decoration: none; font-size: 0.95em; transition: background-color 0.3s ease, padding-left 0.3s ease; border-left: 4px solid transparent; }
        .tenant-sidebar nav a i { margin-right: 12px; width: 20px; text-align: center; }
        .tenant-sidebar nav a:hover, .tenant-sidebar nav a.active { background-color: #4a627a; color: #fff; border-left-color: #3498db; padding-left: 30px; }
        .tenant-main-content { margin-left: 260px; padding: 30px; width: calc(100% - 260px); overflow-y: auto; }
        .tenant-header { background-color: #fff; padding: 20px 30px; margin-bottom: 30px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.07); display: flex; justify-content: space-between; align-items: center; }
        .tenant-header h1 { margin: 0; font-size: 1.8em; color: #2c3e50; }
        .tenant-header .logout-link { color: #e74c3c; text-decoration: none; font-weight: bold; }
        .tenant-header .logout-link:hover { text-decoration: underline; }

        .invoices-section { background-color: #fff; padding: 25px; margin-bottom: 25px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); }
        .invoices-section h2 { margin-top: 0; margin-bottom: 20px; color: #34495e; font-size: 1.6em; border-bottom: 1px solid #ecf0f1; padding-bottom: 10px; }
        .invoices-section h2 i { margin-right: 10px; color: #3498db; }

        .invoice-card { border: 1px solid #e0e0e0; border-radius: 8px; margin-bottom: 20px; background-color: #fdfdfd; box-shadow: 0 1px 3px rgba(0,0,0,0.05); }
        .invoice-card-header { display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid #eee; padding: 15px 20px; }
        .invoice-card-header h3 { margin: 0; font-size: 1.15em; color: #2c3e50; }
        .invoice-status { padding: 5px 10px; border-radius: 15px; font-size: 0.85em; font-weight: bold; color: white; min-width: 110px; text-align: center; }
        .status-unpaid { background-color: #f39c12; }
        .status-paid { background-color: #2ecc71; }
        .status-partially_paid { background-color: #e67e22; }
        .status-overdue { background-color: #e74c3c; }
        .status-cancelled { background-color: #95a5a6; text-decoration: line-through; }
        .status-payment_pending_confirmation { background-color: #3498db; } /* Màu cho chờ xác nhận */


        .invoice-card-body { padding: 15px 20px; }
        .invoice-card-body p { margin: 0 0 8px 0; font-size: 0.95em; }
        .invoice-card-body strong { color: #555; min-width: 120px; display: inline-block; }
        .invoice-items-table { width: 100%; margin-top: 10px; border-collapse: collapse; font-size: 0.9em; }
        .invoice-items-table th, .invoice-items-table td { border: 1px solid #eee; padding: 8px; text-align: left; }
        .invoice-items-table th { background-color: #f9f9f9; font-weight: 600; }
        .invoice-items-table td:nth-child(3), .invoice-items-table td:nth-child(4) { text-align: right; }

        .invoice-summary { margin-top: 15px; padding-top: 15px; border-top: 1px solid #eee; }
        .invoice-summary p { text-align: right; margin-bottom: 5px; font-size: 1em;}
        .invoice-summary strong.total { font-size: 1.1em; color: #c0392b; }

        .payment-form-section { margin-top: 20px; padding-top: 20px; border-top: 1px dashed #ccc; }
        .payment-form-section h4 { margin-top: 0; margin-bottom: 10px; font-size: 1.1em; color: #34495e; }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; margin-bottom: 5px; font-weight: bold; }
        .form-group input[type="date"], .form-group input[type="number"], .form-group input[type="text"], .form-group textarea {
            width: 100%; padding: 8px; border: 1px solid #ccc; border-radius: 4px; box-sizing: border-box;
        }
         .form-group textarea { min-height: 60px; }

        .btn { padding: 8px 15px; text-decoration: none; border-radius: 5px; font-size: 0.9em; transition: opacity 0.2s; border: none; cursor: pointer; margin-left: 10px; }
        .btn-primary { background-color: #3498db; color: white; }
        .btn-success { background-color: #27ae60; color: white; }
        .btn:hover { opacity: 0.85; }

        .message.success { background-color: #d4edda; color: #155724; padding: 10px; margin-bottom: 15px; border-radius: 5px; border: 1px solid #c3e6cb;}
        .message.error { background-color: #f8d7da; color: #721c24; padding: 10px; margin-bottom: 15px; border-radius: 5px; border: 1px solid #f5c6cb;}
        .no-data { color: #7f8c8d; font-style: italic; text-align: center; padding: 20px; }
    </style>
</head>
<body>
    <div class="tenant-sidebar">
        <div class="profile-info">
            <!-- Avatar đã được bỏ -->
            <h3><?php echo htmlspecialchars($tenant_full_name); ?></h3>
        </div>
        <nav>
            <a href="tenant_dashboard.php" class="active"><i class="fas fa-file-invoice-dollar"></i> Hóa đơn của tôi</a>
            <a href="tenant_my_profile.php"><i class="fas fa-user-edit"></i> Thông tin cá nhân</a>
            <a href="tenant_my_contracts.php"><i class="fas fa-file-contract"></i> Hợp đồng của tôi</a>
            <a href="tenant_submit_request.php"><i class="fas fa-tools"></i> Gửi Yêu cầu Sửa chữa</a>
            <a href="tenant_notifications.php"><i class="fas fa-bell"></i> Thông báo</a>
            <a href="logout.php"><i class="fas fa-sign-out-alt"></i> Đăng xuất</a>
        </nav>
    </div>

    <div class="tenant-main-content">
        <div class="tenant-header">
            <h1>Xin chào, <?php echo htmlspecialchars($tenant_full_name); ?>!</h1>
            <a href="logout.php" class="logout-link"><i class="fas fa-sign-out-alt"></i> Đăng xuất</a>
        </div>

        <?php if ($message): ?>
            <div class="message success"><?php echo $message; ?></div>
        <?php endif; ?>
        <?php if ($error_message): ?>
            <div class="message error"><?php echo $error_message; ?></div>
        <?php endif; ?>

        <div class="invoices-section">
            <h2><i class="fas fa-receipt"></i> Danh sách Hóa đơn</h2>
            <?php if (!empty($all_invoices)): ?>
                <?php foreach ($all_invoices as $invoice):
                    $remaining_amount = $invoice['total_amount'] - $invoice['amount_paid'];
                ?>
                <div class="invoice-card">
                    <div class="invoice-card-header">
                        <h3>Hóa đơn #<?php echo $invoice['invoice_id']; ?> - P.<?php echo htmlspecialchars($invoice['room_number']); ?> (<?php echo htmlspecialchars($invoice['building_name']); ?>)</h3>
                        <span class="invoice-status status-<?php echo str_replace('_', '-', $invoice['status']); ?>">
                            <?php
                                switch ($invoice['status']) {
                                    case 'unpaid': echo 'Chưa thanh toán'; break;
                                    case 'paid': echo 'Đã thanh toán'; break;
                                    case 'partially_paid': echo 'TT một phần'; break;
                                    case 'overdue': echo 'Quá hạn'; break;
                                    case 'cancelled': echo 'Đã hủy'; break;
                                    // case 'payment_pending_confirmation': echo 'Chờ xác nhận TT'; break; // Nếu bạn thêm trạng thái này
                                    default: echo htmlspecialchars($invoice['status']);
                                }
                            ?>
                        </span>
                    </div>
                    <div class="invoice-card-body">
                        <p><strong>Ngày lập:</strong> <?php echo date("d/m/Y", strtotime($invoice['invoice_date'])); ?></p>
                        <p><strong>Hạn thanh toán:</strong> <strong style="<?php echo ($invoice['status'] == 'overdue' && $remaining_amount > 0) ? 'color:red;' : ''; ?>"><?php echo date("d/m/Y", strtotime($invoice['due_date'])); ?></strong></p>

                        <h4>Chi tiết các mục:</h4>
                        <?php if (!empty($invoice['items'])): ?>
                        <table class="invoice-items-table">
                            <thead>
                                <tr>
                                    <th>Mô tả</th>
                                    <th style="text-align:right;">Số lượng</th>
                                    <th style="text-align:right;">Đơn giá</th>
                                    <th style="text-align:right;">Thành tiền</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($invoice['items'] as $item): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($item['item_description']); ?></td>
                                    <td style="text-align:right;"><?php echo number_format($item['quantity'], 2, ',', '.'); ?></td>
                                    <td style="text-align:right;"><?php echo number_format($item['unit_price'], 0, ',', '.'); ?></td>
                                    <td style="text-align:right;"><?php echo number_format($item['amount'], 0, ',', '.'); ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                        <?php else: ?>
                        <p class="no-data">Không có chi tiết mục cho hóa đơn này.</p>
                        <?php endif; ?>

                        <div class="invoice-summary">
                            <p><strong>Tổng cộng:</strong> <?php echo number_format($invoice['total_amount'], 0, ',', '.'); ?> VNĐ</p>
                            <p><strong>Đã thanh toán:</strong> <?php echo number_format($invoice['amount_paid'], 0, ',', '.'); ?> VNĐ</p>
                            <?php if ($remaining_amount > 0 && $invoice['status'] != 'paid' && $invoice['status'] != 'cancelled'): ?>
                                <p><strong class="total">Cần thanh toán: <?php echo number_format($remaining_amount, 0, ',', '.'); ?> VNĐ</strong></p>
                            <?php elseif ($invoice['status'] == 'paid'): ?>
                                <p><strong style="color:green;">Đã thanh toán đủ</strong></p>
                            <?php endif; ?>
                        </div>

                        <?php if (!empty($invoice['invoice_main_notes'])): ?>
                            <p style="margin-top:10px;"><strong>Ghi chú từ quản lý:</strong><br><?php echo nl2br(htmlspecialchars($invoice['invoice_main_notes'])); ?></p>
                        <?php endif; ?>

                        <?php if ($invoice['status'] == 'unpaid' || $invoice['status'] == 'overdue' || $invoice['status'] == 'partially_paid'): ?>
                        <div class="payment-form-section">
                            <h4>Báo đã thanh toán cho hóa đơn này:</h4>
                            <form action="tenant_dashboard.php" method="post">
                                <input type="hidden" name="action_type" value="tenant_report_payment">
                                <input type="hidden" name="invoice_id_reported" value="<?php echo $invoice['invoice_id']; ?>">
                                <div class="form-group">
                                    <label for="amount_reported_<?php echo $invoice['invoice_id']; ?>">Số tiền đã thanh toán (*):</label>
                                    <input type="number" id="amount_reported_<?php echo $invoice['invoice_id']; ?>" name="amount_reported" value="<?php echo $remaining_amount > 0 ? $remaining_amount : ''; ?>" min="1000" step="1000" required>
                                </div>
                                <div class="form-group">
                                    <label for="payment_date_reported_<?php echo $invoice['invoice_id']; ?>">Ngày thanh toán (*):</label>
                                    <input type="date" id="payment_date_reported_<?php echo $invoice['invoice_id']; ?>" name="payment_date_reported" value="<?php echo date('Y-m-d'); ?>" required>
                                </div>
                                <div class="form-group">
                                    <label for="payment_method_reported_<?php echo $invoice['invoice_id']; ?>">Phương thức thanh toán:</label>
                                    <input type="text" id="payment_method_reported_<?php echo $invoice['invoice_id']; ?>" name="payment_method_reported" placeholder="VD: Chuyển khoản Vietcombank, Momo...">
                                </div>
                                 <div class="form-group">
                                    <label for="payment_notes_reported_<?php echo $invoice['invoice_id']; ?>">Ghi chú (Số tài khoản, nội dung CK,...):</label>
                                    <textarea id="payment_notes_reported_<?php echo $invoice['invoice_id']; ?>" name="payment_notes_reported" placeholder="Ghi rõ thông tin để quản lý dễ đối soát"></textarea>
                                </div>
                                <button type="submit" class="btn btn-success"><i class="fas fa-paper-plane"></i> Gửi thông tin thanh toán</button>
                            </form>
                        </div>
                        <?php endif; ?>

                    </div>
                </div>
                <?php endforeach; ?>
            <?php else: ?>
            <p class="no-data">Bạn không có hóa đơn nào.</p>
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
            if (currentPath === 'tenant_dashboard.php' || currentPath === '') {
                 const dashboardLink = document.querySelector('.tenant-sidebar nav a[href="tenant_dashboard.php"]');
                 if(dashboardLink) dashboardLink.classList.add('active');
            }
        });
    </script>
</body>
</html>