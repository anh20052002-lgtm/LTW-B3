<?php
require_once __DIR__ . '/config.php';

requireAdmin();

if (isset($_GET['ajax']) || isset($_POST['ajax'])) {
    $ajaxModule = $_GET['ajax'] ?? $_POST['ajax'] ?? '';
    $action = $_GET['action'] ?? $_POST['action'] ?? 'list';

    try {
        if ($ajaxModule === 'requests' || $ajaxModule === 'customers') {
            $requests = $ajaxModule === 'requests';
            $noun = $requests ? 'yêu cầu' : 'khách hàng';
            switch ($action) {
                case 'list':
                    $kw = trim($_GET['search'] ?? '');
                    $st = trim($_GET['status'] ?? '');
                    $customerId = $requests ? intval($_GET['customer_id'] ?? 0) : 0;
                    $sql = $requests
                        ? "SELECT id, tracking_code, full_name, phone, service, status, created_at FROM customer_requests WHERE 1=1"
                        : "SELECT id, full_name, phone, email, company, created_at FROM customers WHERE 1=1";
                    $params = [];
                    if ($kw !== '') {
                        $sql .= $requests
                            ? " AND (full_name LIKE :kw1 OR phone LIKE :kw2 OR tracking_code LIKE :kw3)"
                            : " AND (full_name LIKE :kw1 OR phone LIKE :kw2 OR email LIKE :kw3 OR company LIKE :kw4)";
                        $params['kw1'] = "%{$kw}%";
                        $params['kw2'] = "%{$kw}%";
                        $params['kw3'] = "%{$kw}%";
                        if (!$requests) $params['kw4'] = "%{$kw}%";
                    }
                    if ($requests && $st !== '' && $st !== 'all') {
                        $sql .= " AND status = :st";
                        $params['st'] = $st;
                    }
                    if ($customerId > 0) {
                        $sql .= " AND customer_id = :customer_id";
                        $params['customer_id'] = $customerId;
                    }
                    $sql .= " ORDER BY id DESC";
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute($params);
                    $items = $stmt->fetchAll();

                    foreach ($items as &$item) {
                        $item['formatted_date'] = formatDate($item['created_at']);
                        if ($requests) $item['status_badge'] = getStatusBadge($item['status']);
                    }
                    jsonResponse(true, 'Đã tải danh sách.', $items);
                    break;

                case 'get':
                    $id = intval($_GET['id'] ?? 0);
                    $stmt = $pdo->prepare($requests
                        ? "SELECT * FROM customer_requests WHERE id = ?"
                        : "SELECT * FROM customers WHERE id = ?");
                    $stmt->execute([$id]);
                    $record = $stmt->fetch();
                    if (!$record) jsonResponse(false, 'Dữ liệu không tồn tại hoặc đã được xóa.', null, 404);
                    $record['formatted_created'] = formatDateTime($record['created_at']);
                    $record['formatted_updated'] = formatDateTime($record['updated_at']);
                    if ($requests) $record['status_badge'] = getStatusBadge($record['status']);
                    if (!$requests) {
                        $stmt = $pdo->prepare('SELECT COUNT(*) FROM customer_requests WHERE customer_id = ?');
                        $stmt->execute([$id]);
                        $record['request_count'] = (int)$stmt->fetchColumn();
                    }
                    jsonResponse(true, 'Chi tiết ' . $noun, $record);
                    break;

                case 'create':
                    $fullName = trim($_POST['full_name'] ?? '');
                    $phone = canonicalPhone(trim($_POST['phone'] ?? ''));
                    $email = trim($_POST['email'] ?? '');

                    if (mb_strlen($fullName) < 2 || mb_strlen($fullName) > 100) jsonResponse(false, 'Họ tên cần từ 2 đến 100 ký tự.', null, 400);
                    if (!preg_match('/^0[35789][0-9]{8}$/D', $phone)) jsonResponse(false, 'Nhập số di động Việt Nam hợp lệ.', null, 400);
                    if ($email !== '' && (strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL))) jsonResponse(false, 'Email không hợp lệ.', null, 400);

                    if ($requests) {
                        $service = trim($_POST['service'] ?? '');
                        $message = trim($_POST['message'] ?? '');
                        $status = trim($_POST['status'] ?? 'new');
                        if ($status === '') $status = 'new';
                        $customerId = $_POST['customer_id'] ?? null;
                        if ($customerId === '') $customerId = null;

                        if (!isset(SERVICES[$service])) jsonResponse(false, 'Vui lòng chọn dịch vụ.', null, 400);
                        if (!isset(STATUSES[$status])) jsonResponse(false, 'Trạng thái không hợp lệ.', null, 400);
                        if (mb_strlen($message) < 10 || mb_strlen($message) > 5000) jsonResponse(false, 'Nội dung cần từ 10 đến 5.000 ký tự.', null, 400);
                        if ($customerId !== null) {
                            $customerId = ctype_digit($customerId) ? intval($customerId) : 0;
                            $check = $pdo->prepare("SELECT id FROM customers WHERE id = ?");
                            $check->execute([$customerId]);
                            if (!$check->fetchColumn()) jsonResponse(false, 'Khách hàng không tồn tại.', null, 400);
                        }

                        $code = 'NX-' . strtoupper(bin2hex(random_bytes(6)));
                        $stmt = $pdo->prepare('INSERT INTO customer_requests
                            (tracking_code, customer_id, full_name, phone, email, service, message, status)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
                        $stmt->execute([$code, $customerId, $fullName, $phone, $email, $service, $message, $status]);
                    } else {
                        $company = trim($_POST['company'] ?? '');
                        $notes = trim($_POST['notes'] ?? '');
                        if (mb_strlen($company) > 190) jsonResponse(false, 'Tên công ty tối đa 190 ký tự.', null, 400);
                        if (mb_strlen($notes) > 3000) jsonResponse(false, 'Ghi chú tối đa 3.000 ký tự.', null, 400);

                        $stmt = $pdo->prepare("INSERT INTO customers (full_name, phone, email, company, notes) VALUES (?, ?, ?, ?, ?)");
                        $stmt->execute([$fullName, $phone, $email, $company, $notes]);
                    }
                    jsonResponse(true, 'Đã thêm ' . $noun . '.');
                    break;

                case 'update':
                    $id = intval($_POST['id'] ?? 0);
                    if ($id <= 0 || !ctype_digit($_POST['id'])) jsonResponse(false, 'Mã không hợp lệ.', null, 400);
                    $fullName = trim($_POST['full_name'] ?? '');
                    $phone = canonicalPhone(trim($_POST['phone'] ?? ''));
                    $email = trim($_POST['email'] ?? '');

                    if (mb_strlen($fullName) < 2 || mb_strlen($fullName) > 100) jsonResponse(false, 'Họ tên cần từ 2 đến 100 ký tự.', null, 400);
                    if (!preg_match('/^0[35789][0-9]{8}$/D', $phone)) jsonResponse(false, 'Nhập số di động Việt Nam hợp lệ.', null, 400);
                    if ($email !== '' && (strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL))) jsonResponse(false, 'Email không hợp lệ.', null, 400);

                    if ($requests) {
                        $service = trim($_POST['service'] ?? '');
                        $message = trim($_POST['message'] ?? '');
                        $status = trim($_POST['status'] ?? 'new');
                        if ($status === '') $status = 'new';
                        $customerId = $_POST['customer_id'] ?? null;
                        if ($customerId === '') $customerId = null;

                        if (!isset(SERVICES[$service])) jsonResponse(false, 'Vui lòng chọn dịch vụ.', null, 400);
                        if (!isset(STATUSES[$status])) jsonResponse(false, 'Trạng thái không hợp lệ.', null, 400);
                        if (mb_strlen($message) < 10 || mb_strlen($message) > 5000) jsonResponse(false, 'Nội dung cần từ 10 đến 5.000 ký tự.', null, 400);
                        if ($customerId !== null) {
                            $customerId = ctype_digit($customerId) ? intval($customerId) : 0;
                            $check = $pdo->prepare("SELECT id FROM customers WHERE id = ?");
                            $check->execute([$customerId]);
                            if (!$check->fetchColumn()) jsonResponse(false, 'Khách hàng không tồn tại.', null, 400);
                        }

                        // Thiếu trường customer_id thì giữ hồ sơ cũ. Giá trị trống sẽ gỡ liên kết.
                        $link = isset($_POST['customer_id']) ? 1 : 0;
                        $stmt = $pdo->prepare('UPDATE customer_requests SET customer_id = IF(?, ?, customer_id), full_name = ?, phone = ?,
                            email = ?, service = ?, message = ?, status = ?, updated_at = NOW() WHERE id = ?');
                        $stmt->execute([$link, $customerId, $fullName, $phone, $email, $service, $message, $status, $id]);
                    } else {
                        $company = trim($_POST['company'] ?? '');
                        $notes = trim($_POST['notes'] ?? '');
                        if (mb_strlen($company) > 190) jsonResponse(false, 'Tên công ty tối đa 190 ký tự.', null, 400);
                        if (mb_strlen($notes) > 3000) jsonResponse(false, 'Ghi chú tối đa 3.000 ký tự.', null, 400);

                        $stmt = $pdo->prepare('UPDATE customers SET full_name = ?, phone = ?, email = ?,
                            company = ?, notes = ?, updated_at = NOW() WHERE id = ?');
                        $stmt->execute([$fullName, $phone, $email, $company, $notes, $id]);
                    }
                    jsonResponse(true, 'Đã cập nhật ' . $noun . '.');
                    break;

                case 'delete':
                    $id = intval($_POST['id'] ?? 0);
                    if ($id <= 0 || !ctype_digit($_POST['id'])) jsonResponse(false, 'Mã không hợp lệ.', null, 400);
                    $stmt = $pdo->prepare($requests
                        ? "DELETE FROM customer_requests WHERE id = ?"
                        : "DELETE FROM customers WHERE id = ?");
                    $stmt->execute([$id]);
                    jsonResponse(true, 'Đã xóa ' . $noun . '.');
                    break;
            }
        } else {
            jsonResponse(false, 'Không tìm thấy chức năng.', null, 404);
        }

        // Chỉ yêu cầu tư vấn có thao tác đổi trạng thái.
        if ($ajaxModule === 'requests' && $action === 'status') {
            $id = intval($_POST['id'] ?? 0);
            if ($id <= 0 || !ctype_digit($_POST['id'])) jsonResponse(false, 'Mã không hợp lệ.', null, 400);
            $status = trim($_POST['status'] ?? '');
            if (!isset(STATUSES[$status])) jsonResponse(false, 'Trạng thái không hợp lệ.', null, 400);
            $stmt = $pdo->prepare('UPDATE customer_requests SET status = ?, updated_at = NOW() WHERE id = ?');
            $stmt->execute([$status, $id]);
            jsonResponse(true, 'Đã cập nhật trạng thái xử lý.', ['badge' => getStatusBadge($status), 'updated' => date('d/m/Y H:i')]);
        }
        jsonResponse(false, 'Thao tác không hợp lệ.', null, 400);
    } catch (PDOException $e) {
        jsonResponse(false, 'Lỗi cơ sở dữ liệu.', null, 500);
    }
}

$tab = $_GET['tab'] ?? 'requests';
if ($tab !== 'requests' && $tab !== 'customers') {
    http_response_code(404);
    exit('Không tìm thấy trang quản trị.');
}
$requests = $tab === 'requests';
$noun = $requests ? 'yêu cầu' : 'khách hàng';
$customerId = $requests ? intval($_GET['customer_id'] ?? 0) : 0;
if ($requests) {
    $customers = $pdo->query("SELECT id, full_name, phone FROM customers ORDER BY full_name, id")->fetchAll();
    $counts['new'] = $pdo->query("SELECT COUNT(*) FROM customer_requests WHERE status = 'new'")->fetchColumn();
    $counts['processing'] = $pdo->query("SELECT COUNT(*) FROM customer_requests WHERE status = 'processing'")->fetchColumn();
    $counts['completed'] = $pdo->query("SELECT COUNT(*) FROM customer_requests WHERE status = 'completed'")->fetchColumn();
}

$sql = $requests
    ? 'SELECT id, tracking_code, full_name, phone, service, status, created_at FROM customer_requests'
    : 'SELECT id, full_name, phone, email, company, created_at FROM customers';
if ($customerId > 0) $sql .= " WHERE customer_id = $customerId";
$statement = $pdo->query($sql . " ORDER BY id DESC");
$items = $statement->fetchAll();

$title = $requests ? 'Yêu cầu tư vấn' : 'Khách hàng';
$hint = $requests ? 'Tên, số điện thoại hoặc mã yêu cầu…' : 'Tên, số điện thoại, email hoặc công ty…';

?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?php echo $title; ?> · Nexa CRM</title>
    <link rel="icon" href="data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCA2NCA2NCI+PHJlY3Qgd2lkdGg9IjY0IiBoZWlnaHQ9IjY0IiByeD0iMTYiIGZpbGw9IiMyNTYzZWIiLz48cGF0aCBkPSJNMTggNDZWMjBoOWwxMCAxNVYyMGg5djI2aC05TDI3IDMxdjE1eiIgZmlsbD0iI2ZmZiIvPjwvc3ZnPgo=" type="image/svg+xml">
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/admin.css">
</head>
<body class="admin-page" data-page="<?php echo $tab; ?>">

<div class="admin-layout">
    <aside class="admin-sidebar offcanvas-lg offcanvas-start" id="adminSidebar" tabindex="-1" aria-label="Quản trị">
        <div class="sidebar-header d-flex justify-content-between align-items-center">
            <a href="admin.php" class="sidebar-logo">
                <i class="bi bi-intersect"></i> Nexa CRM <span>Admin</span>
            </a>
            <button type="button" class="btn-close btn-close-white d-lg-none" data-bs-dismiss="offcanvas" data-bs-target="#adminSidebar" aria-label="Đóng"></button>
        </div>
        <nav class="sidebar-nav">
            <div class="sidebar-title">Quản trị cốt lõi</div>
            <ul class="sidebar-menu">
                <li>
                    <a href="admin.php?tab=requests" class="<?php echo $tab === 'requests' ? 'active' : ''; ?>">
                        <i class="bi bi-chat-square-text"></i> Yêu cầu tư vấn
                    </a>
                </li>
                <li>
                    <a href="admin.php?tab=customers" class="<?php echo $tab === 'customers' ? 'active' : ''; ?>">
                        <i class="bi bi-people"></i> Khách hàng
                    </a>
                </li>
            </ul>

            <div class="sidebar-title" style="margin-top: 20px;">Lối tắt</div>
            <ul class="sidebar-menu">
                <li><a href="index.php" target="_blank" rel="noopener"><i class="bi bi-globe"></i> Trang chủ khách</a></li>
                <li><a href="login.php?action=logout"><i class="bi bi-box-arrow-right"></i> Đăng xuất</a></li>
            </ul>
        </nav>
        <div class="sidebar-footer">
            <div class="sidebar-user">
                <div class="user-avatar-small"><?php echo clean(mb_strtoupper(mb_substr($_SESSION['full_name'], 0, 1))); ?></div>
                <div class="user-info-text">
                    <div class="name"><?php echo htmlspecialchars($_SESSION['full_name']); ?></div>
                    <div class="role"><i class="bi bi-circle-fill" style="font-size: 8px; color: #10b981;"></i> Quản trị viên</div>
                </div>
            </div>
        </div>
    </aside>

    <div class="admin-main">
        <header class="admin-topbar">
            <div class="topbar-title">
                <button type="button" class="btn d-lg-none" data-bs-toggle="offcanvas" data-bs-target="#adminSidebar" aria-label="Mở menu"><i class="bi bi-list"></i></button>
                <h2><?php echo $title; ?></h2>
            </div>
            <div class="topbar-actions">
                <a href="index.php" target="_blank" rel="noopener" class="btn btn-sm btn-outline-light d-none d-md-inline-flex" style="color: var(--primary); border: 1px solid #cbd5e1;">
                    <i class="bi bi-box-arrow-up-right"></i> Xem Web Khách
                </a>
                <a data-logout href="login.php?action=logout" class="btn btn-sm btn-danger">
                    <i class="bi bi-box-arrow-right"></i> Đăng xuất
                </a>
            </div>
        </header>

        <main class="admin-content">

            <?php if ($tab === 'requests'): ?>
                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="stat-data">
                            <h3 data-count="new"><?php echo $counts['new']; ?></h3>
                            <p>Mới</p>
                        </div>
                        <div class="stat-icon icon-emerald"><i class="bi bi-envelope"></i></div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-data">
                            <h3 data-count="processing"><?php echo $counts['processing']; ?></h3>
                            <p>Đang xử lý</p>
                        </div>
                        <div class="stat-icon icon-amber"><i class="bi bi-hourglass-split"></i></div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-data">
                            <h3 data-count="completed"><?php echo $counts['completed']; ?></h3>
                            <p>Hoàn thành</p>
                        </div>
                        <div class="stat-icon icon-purple"><i class="bi bi-check-circle"></i></div>
                    </div>
                </div>
            <?php endif; ?>

            <div class="toolbar-card">
                <div class="toolbar-search">
                    <div class="search-input-wrap">
                        <i class="bi bi-search search-icon"></i>
                        <input type="search" id="searchInput" placeholder="<?php echo $hint; ?>" aria-label="Tìm kiếm" autocomplete="off">
                    </div>
                </div>
                <div class="toolbar-filters">
                    <?php if ($requests): ?>
                    <select id="statusFilter" title="Lọc theo trạng thái">
                        <option value="all">Tất cả trạng thái</option>
                        <option value="new">Mới</option>
                        <option value="processing">Đang xử lý</option>
                        <option value="completed">Hoàn thành</option>
                    </select>
                    <?php endif; ?>
                    <button type="button" class="btn btn-primary" id="addRecord">
                        <i class="bi bi-plus-lg"></i> Thêm <?php echo $noun; ?>
                    </button>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h3><i class="bi bi-list-check" style="color: var(--primary);"></i> Danh sách <?php echo $noun; ?></h3>
                    <span style="font-size: 13px; color: var(--gray-600);">Hiển thị <strong id="recordCount"><?php echo count($items); ?></strong> <?php echo $noun; ?></span>
                </div>
                <?php if ($customerId > 0): ?>
                    <p class="px-4 mb-2">Hồ sơ KH-<?php echo sprintf('%04d', $customerId); ?> ·
                        <a href="admin.php">Xem tất cả yêu cầu</a>
                    </p>
                <?php endif; ?>
                <div class="card-body" style="padding: 0;">
                    <div class="table-responsive">
                        <table class="table" id="recordsTable">
                            <thead>
                                <tr>
                                <?php if ($requests): ?>
                                    <th>Mã yêu cầu</th><th>Khách hàng</th><th>Dịch vụ</th><th>Trạng thái</th><th>Ngày gửi</th>
                                <?php else: ?>
                                    <th>Khách hàng</th><th>Liên hệ</th><th>Công ty</th><th>Ngày tạo</th>
                                <?php endif; ?>
                                <th style="width: 140px; text-align: center;">Thao tác</th>
                                </tr>
                            </thead>
                            <tbody id="recordsBody">
                                <?php if (!$items): ?>
                                    <tr><td colspan="<?php echo $requests ? 6 : 5; ?>"><div class="empty-state" style="text-align: center; padding: 35px; color: #64748b;">Chưa có <?php echo $noun; ?> phù hợp.</div></td></tr>
                                <?php endif; ?>
                                <?php foreach ($items as $row):
                                    $id = (int)$row['id'];
                                    $customerName = $row['full_name'];
                                ?>
                                    <tr id="record-row-<?php echo $id; ?>">
                                        <?php if ($requests): ?><td><span class="tracking-code" style="font-weight:600;"><?php echo htmlspecialchars($row['tracking_code']); ?></span></td><?php endif; ?>
                                        <td>
                                            <button type="button" class="btn btn-link text-start p-0 text-decoration-none" onclick="openRecord(<?php echo $id; ?>)" data-action="view" aria-label="Mở chi tiết <?php echo clean($customerName); ?>">
                                                <span><strong><?php echo clean($customerName); ?></strong><small><?php echo $requests ? htmlspecialchars($row['phone']) : 'KH-' . sprintf('%04d', $id); ?></small></span>
                                            </button>
                                        </td>
                                        <?php if ($requests): ?>
                                            <td><?php echo htmlspecialchars(SERVICES[$row['service']] ?? $row['service']); ?></td>
                                            <td id="status-cell-<?php echo $id; ?>"><?php echo getStatusBadge($row['status']); ?></td>
                                        <?php else: ?>
                                            <td><?php echo htmlspecialchars($row['phone']); ?><span class="cell-subline"><?php echo htmlspecialchars($row['email'] ?: 'Chưa có email'); ?></span></td>
                                            <td><?php echo htmlspecialchars($row['company'] ?: '—'); ?></td>
                                        <?php endif; ?>
                                        <td class="table-date"><?php echo formatDate($row['created_at']); ?></td>
                                        <td>
                                            <div class="action-btns row-actions">
                                                <button type="button" class="btn-action btn-action-view" onclick="openRecord(<?php echo $id; ?>)" data-action="view" aria-label="Xem <?php echo clean($customerName); ?>"><i class="bi bi-eye" aria-hidden="true"></i><span>Xem</span></button>
                                                <button type="button" class="btn-action btn-action-edit" onclick="editRecord(<?php echo $id; ?>)" data-action="edit" aria-label="Sửa <?php echo clean($customerName); ?>"><i class="bi bi-pencil" aria-hidden="true"></i><span>Sửa</span></button>
                                                <button type="button" class="btn-action btn-action-delete" onclick="deleteRecord(<?php echo $id; ?>, this.dataset.name)" data-action="delete" data-name="<?php echo clean($customerName); ?>" aria-label="Xóa <?php echo clean($customerName); ?>"><i class="bi bi-trash3" aria-hidden="true"></i><span>Xóa</span></button>
                                            </div></td></tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Thêm và sửa dùng chung một form cho mỗi bảng. -->
            <div class="modal" id="recordModal" tabindex="-1" aria-labelledby="recordModalTitle">
                <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable" style="max-width: 660px;">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h2 class="modal-title" id="recordModalTitle">Thêm <?php echo $noun; ?> mới</h2>
                            <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Đóng"></button>
                        </div>
                        <form id="<?php echo $requests ? 'requestForm' : 'customerForm'; ?>" onsubmit="submitRecordForm(event)">
                            <input type="hidden" name="action" id="formAction" value="create">
                            <input type="hidden" name="id" id="<?php echo $requests ? 'requestId' : 'customerId'; ?>" value="">
                            <div class="modal-body">
                                <div id="formError" class="alert alert-danger small" data-form-error role="alert" hidden></div>
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label" for="fullName">Họ và tên <span style="color:red;">*</span></label>
                                        <input class="form-control" id="fullName" name="full_name" required maxlength="100" autocomplete="name">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label" for="phone">Số điện thoại <span style="color:red;">*</span></label>
                                        <input class="form-control" id="phone" name="phone" type="tel" required maxlength="20" autocomplete="tel">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label" for="email">Email <span style="font-weight:400; color:var(--gray-600);">(không bắt buộc)</span></label>
                                        <input class="form-control" id="email" name="email" type="email" maxlength="190" autocomplete="email">
                                    </div>
                                    <?php if ($requests): ?>
                                        <div class="col-md-6">
                                            <label class="form-label" for="customerId">Liên kết hồ sơ khách hàng</label>
                                            <select class="form-select" id="customerId" name="customer_id">
                                                <option value="">Không liên kết hồ sơ</option>
                                                <?php foreach ($customers as $customer): ?>
                                                    <option value="<?php echo (int)$customer['id']; ?>"><?php echo clean($customer['full_name']) . ' · ' . clean($customer['phone']); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label" for="service">Dịch vụ quan tâm <span style="color:red;">*</span></label>
                                            <select class="form-select" id="service" name="service" required>
                                                <option value="">Chọn dịch vụ</option>
                                                <?php foreach (SERVICES as $key => $label): ?>
                                                    <option value="<?php echo htmlspecialchars($key); ?>"><?php echo htmlspecialchars($label); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label" for="status">Trạng thái <span style="color:red;">*</span></label>
                                            <select class="form-select" id="status" name="status" required>
                                                <option value="new">Mới</option>
                                                <option value="processing">Đang xử lý</option>
                                                <option value="completed">Hoàn thành</option>
                                            </select>
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label" for="message">Nội dung cần tư vấn <span style="color:red;">*</span></label>
                                            <textarea class="form-control" name="message" id="message" rows="4" minlength="10" maxlength="5000" required placeholder="Mô tả nhu cầu hoặc thông tin cần trao đổi…"></textarea>
                                        </div>
                                    <?php else: ?>
                                        <div class="col-md-6">
                                            <label class="form-label" for="company">Công ty <span style="font-weight:400; color:var(--gray-600);">(không bắt buộc)</span></label>
                                            <input class="form-control" id="company" name="company" maxlength="190" autocomplete="organization">
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label" for="notes">Ghi chú</label>
                                            <textarea class="form-control" name="notes" id="notes" rows="4" maxlength="3000" placeholder="Thông tin cần lưu ý khi chăm sóc khách hàng…"></textarea>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button class="btn btn-light" type="button" data-bs-dismiss="modal">Hủy</button>
                                <button class="btn btn-primary" type="submit" id="saveRecord"><i class="bi bi-check2" aria-hidden="true"></i> Lưu <?php echo $noun; ?></button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            <div class="modal" id="detailModal" tabindex="-1" aria-labelledby="detailTitle" aria-hidden="true">
                <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h2 id="detailTitle" class="modal-title">Chi tiết <?php echo $noun; ?></h2>
                            <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Đóng"></button>
                        </div>
                        <div class="modal-body" id="detailBody"></div>
                        <div class="modal-footer">
                            <button class="btn btn-light" type="button" data-bs-dismiss="modal">Đóng</button>
                            <button class="btn btn-primary" type="button" id="editFromDetail"><i class="bi bi-pencil" aria-hidden="true"></i> Chỉnh sửa</button>
                        </div>
                    </div>
                </div>
            </div>
            <?php if ($requests): ?>
                <template id="statusTemplate">
                    <form id="statusForm" onsubmit="event.preventDefault(); updateRequestStatus(selected.id, this.status.value)" class="status-update-row">
                        <label class="form-label" for="quickStatus">Cập nhật tiến độ</label>
                        <select id="quickStatus" name="status" class="form-select">
                            <?php foreach (STATUSES as $key => $label): ?>
                                <option value="<?php echo htmlspecialchars($key); ?>"><?php echo htmlspecialchars($label); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="btn btn-primary">Cập nhật</button>
                        <p class="status-success" id="statusSuccess" role="status" hidden></p>
                    </form>
                </template>
            <?php endif; ?>
            <div class="modal" id="deleteModal" tabindex="-1" aria-labelledby="deleteTitle" aria-describedby="deleteDescription" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered modal-sm">
                    <div class="modal-content">
                        <div class="modal-body p-4">
                            <div class="delete-symbol"><i class="bi bi-trash3" aria-hidden="true"></i>
                            </div>
                            <h2 class="h5 mt-3" id="deleteTitle">Xóa <?php echo $noun; ?>?</h2>
                            <p class="text-secondary small" id="deleteDescription">Thao tác sẽ xóa dữ liệu khỏi hệ thống. Bạn không thể hoàn tác.</p>
                            <p id="deleteTarget" class="delete-target"></p>
                            <div class="alert alert-danger small" id="deleteError" role="alert" hidden></div>
                            <div class="d-flex gap-2 mt-4">
                                <button class="btn btn-light flex-fill" type="button" data-bs-dismiss="modal">Giữ lại</button>
                                <button class="btn btn-danger flex-fill" type="button" id="confirmDelete">Xóa dữ liệu</button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>
</div>

<div id="toastRegion" class="toast-container" aria-live="polite"></div>
<script src="assets/js/app.js"></script>
</body>
</html>
