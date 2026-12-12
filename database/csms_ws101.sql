SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS login_attempts, ticket_proofs, ticket_notes, tickets, devices, services, customers, users;

SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE users (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_code     VARCHAR(20)  NULL UNIQUE,
    full_name     VARCHAR(100) NOT NULL,
    username      VARCHAR(30)  NOT NULL UNIQUE,
    email         VARCHAR(120) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role          ENUM('admin', 'technician') NOT NULL DEFAULT 'technician',
    profile_photo VARCHAR(255) NULL,
    is_active     TINYINT(1) NOT NULL DEFAULT 1,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE customers (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_code VARCHAR(20) NULL UNIQUE,
    full_name  VARCHAR(100) NOT NULL,
    phone      VARCHAR(20)  NOT NULL,
    email      VARCHAR(120) NULL UNIQUE,
    address    VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE devices (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    device_code   VARCHAR(20) NULL UNIQUE,
    customer_id   INT UNSIGNED NOT NULL,
    device_type   ENUM('Laptop','Desktop','Printer','Monitor','Smartphone','Tablet','Other') NOT NULL,
    brand         VARCHAR(50) NOT NULL,
    model         VARCHAR(80) NOT NULL,
    serial_number VARCHAR(80) NULL UNIQUE,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_devices_customer FOREIGN KEY (customer_id)
        REFERENCES customers(id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE services (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    service_code VARCHAR(20) NULL UNIQUE,
    service_name VARCHAR(100) NOT NULL UNIQUE,
    description  VARCHAR(255) NULL,
    base_price   DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    is_active    TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE tickets (
    id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ticket_code       VARCHAR(20) NOT NULL UNIQUE,
    device_id         INT UNSIGNED NOT NULL,
    service_id        INT UNSIGNED NOT NULL,
    technician_id     INT UNSIGNED NULL,
    issue_description TEXT NOT NULL,
    status            ENUM('pending','diagnosing','in_repair','ready','released','cancelled') NOT NULL DEFAULT 'pending',
    priority          ENUM('low','normal','urgent') NOT NULL DEFAULT 'normal',
    total_cost        DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    date_received     DATE NOT NULL,
    due_date          DATE NULL,
    released_at       DATETIME NULL,
    created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    archived_at       DATETIME NULL DEFAULT NULL,
    archived_by       INT UNSIGNED NULL DEFAULT NULL,
    INDEX idx_tickets_archived_at (archived_at),
    CONSTRAINT chk_tickets_cost CHECK (total_cost IS NULL OR total_cost >= 0),
    CONSTRAINT chk_tickets_due  CHECK (due_date IS NULL OR due_date >= date_received),
    CONSTRAINT fk_tickets_device FOREIGN KEY (device_id)
        REFERENCES devices(id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_tickets_service FOREIGN KEY (service_id)
        REFERENCES services(id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_tickets_technician FOREIGN KEY (technician_id)
        REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_tickets_archived_by FOREIGN KEY (archived_by)
        REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE ticket_notes (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ticket_id  INT UNSIGNED NOT NULL,
    user_id    INT UNSIGNED NULL,
    note       VARCHAR(700) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_notes_ticket FOREIGN KEY (ticket_id)
        REFERENCES tickets(id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_notes_user FOREIGN KEY (user_id)
        REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE ticket_proofs (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ticket_id   INT UNSIGNED NOT NULL,
    user_id     INT UNSIGNED NULL,
    file_name   VARCHAR(80)  NOT NULL UNIQUE,
    media_type  ENUM('photo','video') NOT NULL,
    stage       ENUM('before','after') NOT NULL DEFAULT 'after',
    mime_type   VARCHAR(40)  NOT NULL,
    file_size   INT UNSIGNED NOT NULL,
    caption     VARCHAR(200) NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_proofs_ticket FOREIGN KEY (ticket_id)
        REFERENCES tickets(id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_proofs_user FOREIGN KEY (user_id)
        REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE login_attempts (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username     VARCHAR(30) NOT NULL,
    ip_address   VARCHAR(45) NOT NULL,
    attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_attempts_user (username, attempted_at),
    INDEX idx_attempts_ip (ip_address, attempted_at)
) ENGINE=InnoDB;

INSERT INTO users (full_name, username, email, password_hash, role) VALUES
('System Administrator', 'admin', 'admin@csms.local', '$2y$12$.rmjLnHvDdxGt/E/LvYRa.0zhz7pVCDgOj2PHFtC2T1UnGmGGuSZm', 'admin'),
('Joshua Tamparong',     'joshua', 'joshua@csms.local', '$2y$12$C9KzN5doSK2KsCXdajRqXOeLZCyaYAe3jewcWs4k76NAvX6dkBMKW', 'technician'),
('Rexter Maudo',         'rexter', 'rexter@csms.local', '$2y$12$C9KzN5doSK2KsCXdajRqXOeLZCyaYAe3jewcWs4k76NAvX6dkBMKW', 'technician');

INSERT INTO customers (full_name, phone, email, address) VALUES
('Juan Dela Cruz',   '09171234567', 'juan.dc@email.com',   'Matina, Davao City'),
('Ana Lim',          '09281112233', 'ana.lim@email.com',   'Bajada, Davao City'),
('Carlo Mendoza',    '09995556677', NULL,                  'Toril, Davao City'),
('Grace Villanueva', '09186667788', 'grace.v@email.com',   'Lanang, Davao City'),
('Holy Cross Office','09224443322', 'office@hcdc.local',   'Sta. Ana Ave., Davao City');

INSERT INTO devices (customer_id, device_type, brand, model, serial_number) VALUES
(1, 'Laptop',     'Acer',    'Aspire 5 A515',   'ACR-A515-0091'),
(1, 'Smartphone', 'Samsung', 'Galaxy A54',      NULL),
(2, 'Laptop',     'ASUS',    'VivoBook 15',     'ASU-VB15-7781'),
(3, 'Desktop',    'Custom',  'Ryzen 5 Build',   NULL),
(4, 'Printer',    'Epson',   'L3210',           'EPS-L3210-5523'),
(5, 'Desktop',    'Lenovo',  'ThinkCentre M70', 'LEN-M70-1102'),
(5, 'Monitor',    'Dell',    'P2422H',          'DEL-P24-3390');

INSERT INTO services (service_name, description, base_price, is_active) VALUES
('Diagnostics',           'Full hardware and software check-up',           300.00, 1),
('OS Reformat & Install', 'Backup, reformat, install OS and drivers',       800.00, 1),
('Virus Removal',         'Malware scan, removal and cleanup',             500.00, 1),
('Screen Replacement',    'Replace cracked or dead display panel',        2500.00, 1),
('Printer Head Cleaning', 'Deep cleaning of print head and ink lines',      450.00, 1),
('Hardware Upgrade',      'Install RAM, SSD or other components (labor)',   600.00, 1),
('Data Recovery',         'Recover files from failing drives',            1500.00, 0);

-- Display codes: prefix + id padded to 3 digits; ids past 999 are not cut (LPAD alone would truncate them).
UPDATE users     SET user_code     = CONCAT('U-', IF(id < 1000, LPAD(id, 3, '0'), id));
UPDATE customers SET customer_code = CONCAT('C-', IF(id < 1000, LPAD(id, 3, '0'), id));
UPDATE devices   SET device_code   = CONCAT('D-', IF(id < 1000, LPAD(id, 3, '0'), id));
UPDATE services  SET service_code  = CONCAT('S-', IF(id < 1000, LPAD(id, 3, '0'), id));

INSERT INTO tickets (ticket_code, device_id, service_id, technician_id, issue_description, status, priority, total_cost, date_received, due_date, released_at) VALUES
('T-001', 1, 2, 2, 'Very slow boot, Windows keeps crashing after update.',      'released',   'normal', 800.00,  '2026-11-02', '2026-11-05', '2026-11-05 15:20:00'),
('T-002', 3, 4, 3, 'Screen cracked after drop, lower half not displaying.',     'in_repair',  'urgent', 2800.00, '2026-11-10', '2026-11-17', NULL),
('T-003', 5, 5, 2, 'Prints have streaks and missing colors.',                   'ready',      'low',    450.00,  '2026-11-12', '2026-11-15', NULL),
('T-004', 4, 1, NULL, 'PC turns on but no display, beeps three times.',         'pending',    'normal', 300.00,  '2026-11-15', '2026-11-22', NULL),
('T-005', 6, 3, 3, 'Pop-ups everywhere, antivirus disabled by itself.',         'diagnosing', 'urgent', 500.00,  '2026-11-16', '2026-11-18', NULL),
('T-006', 2, 1, 2, 'Phone overheats while charging.',                           'cancelled',  'low',    300.00,  '2026-11-18', NULL,         NULL),
('T-007', 7, 1, NULL, 'Monitor flickers when brightness is above 50%.',         'pending',    'normal', 300.00,  '2026-11-19', '2026-11-26', NULL);

INSERT INTO ticket_notes (ticket_id, user_id, note, created_at) VALUES
(1, 2, 'Status changed: Pending → In Repair. Backed up user files to external drive.', '2026-11-03 10:15:00'),
(1, 2, 'Status changed: In Repair → Ready for Pickup. Windows 11 installed with drivers.', '2026-11-04 16:40:00'),
(1, 1, 'Status changed: Ready for Pickup → Released. Paid in cash.', '2026-11-05 15:20:00'),
(2, 3, 'Status changed: Pending → In Repair. Replacement panel ordered, arriving Nov 14.', '2026-11-11 09:00:00'),
(3, 2, 'Status changed: Diagnosing → Ready for Pickup. Ran 3 cleaning cycles, test print OK.', '2026-11-13 14:05:00'),
(5, 3, 'Status changed: Pending → Diagnosing. Found 2 trojans, running full scan.', '2026-11-16 13:30:00');

INSERT INTO ticket_proofs (ticket_id, user_id, file_name, media_type, stage, mime_type, file_size, caption, created_at) VALUES
(1, 2, 'sample_t001_before.png', 'photo', 'before', 'image/png', 18006, 'Sample photo (demo data)', '2026-11-02 10:05:00'),
(1, 2, 'sample_t001_after.png',  'photo', 'after',  'image/png', 17767, 'Sample photo (demo data)', '2026-11-04 16:35:00'),
(2, 3, 'sample_t002_before.png', 'photo', 'before', 'image/png', 19546, 'Sample photo (demo data)', '2026-11-10 09:40:00'),
(3, 2, 'sample_t003_before.png', 'photo', 'before', 'image/png', 17618, 'Sample photo (demo data)', '2026-11-12 11:20:00'),
(3, 2, 'sample_t003_after.png',  'photo', 'after',  'image/png', 17384, 'Sample photo (demo data)', '2026-11-13 14:00:00'),
(5, 3, 'sample_t005_before.png', 'photo', 'before', 'image/png', 19015, 'Sample photo (demo data)', '2026-11-16 13:20:00');
