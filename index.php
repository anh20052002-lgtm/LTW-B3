<?php
require_once __DIR__ . '/config.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_create'])) {
    $fullName = trim($_POST['full_name'] ?? '');
    $phone = canonicalPhone(trim($_POST['phone'] ?? ''));
    $email = trim($_POST['email'] ?? '');
    $service = trim($_POST['service'] ?? '');
    $message = trim($_POST['message'] ?? '');

    if (mb_strlen($fullName) < 2 || mb_strlen($fullName) > 100) jsonResponse(false, 'Họ tên cần từ 2 đến 100 ký tự.', null, 400);
    if (!preg_match('/^0[35789][0-9]{8}$/D', $phone)) jsonResponse(false, 'Nhập số di động Việt Nam hợp lệ.', null, 400);
    if ($email !== '' && (strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL))) jsonResponse(false, 'Email không hợp lệ.', null, 400);
    if (!isset(SERVICES[$service])) jsonResponse(false, 'Vui lòng chọn dịch vụ.', null, 400);
    if (mb_strlen($message) < 10 || mb_strlen($message) > 5000) jsonResponse(false, 'Nội dung cần từ 10 đến 5.000 ký tự.', null, 400);
    $code = 'NX-' . strtoupper(bin2hex(random_bytes(6)));
    $stmt = $pdo->prepare("INSERT INTO customer_requests (tracking_code, full_name, phone, email, service, message, status)
                           VALUES (?, ?, ?, ?, ?, ?, ?)");
    $stmt->execute([$code, $fullName, $phone, $email, $service, $message, 'new']);
    jsonResponse(true, 'Đã tiếp nhận yêu cầu tư vấn của bạn.', ['tracking_code' => $code]);
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ajax_lookup'])) {
    $code = strtoupper(trim(rawurldecode($_SERVER['HTTP_X_TRACKING_CODE'] ?? '')));
    $phone = canonicalPhone(trim(rawurldecode($_SERVER['HTTP_X_PHONE'] ?? '')));
    if (!preg_match('/^NX-[A-Z0-9]{12}$/D', $code)) {
        jsonResponse(false, 'Mã tra cứu có dạng NX- và 12 ký tự.', null, 400);
    }
    if (!preg_match('/^0[35789][0-9]{8}$/D', $phone)) jsonResponse(false, 'Nhập số điện thoại đã dùng khi gửi yêu cầu.', null, 400);
    $stmt = $pdo->prepare(
        'SELECT tracking_code, service, status, created_at, updated_at
         FROM customer_requests
         WHERE tracking_code = ? AND phone = ? LIMIT 1'
    );
    $stmt->execute([$code, $phone]);
    $row = $stmt->fetch();
    if (!$row) jsonResponse(false, 'Không tìm thấy yêu cầu khớp với mã và số điện thoại này.', null, 404);
    $row['formatted_created'] = formatDateTime($row['created_at']);
    $row['formatted_updated'] = formatDateTime($row['updated_at']);
    $row['status_badge'] = getStatusBadge($row['status']);
    jsonResponse(true, 'Đã tìm thấy yêu cầu.', $row);
}

$services = SERVICES;
$showDetail = isset($_GET['detail']);
$detail = trim(filter_input(INPUT_GET, 'detail') ?? '');
$selectedService = trim(filter_input(INPUT_GET, 'service') ?? '');
if (($showDetail && !isset($services[$detail])) || (isset($_GET['service']) && !isset($services[$selectedService]))) {
    http_response_code(404);
    exit('Không tìm thấy dịch vụ.');
}
$page = $showDetail ? 'services' : 'home';
$title = $showDetail ? $services[$detail] : 'Trang chủ';
$prefix = $showDetail ? 'index.php' : '';
$catalog = [
    'website' => ['window-sidebar', 'Giới thiệu sản phẩm và giúp khách hàng liên hệ dễ dàng.',
        'Giao diện trên điện thoại, bố cục trang và biểu mẫu liên hệ.', 'Mục tiêu, nội dung và website hiện tại.'],
    'crm' => ['people', 'Quản lý thông tin và theo dõi quá trình chăm sóc khách hàng.',
        'Hồ sơ, lịch sử trao đổi và quy trình xử lý yêu cầu.', 'Cách lưu dữ liệu và các bước chăm sóc khách hàng.'],
    'marketing' => ['bar-chart-line', 'Đưa sản phẩm đến đúng nhóm khách hàng.',
        'Kênh truyền thông, nội dung và đo lường kết quả.', 'Sản phẩm, khách hàng mục tiêu và ngân sách.'],
    'consulting' => ['diagram-3', 'Chọn công cụ số phù hợp với cách doanh nghiệp vận hành.',
        'Quy trình làm việc, công cụ và lộ trình triển khai.', 'Công việc tốn thời gian và các công cụ đang dùng.'],
];

