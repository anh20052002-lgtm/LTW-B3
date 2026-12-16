<?php
if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
    session_name('nexa_session');
    session_start([
        'cookie_path' => str_replace(' ', '%20', rtrim(dirname($_SERVER['SCRIPT_NAME']), '/')) . '/',
        'cookie_secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'use_strict_mode' => 1, 'cookie_httponly' => true, 'cookie_samesite' => 'Lax'
    ]);
    header('Cache-Control: no-store, private');
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; script-src-attr 'unsafe-inline'; style-src 'self' 'unsafe-inline'; font-src 'self' data:; img-src 'self' data:; frame-ancestors 'none'; base-uri 'self'; form-action 'self'");
}

date_default_timezone_set('Asia/Ho_Chi_Minh');
ini_set('display_errors', '0');
$db_host = getenv('NEXA_DB_HOST') ?: '127.0.0.1';
$db_port = getenv('NEXA_DB_PORT') ?: '3306';
$db_name = getenv('NEXA_DB_NAME') ?: 'nexa_crm';
$db_user = getenv('NEXA_DB_USER') ?: 'root';
$db_pass = (string)getenv('NEXA_DB_PASS');
$db_charset = 'utf8mb4';

try {
    $dsn = "mysql:host={$db_host};port={$db_port};dbname={$db_name};charset={$db_charset}";
    $pdo = new PDO($dsn, $db_user, $db_pass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    $pdo->exec("SET time_zone = '+07:00'");
} catch (PDOException $e) {
    $pdo = null;
    $db_error = 'Kiểm tra kết nối MySQL trong XAMPP.';
    if (PHP_SAPI === 'cli') exit(1);
    if (isset($_GET['ajax']) || isset($_POST['ajax']) || isset($_GET['ajax_lookup']) || isset($_POST['ajax_create'])) {
        jsonResponse(false, $db_error, null, 503);
    }
}

function clean($data) {
    if (is_array($data)) return array_map('clean', $data);
    return htmlspecialchars(trim($data ?? ''), ENT_QUOTES, 'UTF-8');
}

function isLoggedIn() {
    return !empty($_SESSION['user_id']) && time() - ($_SESSION['last_activity'] ?? 0) <= 7200;
}

function isAdmin() {
    global $pdo;
    if (!$pdo || !isLoggedIn() || ($_SESSION['role'] ?? '') !== 'admin') return false;
    $stmt = $pdo->prepare("SELECT password_hash FROM admins WHERE id = ? AND is_active = 1");
    $stmt->execute([$_SESSION['user_id']]);
    $hash = $stmt->fetchColumn();
    if (!$hash || hash('sha256', $hash) !== ($_SESSION['admin_auth'] ?? '')) return false;
    $_SESSION['last_activity'] = time();
    return true;
}

function requireAdmin() {
    if (!isAdmin()) {
        header('Location: login.php?error=unauthorized');
        exit;
    }
}

function jsonResponse($success, $message = '', $data = null, $statusCode = 200) {
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => $success,
        'message' => $message,
        'data'    => $data
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

function formatDate($datetime) {
    if (!$datetime) return 'N/A';
    return date('d/m/Y', strtotime($datetime));
}

function formatDateTime($datetime) {
    if (!$datetime) return 'N/A';
    return date('d/m/Y H:i', strtotime($datetime));
}

const SERVICES = [
    'website' => 'Thiết kế website', 'crm' => 'Giải pháp CRM',
    'marketing' => 'Digital Marketing', 'consulting' => 'Tư vấn chuyển đổi số'
];
const STATUSES = ['new' => 'Mới', 'processing' => 'Đang xử lý', 'completed' => 'Hoàn thành'];

function getStatusBadge($status) {
    $label = htmlspecialchars(STATUSES[$status] ?? $status);
    $class = isset(STATUSES[$status]) ? $status : 'new';
    return '<span class="status-badge status-' . $class . '"><span class="status-dot" aria-hidden="true"></span>' . $label . '</span>';
}

function canonicalPhone($phone) {
    $phone = preg_replace('/[\s.()\-]/', '', $phone);
    return str_starts_with($phone, '+84') ? '0' . substr($phone, 3) : $phone;
}


// Cài đặt lần đầu trên XAMPP
if (PHP_SAPI === 'cli' && ($argv[1] ?? '') === 'create-admin') {
    $name = getenv('NEXA_ADMIN_NAME') ?: trim(readline('Họ tên Admin: '));
    $email = strtolower(getenv('NEXA_ADMIN_EMAIL') ?: trim(readline('Email Admin: ')));
    $password = getenv('NEXA_ADMIN_PASSWORD');
    if ($password === false && PHP_OS_FAMILY === 'Windows') {
        $command = 'powershell.exe -NoProfile -Command "$s = Read-Host -AsSecureString \'Mật khẩu (ít nhất 12 ký tự)\'; $p = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($s); try { [Runtime.InteropServices.Marshal]::PtrToStringBSTR($p) } finally { [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($p) }"';
        $password = rtrim((string)shell_exec($command), "\r\n");
    }
    if (mb_strlen($name) < 2 || mb_strlen($name) > 100) { fwrite(STDERR, "Họ tên cần từ 2 đến 100 ký tự.\n"); exit(1); }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) { fwrite(STDERR, "Email không hợp lệ.\n"); exit(1); }
    if (strlen($password) < 12 || strlen($password) > 72) { fwrite(STDERR, "Mật khẩu cần từ 12 đến 72 byte.\n"); exit(1); }

    $stmt = $pdo->prepare('SELECT id, is_active FROM admins WHERE email = ?');
    $stmt->execute([$email]);
    $user = $stmt->fetch();
    if ($user && $user['is_active']) { fwrite(STDERR, "Email đã có tài khoản hoạt động.\n"); exit(1); }
    $hash = password_hash($password, PASSWORD_DEFAULT);
    if ($user) {
        $stmt = $pdo->prepare('UPDATE admins SET name = ?, password_hash = ?, is_active = 1 WHERE id = ? AND is_active = 0');
        $stmt->execute([$name, $hash, $user['id']]);
    } else {
        $stmt = $pdo->prepare('INSERT INTO admins (name, email, password_hash, is_active) VALUES (?, ?, ?, 1)');
        $stmt->execute([$name, $email, $hash]);
    }
    echo "Đã tạo tài khoản quản trị.\n";
}
