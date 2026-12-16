<?php
require_once __DIR__ . '/config.php';

if (isset($_GET['action']) && $_GET['action'] === 'logout') {
    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params["path"], $params["domain"], $params["secure"], $params["httponly"]);
    }
    session_destroy();
    header('Location: login.php');
    exit;
}

if (isAdmin()) {
    header('Location: admin.php');
    exit;
}

$error = '';
$email = '';
if (!$pdo) {
    $error = $db_error;
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim(filter_input(INPUT_POST, 'email') ?? '');
    $pass = $_POST['password'] ?? '';

    if (empty($email) || !is_string($pass) || $pass === '') {
        $error = 'Vui lòng nhập email và mật khẩu!';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Vui lòng nhập email hợp lệ.';
    } else {
        $stmt = $pdo->prepare("SELECT * FROM admins WHERE email = ? AND is_active = 1 LIMIT 1");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($pass, $user['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['full_name'] = $user['name'];
            $_SESSION['email'] = $user['email'];
            $_SESSION['role'] = 'admin';
            $_SESSION['admin_auth'] = hash('sha256', $user['password_hash']);
            $_SESSION['last_activity'] = time();
            header('Location: admin.php');
            exit;
        } else {
            $error = 'Email hoặc mật khẩu không chính xác.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow"><title>Đăng nhập quản trị · Nexa CRM</title>
    <link rel="icon" href="data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCA2NCA2NCI+PHJlY3Qgd2lkdGg9IjY0IiBoZWlnaHQ9IjY0IiByeD0iMTYiIGZpbGw9IiMyNTYzZWIiLz48cGF0aCBkPSJNMTggNDZWMjBoOWwxMCAxNVYyMGg5djI2aC05TDI3IDMxdjE1eiIgZmlsbD0iI2ZmZiIvPjwvc3ZnPgo=" type="image/svg+xml">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body style="background: #f8fafc;">

    <header class="site-header" style="box-shadow: 0 1px 3px rgba(0,0,0,0.06);">
        <div class="container">
            <div class="header-inner">
                <a href="index.php" class="brand-logo">
                    <div class="logo-badge"><i class="bi bi-intersect"></i></div>
                    <div class="logo-text">
                        <h1>Nexa CRM</h1>
                        <p class="d-none d-md-block">Quản lý khách hàng và yêu cầu tư vấn</p>
                    </div>
                </a>
                <a href="index.php" class="btn btn-sm btn-outline-light" style="color: var(--primary); border: 1px solid #cbd5e1;">
                    <i class="bi bi-arrow-left"></i> Về trang chủ
                </a>
            </div>
        </div>
    </header>

<div class="auth-wrapper container">
    <div class="auth-header-title">
        <div class="auth-speech-icon">
            <i class="bi bi-person-lock" style="font-size: 22px;"></i>
        </div>
        <h2>Đăng nhập</h2>
    </div>

    <div class="auth-card">
        <div class="auth-card-title">Tài khoản quản trị viên</div>
        <form method="POST" id="loginForm">
            <?php if ($error): ?>
                <div class="alert alert-danger" role="alert" style="margin-bottom: 16px; padding: 10px 14px; font-size: 13px;">
                    <i class="bi bi-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>

            <div class="auth-input-group">
                <label for="loginEmail">Email quản trị</label>
                <input type="email" class="auth-input" id="loginEmail" name="email" required autocomplete="username" placeholder="Nhập email" value="<?php echo htmlspecialchars($email); ?>">
            </div>

            <div class="auth-input-group" id="groupPass">
                <label for="loginPassword">Mật khẩu</label>
                <input type="password" class="auth-input" id="loginPassword" name="password" required autocomplete="current-password" placeholder="Nhập mật khẩu">
            </div>

            <button type="submit" class="auth-btn-submit">Đăng nhập</button>
        </form>
    </div>
</div>

</body>
</html>
