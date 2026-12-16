# DỰ ÁN WEBSITE QUẢN LÝ KHÁCH HÀNG VÀ YÊU CẦU TƯ VẤN (NEXA CRM)
**Bản LTW th3 dùng trên lớp** · Windows 10/11 và XAMPP có PHP 8.x, MySQL và Apache. Không cần cài thêm thư viện.

1. Bấm **Code → Download ZIP**, giải nén toàn bộ và mở thư mục có `index.php`.
2. Nhấp đúp **CHAY-WEB.cmd**. Có thể giải nén ngoài htdocs. Nếu XAMPP ở thư mục riêng, nhập đường dẫn khi được hỏi.
3. Trang khách tự mở. Mở đường dẫn đăng nhập hiện trong cửa sổ lệnh. Khi cài mới, tài khoản mẫu **admin@example.test** đã hoạt động. Mật khẩu được cung cấp riêng cho buổi thực hành. Với database cũ chưa có Admin hoạt động, nhập **Y** khi được hỏi để tạo hoặc kích hoạt tài khoản.
4. Giữ cửa sổ lệnh trong lúc trình bày. Nhấn Enter theo hướng dẫn để dừng Apache riêng. MySQL vẫn chạy và có thể dừng từ XAMPP Control Panel khi không còn ứng dụng sử dụng.

Trình chạy dùng Apache trên 127.0.0.1 với cổng trống, không sửa cấu hình Apache chung. MySQL dùng cổng trong my.ini. Chỉ nhập database.sql khi chưa có nexa_crm. Nếu cơ sở dữ liệu đã tồn tại nhưng thiếu bảng, trình chạy dừng để bạn kiểm tra. Khi tài khoản MySQL khác mặc định, đặt NEXA_DB_USER và NEXA_DB_PASS trong môi trường Windows trước khi chạy. Không lưu mật khẩu vào mã nguồn.

> Khách gửi yêu cầu và nhận mã tra cứu. Quản trị viên tiếp nhận, quản lý hồ sơ khách hàng và cập nhật tiến độ tư vấn.

---

## 1. CẤU TRÚC DỰ ÁN (CHỈ CÒN 4 FILE PHP)

```
LTW th3/
├── CHAY-WEB.cmd            ◄── Khởi động trên Windows với XAMPP
├── config.php              ◄── Kết nối MySQL bằng PDO, quản lý phiên và các hàm dùng chung
├── index.php               ◄── Trang khách hàng, dịch vụ, gửi yêu cầu và tra cứu
├── login.php               ◄── Đăng nhập và đăng xuất quản trị
├── admin.php               ◄── Quản lý yêu cầu tư vấn, khách hàng và xử lý AJAX
│
├── database.sql            ◄── Tạo 3 bảng và thêm dữ liệu mẫu
├── Nexa-CRM-Bao-cao.docx   ◄── Báo cáo đề tài và thiết kế cơ sở dữ liệu
├── README.md               ◄── Hướng dẫn cài đặt và chạy thử
└── assets/
    ├── css/style.css       ◄── Giao diện chung, trang khách hàng và đăng nhập
    ├── css/admin.css       ◄── Giao diện quản trị
    └── js/app.js           ◄── JavaScript và AJAX cho khách hàng và quản trị viên
```

---

## 2. BẢNG TỔNG HỢP CÁC TIÊU CHÍ CHẤM ĐIỂM

| Tiêu chí | Điểm theo mẫu TH3 | Cách kiểm tra trong dự án |
| :--- | :---: | :--- |
| **Thêm, xem, sửa, xóa (CRUD)** | 5,0 | Trong `admin.php`, thử thêm, xem chi tiết, sửa và xóa một bản ghi ở từng mục Yêu cầu tư vấn và Khách hàng. |
| **Tích hợp AJAX** | +1,0 | Mở `assets/js/app.js`. Tìm kiếm chờ 300 ms sau khi gõ. Lọc trạng thái, lưu và xóa đều gọi `fetch()` đến `admin.php`. Mở F12 → Network → Fetch/XHR để xem dữ liệu gửi đi và JSON trả về. |
| **Hai vai trò** | — | Mở `index.php` và `login.php`. Khách gửi yêu cầu và tra cứu bằng mã cùng số điện thoại. Quản trị viên đăng nhập để mở `admin.php`. |
| **Quản lý yêu cầu tư vấn** | — | Trong `admin.php`, liên kết yêu cầu với hồ sơ khách hàng, đổi trạng thái rồi tra cứu lại trên trang khách. |
| **Giao diện** | — | Mở `assets/css/style.css` để kiểm tra font Inter và bố cục Bootstrap trên máy tính, điện thoại. |
| **Cơ sở dữ liệu** | — | Mở `database.sql` để xem ba bảng `admins`, `customers` và `customer_requests`. Khi xóa hồ sơ, yêu cầu liên quan vẫn còn và `customer_id` trở về `NULL`. |

---

## 3. Chạy thủ công trong htdocs

1. Giải nén để có `C:\xampp\htdocs\LTW th3\index.php`. Mở **XAMPP Control Panel**, bật **Apache** và **MySQL**.
2. Khi cài mới, mở [phpMyAdmin](http://localhost/phpmyadmin/), chọn **Nhập** và chọn `database.sql`. **Nếu đã có `nexa_crm`, bỏ qua bước này.** Bản LTW-B3 và bản LTW th3 cùng dùng dữ liệu này theo cấu hình mặc định. Nếu thông tin kết nối khác, kiểm tra `config.php`.
3. Khi cài mới, đăng nhập bằng **admin@example.test**. Nếu dùng database cũ chưa có Admin hoạt động, mở PowerShell trong thư mục `LTW th3` và chạy `& 'C:\xampp\php\php.exe' config.php create-admin`. Nhập họ tên, email và mật khẩu theo hướng dẫn.
4. Mở [trang khách hàng](http://localhost/LTW%20th3/index.php), [trang đăng nhập](http://localhost/LTW%20th3/login.php) hoặc [trang quản trị](http://localhost/LTW%20th3/admin.php).
5. Với dữ liệu mẫu, thử tra cứu mã `NX-A31B920C4D01` bằng số điện thoại `0901234501`.

**Chỉ chạy trên localhost.** Bản thực hành chưa có kiểm tra CSRF và chưa giới hạn số lượt gửi yêu cầu, tra cứu hoặc đăng nhập.