$contact = [
    'email' => 'anh20052002@gmail.com',
    'phone' => '0947419301',
    'address' => 'Học viện Công nghệ Bưu chính Viễn thông, cơ sở Ngọc Trục'
];
$social = [
    'facebook_url' => 'https://www.facebook.com/hoang.n.anh.9693',
    'messenger_url' => 'https://m.me/hoang.n.anh.9693',
    'zalo_phone' => '0947419301',
    'zalo_url' => 'https://zalo.me/0947419301'
];

?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Nexa tư vấn website, CRM, marketing và chuyển đổi số.">
    <meta name="theme-color" content="#2563eb">
    <title><?php echo htmlspecialchars($title); ?> — Nexa</title>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCA2NCA2NCI+PHJlY3Qgd2lkdGg9IjY0IiBoZWlnaHQ9IjY0IiByeD0iMTYiIGZpbGw9IiMyNTYzZWIiLz48cGF0aCBkPSJNMTggNDZWMjBoOWwxMCAxNVYyMGg5djI2aC05TDI3IDMxdjE1eiIgZmlsbD0iI2ZmZiIvPjwvc3ZnPgo=">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body data-public-page="<?php echo $page; ?>">
    <a class="skip-link" href="#main-content">Chuyển đến nội dung</a>
    <header class="site-header">
        <nav class="navbar navbar-expand-xl container" aria-label="Điều hướng chính">
            <a class="brand navbar-brand" href="index.php" aria-label="Nexa — Trang chủ"><span class="brand-mark" aria-hidden="true"><i class="bi bi-intersect"></i></span>nexa<span class="brand-dot">.</span></a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#main-nav" aria-controls="main-nav" aria-expanded="false" aria-label="Mở menu điều hướng"><i class="bi bi-list" aria-hidden="true"></i></button>
            <div class="collapse navbar-collapse" id="main-nav">
                <ul class="navbar-nav mx-auto gap-xl-2">
                    <li class="nav-item"><a class="nav-link" href="<?php echo $prefix; ?>#trang-chu">Trang chủ</a></li>
                    <li class="nav-item"><a class="nav-link" href="<?php echo $prefix; ?>#gioi-thieu">Giới thiệu</a></li>
                    <li class="nav-item dropdown nav-dropdown">
                        <a class="nav-link<?php echo $showDetail ? ' active' : ''; ?>" href="<?php echo $prefix; ?>#dich-vu">Dịch vụ</a>
                        <button class="nav-disclosure dropdown-toggle" id="services-menu-toggle" type="button" data-bs-toggle="dropdown" data-bs-display="static" aria-expanded="false" aria-controls="services-menu" aria-label="Mở menu dịch vụ"><i class="bi bi-chevron-down" aria-hidden="true"></i></button>
                        <div class="dropdown-menu p-2" id="services-menu">
                                <?php foreach ($services as $id => $name): ?>
                                    <a class="dropdown-item" href="index.php?detail=<?php echo $id; ?>"><?php echo htmlspecialchars($name); ?></a>
                                <?php endforeach; ?>
                        </div>
                    </li>
                    <li class="nav-item dropdown nav-dropdown">
                        <a class="nav-link" href="<?php echo $prefix; ?>#tu-van">Tư vấn</a>
                        <button class="nav-disclosure dropdown-toggle" id="consultation-menu-toggle" type="button" data-bs-toggle="dropdown" data-bs-display="static" aria-expanded="false" aria-controls="consultation-menu" aria-label="Mở menu tư vấn"><i class="bi bi-chevron-down" aria-hidden="true"></i></button>
                        <div class="dropdown-menu p-2" id="consultation-menu">
                                <a class="dropdown-item" href="<?php echo $prefix; ?>#tu-van">Gửi yêu cầu</a>
                                <a class="dropdown-item" href="<?php echo $prefix; ?>#tra-cuu">Tra cứu</a>
                                <a class="dropdown-item" href="<?php echo $prefix; ?>#quy-trinh-tu-van">Quy trình tư vấn</a>
                        </div>
                    </li>
                    <li class="nav-item"><a class="nav-link" href="<?php echo $prefix; ?>#tra-cuu">Tra cứu</a></li>
                    <li class="nav-item"><a class="nav-link" href="<?php echo $prefix; ?>#lien-he">Liên hệ</a></li>
                </ul>
                <a class="btn btn-primary nav-cta" href="<?php echo $prefix; ?>#tu-van">Nhận tư vấn <i class="bi bi-arrow-up-right ms-2" aria-hidden="true"></i></a>
            </div></nav>
    </header>
    <main id="main-content">

        <?php if ($showDetail): ?>
            <section class="container py-5">
                <p class="eyebrow">NEXA</p>
                <h1 class="section-heading"><?php echo htmlspecialchars($title); ?></h1>
                <?php [$icon, $description, $topics, $prepare] = $catalog[$detail]; ?>
                <p class="lead"><?php echo htmlspecialchars($description); ?></p>
                <h2 class="h5">Nội dung tư vấn</h2><p><?php echo htmlspecialchars($topics); ?></p>
                <h2 class="h5">Thông tin cần chuẩn bị</h2><p><?php echo htmlspecialchars($prepare); ?></p>
                <a class="btn btn-primary" href="index.php?service=<?php echo $detail; ?>#tu-van">Nhận tư vấn</a>
                <a class="btn btn-light" href="<?php echo $prefix; ?>#dich-vu">Tất cả dịch vụ</a>
            </section>

        <?php else: ?>
            <section class="hero-section" id="trang-chu" aria-labelledby="hero-heading"><div class="container">
                    <div class="row align-items-center gy-5 gx-xl-5">
                        <div class="col-lg-6 hero-copy">
                            <p class="eyebrow"><span class="eyebrow-line" aria-hidden="true"></span> TƯ VẤN GIẢI PHÁP DOANH NGHIỆP</p>
                            <h1 id="hero-heading">Kết nối nhu cầu.<br> Cùng tìm hướng đi.</h1>
                            <p class="hero-description">Tư vấn website, CRM, marketing và chuyển đổi số. Chia sẻ nhu cầu, cùng Nexa tìm giải pháp phù hợp.</p>
                            <div class="d-flex flex-wrap gap-3 hero-actions">
                                <a class="btn btn-primary btn-lg" href="<?php echo $prefix; ?>#tu-van">Nhận tư vấn <i class="bi bi-arrow-up-right ms-2" aria-hidden="true"></i></a>
                                <a class="btn btn-light hero-secondary-link" href="<?php echo $prefix; ?>#dich-vu">Khám phá dịch vụ <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
                            </div>
                            <div class="hero-assurance"><span class="assurance-icon" aria-hidden="true"><i class="bi bi-shield-check"></i></span><span>Không cần tài khoản · Nhận mã để tra cứu tiến độ</span>
                            </div>
                        </div>
                        <div class="col-lg-6 hero-visual-column">
                            <figure class="home-team-visual">
                            <div class="home-team-frame">
                                <div class="home-team-image" role="img" aria-label="Ba chuyên viên trao đổi giải pháp bên máy tính trong không gian làm việc."></div>
                            </div>
                            </figure>
                            <nav class="home-team-services" aria-label="Chọn dịch vụ tư vấn">
                                <a href="index.php?service=website#tu-van" aria-label="Nhận tư vấn thiết kế website"><span>Website</span></a>
                                <a href="index.php?service=crm#tu-van" aria-label="Nhận tư vấn giải pháp CRM"><span>CRM</span></a>
                                <a href="index.php?service=marketing#tu-van" aria-label="Nhận tư vấn Digital Marketing"><span>Marketing</span></a>
                                <a href="index.php?service=consulting#tu-van" aria-label="Nhận tư vấn chuyển đổi số"><span>Chuyển đổi số</span></a>
                            </nav>
                        </div>
                    </div>
                </div>
            </section>

            <section id="dich-vu" class="section container">
                <h2 class="section-heading mb-4">Dịch vụ tư vấn</h2>
                <div class="service-grid catalog-grid">
                    <?php foreach ($services as $id => $name): ?>
                        <article class="service-card" data-service="<?php echo $id; ?>">
                            <span class="service-icon"><i class="bi bi-<?php echo $catalog[$id][0]; ?>"></i></span>
                            <h3><?php echo htmlspecialchars($name); ?></h3>
                            <p><?php echo htmlspecialchars($catalog[$id][1]); ?></p>
                            <div class="service-card-actions">
                                <a class="service-link" href="index.php?detail=<?php echo $id; ?>">Chi tiết</a>
                                <a class="service-consult" href="index.php?service=<?php echo $id; ?>#tu-van">Nhận tư vấn</a>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>

            <div id="gioi-thieu">
                <div class="container pt-5">
                    <h2 class="section-heading">Giới thiệu</h2>
                    <p>Nexa tư vấn giải pháp website, CRM, marketing và chuyển đổi số cho doanh nghiệp.</p>
                </div>
                <section class="section section-soft" id="quy-trinh-tu-van">
                    <div class="container">
                        <h2 class="section-heading mb-4">Quy trình tư vấn</h2>
                        <div class="process-grid process-four">
                            <article><span class="process-number">01</span><h3>Gửi yêu cầu</h3><p>Chọn dịch vụ và mô tả nhu cầu.</p></article>
                            <article><span class="process-number">02</span><h3>Nhận mã</h3><p>Lưu mã để tra cứu sau khi gửi.</p></article>
                            <article><span class="process-number">03</span><h3>Trao đổi</h3><p>Nexa liên hệ để tư vấn giải pháp.</p></article>
                            <article><span class="process-number">04</span><h3>Theo dõi</h3><p>Tra cứu bằng mã và số điện thoại.</p></article>
                        </div>
                        <a class="btn btn-primary mt-4" href="<?php echo $prefix; ?>#tu-van">Gửi yêu cầu tư vấn</a>
                        <a class="btn btn-light mt-4" href="<?php echo $prefix; ?>#tra-cuu">Tra cứu</a>
                    </div>
                </section>
            </div>

            <section class="section consultation-section consultation-page" id="tu-van" aria-labelledby="consultation-heading"><div class="container">
                    <div class="row gx-4 gy-5 gx-lg-5 align-items-start">
                        <div class="col-lg-5 consultation-copy">
                            <p class="eyebrow">GỬI YÊU CẦU TƯ VẤN</p>
                            <h2 class="section-heading" id="consultation-heading">Bước tiếp theo,<br> bắt đầu từ bạn.</h2>
                            <p class="section-description">Chia sẻ mục tiêu hoặc khó khăn hiện tại. Nexa sẽ liên hệ qua thông tin bạn cung cấp để trao đổi cụ thể.</p>
                            <ol class="consultation-steps">
                                <li><span>01</span><div><h3>Gửi nhu cầu</h3><p>Chọn dịch vụ và để lại thông tin liên hệ.</p></div></li>
                                <li><span>02</span><div><h3>Lưu mã yêu cầu</h3><p>Sao chép mã ngay khi gửi thành công.</p></div></li>
                                <li><span>03</span><div><h3>Theo dõi</h3><p>Tra cứu bằng mã và số điện thoại.</p></div></li>
                            </ol>
                            <div class="privacy-note"><i class="bi bi-shield-check" aria-hidden="true"></i>
                                <p>Thông tin của bạn được sử dụng để tiếp nhận và xử lý yêu cầu tư vấn.</p></div>
                        </div>
                        <div class="col-lg-7">
                            <div class="consultation-card">
                                <div class="form-heading"><span class="form-heading-icon" aria-hidden="true"><i class="bi bi-chat-left-text"></i></span>
                                    <div><h2>Bạn đang cần điều gì?</h2><p>Các trường có dấu <span class="required-mark">*</span> là bắt buộc.</p></div>
                                </div>
                                <div id="consultation-success" class="submission-success d-none" role="status" tabindex="-1">
                                    <div class="success-symbol" aria-hidden="true"><i class="bi bi-check-lg"></i>
                                    </div>
                                    <p class="eyebrow">ĐÃ TIẾP NHẬN</p>
                                    <h3>Cảm ơn bạn đã kết nối!</h3>
                                    <p>Yêu cầu đã được lưu. Hãy giữ mã dưới đây và dùng cùng số điện thoại để theo dõi tiến độ.</p>
                                    <div class="tracking-code-box"><span>MÃ YÊU CẦU CỦA BẠN</span><strong id="submitted-code"></strong>
                                        <button class="btn btn-sm copy-button" id="copy-code" type="button" aria-label="Sao chép mã yêu cầu"><i class="bi bi-copy" aria-hidden="true"></i></button>
                                    </div>
                                    <p id="copy-status" class="copy-status" role="status"></p>
                                    <div class="d-flex flex-wrap gap-2 justify-content-center"><a class="btn btn-primary" href="<?php echo $prefix; ?>#tra-cuu" id="track-new-request">Tra cứu yêu cầu <i class="bi bi-arrow-right ms-2" aria-hidden="true"></i></a>
                                        <button type="button" class="btn btn-light" id="send-another">Gửi yêu cầu khác</button>
                                    </div>
                                </div>
                                <form id="consultation-form">
                                    <div class="row g-4">
                                        <div class="col-12"><p class="form-section-title">01 / Thông tin liên hệ</p></div>
                                        <div class="col-sm-6">
                                            <label class="form-label" for="full-name">Họ và tên <span class="required-mark">*</span></label>
                                            <input class="form-control" id="full-name" name="full_name" autocomplete="name" maxlength="100" minlength="2" placeholder="Nguyễn Minh Anh" required>
                                        </div>
                                        <div class="col-sm-6">
                                            <label class="form-label" for="phone">Số điện thoại <span class="required-mark">*</span></label>
                                            <input type="tel" class="form-control" id="phone" name="phone" autocomplete="tel" maxlength="20" inputmode="tel" pattern="\+?[0-9\s\.\-\(\)]{9,20}" placeholder="0901 234 567" required>
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label" for="email">Email <span class="optional-label">(không bắt buộc)</span></label>
                                            <input type="email" class="form-control" id="email" name="email" autocomplete="email" maxlength="190" placeholder="ban@doanhnghiep.vn">
                                        </div>
                                        <div class="col-12"><p class="form-section-title">02 / Nhu cầu của bạn</p></div>
                                        <div class="col-12">
                                            <label class="form-label" for="service">Bạn quan tâm dịch vụ nào? <span class="required-mark">*</span></label>
                                            <select class="form-select" id="service" name="service" required>
                                                <option value="">Chọn dịch vụ cần tư vấn</option>
                                                <?php foreach ($services as $key => $label): ?>
                                                    <option value="<?php echo htmlspecialchars($key); ?>"<?php echo $selectedService === $key ? ' selected' : ''; ?>><?php echo htmlspecialchars($label); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="col-12">
                                            <div class="d-flex justify-content-between align-items-center">
                                                <label class="form-label" for="message">Chia sẻ nhu cầu của bạn <span class="required-mark">*</span></label>
                                                <span class="character-count" id="message-count" aria-hidden="true">0/5000</span></div>
                                            <textarea class="form-control" name="message" id="message" rows="4" minlength="10" maxlength="5000" placeholder="Mục tiêu, khó khăn hiện tại hoặc ý tưởng bạn muốn trao đổi…" required></textarea>
                                        </div>
                                        <div class="col-12">
                                            <div class="alert alert-danger d-none mb-3 form-error" role="alert"></div>
                                            <button class="btn btn-primary submit-button w-100" type="submit">Gửi yêu cầu tư vấn <i class="bi bi-arrow-right ms-2" aria-hidden="true"></i></button>
                                            <p class="form-footnote"><i class="bi bi-lock" aria-hidden="true"></i> Gửi trực tiếp, không cần đăng ký tài khoản.</p>
                                        </div>
                                    </div>
                                </form>
                                <noscript>
                                <p class="alert alert-warning mt-3">Vui lòng bật JavaScript để gửi và tra cứu yêu cầu trực tuyến.</p>
                                </noscript>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <section class="section lookup-section lookup-page" id="tra-cuu" aria-labelledby="lookup-heading"><div class="container">
                    <div class="lookup-panel row g-0 align-items-center">
                        <div class="col-lg-5 lookup-intro"><span class="lookup-icon" aria-hidden="true"><i class="bi bi-search"></i></span>
                            <p class="eyebrow">ĐÃ GỬI YÊU CẦU?</p>
                            <h2 id="lookup-heading">Thông tin tra cứu<br> của bạn.</h2>
                            <p>Nhập mã yêu cầu và số điện thoại đã sử dụng. Không cần đăng nhập.</p></div>
                        <div class="col-lg-7 lookup-content">
                            <form id="lookup-form" onsubmit="event.preventDefault(); lookupRequest()">
                                <div class="row g-3">
                                    <div class="col-md-7">
                                        <label class="form-label" for="tracking-code">Mã yêu cầu</label>
                                        <input class="form-control tracking-input" id="tracking-code" name="tracking_code" maxlength="40" placeholder="Nhập mã yêu cầu của bạn" required autocomplete="off">
                                    </div>
                                    <div class="col-md-5">
                                        <label class="form-label" for="lookup-phone">Số điện thoại</label>
                                        <input class="form-control" type="tel" id="lookup-phone" name="phone" maxlength="20" inputmode="tel" pattern="\+?[0-9\s\.\-\(\)]{9,20}" placeholder="Số điện thoại đã gửi" autocomplete="tel" required>
                                    </div>
                                    <div class="col-12">
                                        <div class="alert alert-danger d-none form-error" role="alert"></div>
                                        <button class="btn btn-dark" type="submit">Tra cứu trạng thái <i class="bi bi-arrow-right ms-2" aria-hidden="true"></i></button>
                                    </div>
                                </div>
                            </form>
                            <div id="lookup-result" class="lookup-result d-none" role="status" tabindex="-1"></div>
                            <p class="lookup-privacy"><i class="bi bi-info-circle" aria-hidden="true"></i> Kết quả chỉ hiển thị trạng thái, dịch vụ và thời gian xử lý.</p>
                        </div>
                    </div>
                </div>
            </section>

            <div class="contact-page" id="lien-he">
                <section class="contact-information" id="thong-tin-lien-he" aria-labelledby="contact-information-title"><div class="container">
                        <h2 id="contact-information-title" class="section-heading mb-4">Thông tin liên hệ</h2>
                        <div class="row g-4 contact-information-grid">
                            <div class="col-md-6 col-xl-4">
                                <article class="contact-info-card" data-contact="phone">
                                    <span class="contact-card-icon"><i class="bi bi-telephone"></i></span>
                                    <h3>Hotline hỗ trợ</h3>
                                    <p class="contact-card-value"><?php echo $contact['phone']; ?></p>
                                    <a class="contact-card-action" href="tel:<?php echo $contact['phone']; ?>">Gọi ngay <i class="bi bi-arrow-up-right"></i></a>
                                </article>
                            </div>
                            <div class="col-md-6 col-xl-4">
                                <article class="contact-info-card" data-contact="email">
                                    <span class="contact-card-icon"><i class="bi bi-envelope"></i></span>
                                    <h3>Email liên hệ</h3>
                                    <p class="contact-card-value"><?php echo $contact['email']; ?></p>
                                    <a class="contact-card-action" href="mailto:<?php echo $contact['email']; ?>">Gửi email <i class="bi bi-arrow-up-right"></i></a>
                                </article>
                            </div>
                            <div class="col-md-6 col-xl-4">
                                <article class="contact-info-card" data-contact="facebook">
                                    <span class="contact-card-icon"><i class="bi bi-facebook"></i></span>
                                    <h3>Facebook</h3>
                                    <p class="contact-card-value">Kết nối qua Facebook</p>
                                    <a class="contact-card-action" href="<?php echo $social['facebook_url']; ?>" target="_blank" rel="noopener noreferrer">Mở trang Facebook <i class="bi bi-arrow-up-right"></i></a>
                                </article>
                            </div>
                            <div class="col-md-6 col-xl-4">
                                <article class="contact-info-card" data-contact="zalo">
                                    <span class="contact-card-icon"><i class="bi bi-chat-dots"></i></span>
                                    <h3>Zalo</h3>
                                    <p class="contact-card-value"><?php echo $social['zalo_phone']; ?></p>
                                    <a class="contact-card-action" href="<?php echo $social['zalo_url']; ?>" target="_blank" rel="noopener noreferrer">Nhắn qua Zalo <i class="bi bi-arrow-up-right"></i></a>
                                </article>
                            </div>
                            <div class="col-md-6 col-xl-4">
                                <article class="contact-info-card" data-contact="address">
                                    <span class="contact-card-icon"><i class="bi bi-geo-alt"></i></span>
                                    <h3>Địa chỉ liên hệ</h3>
                                    <p class="contact-card-value"><?php echo $contact['address']; ?></p>
                                </article>
                            </div>
                        </div>
                    </div>
                </section>
                <div class="container pb-5">
                    <details class="mb-3"><summary>Tra cứu cần thông tin gì?</summary>
                    <p>Nhập mã được cấp và số điện thoại đã dùng để gửi yêu cầu.</p>
                    </details>
                    <a class="btn btn-primary" href="<?php echo $prefix; ?>#tu-van">Gửi yêu cầu</a>
                    <a class="btn btn-light" href="<?php echo $prefix; ?>#tra-cuu">Tra cứu yêu cầu</a>
                </div>
            </div>
        <?php endif; ?>
    </main>
    <footer class="site-footer"><div class="container">
            <div class="row gy-4 py-5">
                <div class="col-md-3">
                    <a class="brand text-white" href="index.php">nexa.</a>
                    <p class="mt-2">Tư vấn giải pháp doanh nghiệp</p>
                </div>
                <nav class="col-md-2 footer-links" aria-label="Trang khách">
                    <span>Khám phá</span>
                    <a href="<?php echo $prefix; ?>#trang-chu">Trang chủ</a>
                    <a href="<?php echo $prefix; ?>#gioi-thieu">Giới thiệu</a>
                    <a href="<?php echo $prefix; ?>#dich-vu">Dịch vụ</a>
                    <a href="<?php echo $prefix; ?>#tu-van">Tư vấn</a>
                    <a href="<?php echo $prefix; ?>#tra-cuu">Tra cứu</a>
                    <a href="<?php echo $prefix; ?>#lien-he">Liên hệ</a>
                </nav>
                <nav class="col-md-3 footer-links" aria-label="Dịch vụ">
                    <span>Dịch vụ</span>
                    <?php foreach ($services as $id => $name): ?>
                        <a href="index.php?detail=<?php echo $id; ?>"><?php echo htmlspecialchars($name); ?></a>
                    <?php endforeach; ?>
                </nav>
                <div class="col-md-4 footer-links footer-contact">
                    <span>Liên hệ</span>
                    <a href="tel:<?php echo $contact['phone']; ?>"><?php echo $contact['phone']; ?></a>
                    <a href="mailto:<?php echo $contact['email']; ?>"><?php echo $contact['email']; ?></a>
                    <p class="footer-address"><?php echo $contact['address']; ?></p>
                    <a class="footer-social-card" href="<?php echo $social['facebook_url']; ?>" target="_blank" rel="noopener noreferrer">
                        <i class="bi bi-facebook"></i> Mở Facebook
                    </a>
                </div>
            </div>
            <div class="footer-bottom"><span>© <?php echo date('Y'); ?> Nexa. Hệ thống quản lý khách hàng và tư vấn.</span><a href="login.php">Khu vực quản trị <i class="bi bi-arrow-up-right" aria-hidden="true"></i></a>
            </div>
        </div>
    </footer>
    <nav class="floating-contact" aria-label="Liên hệ qua mạng xã hội">
        <a class="floating-contact-link" href="<?php echo $social['zalo_url']; ?>" target="_blank" rel="noopener noreferrer" aria-label="Liên hệ Zalo <?php echo $social['zalo_phone']; ?> (tab mới)"><span class="floating-contact-wordmark" aria-hidden="true">Zalo</span><span class="floating-contact-label" aria-hidden="true">Zalo</span></a>
        <a class="floating-contact-link" href="<?php echo $social['messenger_url']; ?>" target="_blank" rel="noopener noreferrer" aria-label="Mở Messenger liên hệ (tab mới)"><i class="bi bi-messenger" aria-hidden="true"></i><span class="floating-contact-label" aria-hidden="true">Messenger</span></a>
    </nav>
    <script src="assets/js/app.js"></script>
</body>
</html>
