CREATE TABLE IF NOT EXISTS rooms (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    code VARCHAR(40) NOT NULL UNIQUE,
    note TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL UNIQUE,
    note TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS devices (
    id INT AUTO_INCREMENT PRIMARY KEY,
    asset_code VARCHAR(60) NOT NULL UNIQUE,
    name VARCHAR(180) NOT NULL,
    category_id INT NOT NULL,
    room_id INT NOT NULL,
    serial_number VARCHAR(120) NULL,
    manufacturer VARCHAR(150) NULL,
    purchase_date DATE NULL,
    warranty_until DATE NULL,
    price DECIMAL(14,2) DEFAULT 0,
    status ENUM('Đang sử dụng','Dự phòng','Đang sửa chữa','Thanh lý') NOT NULL DEFAULT 'Đang sử dụng',
    note TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_devices_category FOREIGN KEY (category_id) REFERENCES categories(id),
    CONSTRAINT fk_devices_room FOREIGN KEY (room_id) REFERENCES rooms(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(80) NOT NULL UNIQUE,
    full_name VARCHAR(150) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO rooms (name, code, note) VALUES
('Khoa Khám bệnh', 'KKB', 'Tiếp nhận và khám ngoại trú'),
('Khoa Cấp cứu', 'KCC', 'Khu xử trí cấp cứu'),
('Phòng Xét nghiệm', 'PXN', 'Khu xét nghiệm cơ bản'),
('Phòng Hành chính', 'PHC', 'Thiết bị văn phòng')
ON DUPLICATE KEY UPDATE name = VALUES(name);

INSERT INTO categories (name, note) VALUES
('Thiết bị y tế', 'Thiết bị phục vụ chuyên môn'),
('Thiết bị xét nghiệm', 'Máy móc xét nghiệm'),
('Thiết bị văn phòng', 'Máy tính, máy in, thiết bị phụ trợ')
ON DUPLICATE KEY UPDATE name = VALUES(name);

INSERT INTO devices (asset_code, name, category_id, room_id, serial_number, manufacturer, purchase_date, warranty_until, price, status, note)
SELECT 'TB-0001', 'Máy đo huyết áp điện tử', c.id, r.id, 'BP2024001', 'Omron', '2024-01-15', '2027-01-15', 1800000, 'Đang sử dụng', 'Dùng tại bàn khám số 1'
FROM categories c, rooms r WHERE c.name = 'Thiết bị y tế' AND r.code = 'KKB'
ON DUPLICATE KEY UPDATE name = VALUES(name);

INSERT INTO devices (asset_code, name, category_id, room_id, serial_number, manufacturer, purchase_date, warranty_until, price, status, note)
SELECT 'TB-0002', 'Máy ly tâm mini', c.id, r.id, 'LC2024022', 'LabTech', '2023-09-10', '2026-09-10', 12500000, 'Đang sử dụng', 'Bảo trì định kỳ 6 tháng'
FROM categories c, rooms r WHERE c.name = 'Thiết bị xét nghiệm' AND r.code = 'PXN'
ON DUPLICATE KEY UPDATE name = VALUES(name);

INSERT INTO devices (asset_code, name, category_id, room_id, serial_number, manufacturer, purchase_date, warranty_until, price, status, note)
SELECT 'TB-0003', 'Máy in phiếu khám', c.id, r.id, 'PRT1107', 'Canon', '2022-06-20', '2025-06-20', 4200000, 'Dự phòng', 'Đặt tại kho hành chính'
FROM categories c, rooms r WHERE c.name = 'Thiết bị văn phòng' AND r.code = 'PHC'
ON DUPLICATE KEY UPDATE name = VALUES(name);
