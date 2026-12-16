@echo off
setlocal DisableDelayedExpansion
set "LTW_CMD=%~f0"
set "LTW_MODE=%~1"
powershell.exe -NoProfile -Command "$file=[IO.File]::ReadAllText($env:LTW_CMD); & ([scriptblock]::Create($file.Substring($file.LastIndexOf('###LTW###')+9)))"
if errorlevel 1 (
  if /i not "%LTW_MODE%"=="--check" pause
  exit /b 1
)
exit /b 0
###LTW###
$ErrorActionPreference = 'Stop'
$web = $null
try {
    $root = Split-Path -LiteralPath $env:LTW_CMD
    Set-Location -LiteralPath $root
    foreach ($file in 'config.php','index.php','login.php','admin.php','database.sql','assets/js/app.js','assets/css/style.css','assets/css/admin.css') {
        if (!(Test-Path -LiteralPath "$root\$file")) { throw "Thieu $file. Hay giai nen TOAN BO file ZIP truoc." }
    }

    Write-Host '[1/4] Tim XAMPP ...'
    $paths = @($env:XAMPP_HOME, (Split-Path (Split-Path $root)), "$env:SystemDrive\xampp")
    $paths += Get-PSDrive -PSProvider FileSystem | ForEach-Object { Join-Path $_.Root 'xampp' }
    $x = $paths | Where-Object { $_ -and (Test-Path -LiteralPath "$_\xampp-control.exe") } | Select-Object -First 1
    if (!$x -and $env:LTW_MODE -ne '--check') {
        $x = (Read-Host 'Khong tim thay XAMPP. Nhap thu muc XAMPP da cai hoac Enter de thoat').Trim('"')
    }
    if (!$x) { throw 'Can cai XAMPP cho Windows (PHP 8.x) truoc khi chay.' }
    $x = (Resolve-Path -LiteralPath $x).ProviderPath.Replace('\','/')
    $php = "$x/php/php.exe"
    $ini = "$x/mysql/bin/my.ini"
    foreach ($bin in $php,$ini,"$x/mysql/bin/mysqld.exe","$x/apache/bin/httpd.exe","$x/php/php8apache2_4.dll") {
        if (!(Test-Path -LiteralPath $bin)) { throw "Thieu $bin. Can XAMPP Windows PHP 8.x." }
    }
    & $php -r "exit(PHP_VERSION_ID >= 80000 && extension_loaded('pdo_mysql') && extension_loaded('mbstring') ? 0 : 1);"
    if ($LASTEXITCODE) { throw 'Can PHP 8, pdo_mysql va mbstring.' }

    Write-Host '[2/4] Kiem tra MySQL ...'
    $env:NEXA_DB_HOST = '127.0.0.1'
    $settings = Get-Content -LiteralPath $ini -Raw
    $port = 3306
    if ($settings -match '(?im)^\s*\[mysqld\][^\[]*?^\s*port\s*=\s*(\d+)') { $port = [int]$Matches[1] }
    if (!$env:NEXA_DB_PORT) { $env:NEXA_DB_PORT = "$port" }
    function Test-LocalDB {
        $client = New-Object Net.Sockets.TcpClient
        try { $client.Connect('127.0.0.1',[int]$env:NEXA_DB_PORT); return $true }
        catch { return $false } finally { $client.Dispose() }
    }
    if (!(Test-LocalDB)) {
        if ([int]$env:NEXA_DB_PORT -ne $port) { throw 'Kiem tra NEXA_DB_PORT hoac bat MySQL tren cong da chon.' }
        $db = Start-Process "$x/mysql/bin/mysqld.exe" -ArgumentList ('--defaults-file="'+$ini+'" --standalone --bind-address=127.0.0.1') -WorkingDirectory "$x/mysql/bin" -WindowStyle Hidden -PassThru
        for ($i=0; $i -lt 30; $i++) {
            if (Test-LocalDB) { break }
            if ($db.HasExited) { throw 'MySQL khong khoi dong duoc. Kiem tra Logs trong XAMPP.' }
            Start-Sleep -Milliseconds 400
        }
        if (!(Test-LocalDB)) { throw 'Het thoi gian cho MySQL. Kiem tra XAMPP.' }
    }

    Write-Host '[3/4] Kiem tra du lieu ...'
    $setup = @'
<?php
try {
    $name = getenv('NEXA_DB_NAME') ?: 'nexa_crm';
    if (!preg_match('/^[a-zA-Z0-9_]+$/D', $name)) throw new Exception('Ten database khong hop le.');
    $dsn = 'mysql:host=127.0.0.1;port='.getenv('NEXA_DB_PORT').';charset=utf8mb4';
    $pdo = new PDO($dsn, getenv('NEXA_DB_USER') ?: 'root', (string)getenv('NEXA_DB_PASS'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $find = $pdo->prepare('SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?');
    $find->execute([$name]);
    if (!$find->fetchColumn()) {
        if ($name !== 'nexa_crm') throw new Exception('Database tuy chinh chua ton tai.');
        $sql = file_get_contents('database.sql');
        // CREATE without IF NOT EXISTS also protects against two simultaneous launches.
        $sql = str_replace('CREATE DATABASE IF NOT EXISTS', 'CREATE DATABASE', $sql);
        $pdo->exec($sql);
        echo "Da tao nexa_crm va nhap du lieu mau.\n";
    } else {
        echo "Da co $name. Giu nguyen du lieu, bo qua nhap SQL.\n";
    }
    $pdo->exec('USE '.$name);
    $pdo->query('SELECT id,name,email,password_hash,is_active FROM admins LIMIT 0');
    $pdo->query('SELECT id,full_name,phone,email,company,notes,created_at,updated_at FROM customers LIMIT 0');
    $pdo->query('SELECT id,tracking_code,customer_id,full_name,phone,email,service,message,status,created_at,updated_at FROM customer_requests LIMIT 0');
    if (!$pdo->query('SELECT 1 FROM admins WHERE is_active=1 LIMIT 1')->fetchColumn()) exit(2);
} catch (Throwable $e) {
    echo "Loi MySQL: ".$e->getMessage()."\nKiem tra ket noi, quyen va cac bang trong phpMyAdmin. Khong xoa du lieu cu.\n";
    exit(1);
}
'@
    $setup | & $php
    $needAdmin = $LASTEXITCODE -eq 2
    if ($LASTEXITCODE -notin 0,2) { throw 'Khong the chuan bi database.' }

    Write-Host '[4/4] Khoi dong Apache rieng tren may nay ...'
    $run = Join-Path $env:TEMP ('LTW-'+[guid]::NewGuid().ToString('N'))
    New-Item $run -ItemType Directory | Out-Null
    $dir = $root.Replace('\','/')
    $tmp = $run.Replace('\','/')
    $listener = [Net.Sockets.TcpListener]::new([Net.IPAddress]::Loopback,0)
    $listener.Start()
    $http = $listener.LocalEndpoint.Port
    $listener.Stop()
    $conf = @"
ServerRoot "$x/apache"
ServerName localhost
Listen 127.0.0.1:$http
PidFile "$tmp/httpd.pid"
ErrorLog "$tmp/error.log"
LoadModule authz_core_module modules/mod_authz_core.so
LoadModule dir_module modules/mod_dir.so
LoadModule mime_module modules/mod_mime.so
LoadFile "$x/php/php8ts.dll"
LoadFile "$x/php/libpq.dll"
LoadFile "$x/php/libsqlite3.dll"
LoadModule php_module "$x/php/php8apache2_4.dll"
PHPINIDir "$x/php"
php_value session.save_path "$tmp"
DocumentRoot "$dir"
DirectoryIndex index.php
<Directory />
    Require all denied
</Directory>
<Directory "$dir">
    AllowOverride None
    Options None
    <FilesMatch "^(index|login|admin)\.php$">
        SetHandler application/x-httpd-php
        Require all granted
    </FilesMatch>
    <FilesMatch "^(style\.css|admin\.css|app\.js)$">
        Require all granted
    </FilesMatch>
</Directory>
"@
    [IO.File]::WriteAllText("$run\httpd.conf",$conf,[Text.UTF8Encoding]::new($false))
    $web = Start-Process "$x/apache/bin/httpd.exe" -WorkingDirectory "$x/apache/bin" -ArgumentList ('-X -f "'+$tmp+'/httpd.conf"') -WindowStyle Hidden -PassThru
    $url = "http://127.0.0.1:$http"
    $ok = $false
    for ($i=0; $i -lt 30; $i++) {
        if ($web.HasExited) { break }
        try {
            $html = Invoke-WebRequest "$url/index.php" -UseBasicParsing -TimeoutSec 3
            if ($html.Content -match 'Nexa' -and $html.Content -notmatch '<\?php') { $ok = $true; break }
        } catch { Start-Sleep -Milliseconds 300 }
    }
    if (!$ok) { throw "Apache khong phan hoi. Xem $run\error.log" }
    Write-Host "Trang khach: $url/index.php" -ForegroundColor Green
    Write-Host "Dang nhap:   $url/login.php"
    if ($env:LTW_MODE -eq '--check') {
        foreach ($path in 'login.php','assets/css/style.css','assets/css/admin.css','assets/js/app.js') {
            $page = Invoke-WebRequest "$url/$path" -UseBasicParsing -TimeoutSec 10
            if ($page.StatusCode -ne 200 -or !$page.RawContentLength) { throw "Khong tai duoc $path" }
            Write-Host "OK $path"
        }
    } else {
        Start-Process "$url/index.php"
        if ($needAdmin) {
            Write-Host 'Chua co Admin hoat dong. Mat khau tu 12 ky tu.'
            if ((Read-Host 'Tao Admin ngay? (Y/N)') -eq 'Y') { & $php config.php create-admin }
        }
        Read-Host 'Giu cua so nay khi dung web. Nhan Enter de dung Apache rieng. MySQL quan ly trong XAMPP'
    }
} catch {
    Write-Host $_.Exception.Message -ForegroundColor Red
    exit 1
} finally {
    if ($web -and !$web.HasExited) { $web.Kill(); $web.WaitForExit() }
}