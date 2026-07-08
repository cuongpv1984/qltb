# Phần mềm quản lý thiết bị bệnh viện nhỏ

Ứng dụng PHP/MySQL quản lý thiết bị theo phòng/khoa, loại thiết bị, tình trạng, ngày mua, giá trị và mã QR để in dán lên sản phẩm.

## Yêu cầu

- Linux, Apache/Nginx hoặc PHP built-in server
- PHP 8.1 trở lên, bật extension pdo_mysql
- MySQL 8 hoặc MariaDB 10.4 trở lên

## Cài đặt nhanh

1. Tạo database: CREATE DATABASE ql_thiet_bi_benh_vien CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
2. Import file database.sql vào database vừa tạo.
3. Sao chép config.example.php thành config.php và sửa thông tin MySQL.
4. Chạy thử: php -S 0.0.0.0:8080
5. Mở http://localhost:8080 trong trình duyệt.

## Tính năng

- Quản lý thiết bị, phòng/khoa, loại thiết bị tự nhập.
- Tìm kiếm và lọc theo phòng, loại, tình trạng.
- Báo cáo thống kê theo từng phòng/khoa, từng loại và tình trạng.
- Biểu đồ trực quan.
- Trang in tem QR để dán lên thiết bị.

Lưu ý: ứng dụng dùng Chart.js và QRCode.js từ CDN. Nếu chạy nội bộ không có Internet, tải hai thư viện này về và thay đường dẫn trong public/index.php.

## Đăng nhập

Khi chạy lần đầu, hệ thống tự tạo tài khoản quản trị mặc định:

- Tên đăng nhập: admin
- Mật khẩu: admin123

Sau khi đăng nhập, vào mục Người dùng để tạo thêm tài khoản hoặc đổi mật khẩu. Mã QR mở trang chi tiết thiết bị công khai, không cần đăng nhập.

- Trang Thiết bị có ô gõ để tìm nhanh trong danh sách Phòng/Khoa và Loại thiết bị.
- Trang Thông báo bảo hành hiển thị thiết bị sắp hết hạn bảo hành trong 30 ngày.
