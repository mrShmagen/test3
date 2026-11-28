-- Pivland V2 operations. Import ONLY into the separate test database.
SET NAMES utf8mb4;
CREATE TABLE IF NOT EXISTS late_records (
 id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, employee_id INT NOT NULL, store VARCHAR(100) NOT NULL,
 work_date DATE NOT NULL, arrival_time TIME NOT NULL, departure_time TIME NULL, late_reason TEXT,
 is_excused TINYINT(1) NOT NULL DEFAULT 0, created_by INT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 has_bonus TINYINT(1) NOT NULL DEFAULT 0, UNIQUE KEY uq_employee_day(employee_id,work_date), KEY idx_work_date(work_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS late_rules (
 id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, store VARCHAR(100) NOT NULL, late_rule_time TIME NOT NULL DEFAULT '10:00:00',
 bonus_rule_time TIME NOT NULL DEFAULT '09:45:00', created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, UNIQUE KEY uq_store(store)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT INTO late_rules(store,late_rule_time,bonus_rule_time) VALUES('all','10:00:00','09:45:00') ON DUPLICATE KEY UPDATE store=VALUES(store);
CREATE TABLE IF NOT EXISTS expired_products (
 id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, store VARCHAR(100) NOT NULL, product_name VARCHAR(255) NOT NULL,
 product_kod VARCHAR(11) NULL, expiry_date DATE NOT NULL, quantity INT NOT NULL DEFAULT 0, comment TEXT,
 created_by INT NULL, created_at DATETIME NULL, KEY idx_store_date(store,expiry_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS expired_products_log (
 id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, product_id INT NULL, action VARCHAR(20) NOT NULL, old_data TEXT, new_data TEXT,
 changed_by INT NOT NULL, changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_product(product_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS pet_orders (
 id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, store VARCHAR(100) NOT NULL, size_05 INT NOT NULL DEFAULT 0,
 size_1 INT NOT NULL DEFAULT 0, size_15 INT NOT NULL DEFAULT 0, employee_id INT NOT NULL,
 order_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, status ENUM('pending','sent') NOT NULL DEFAULT 'pending',
 updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP, KEY idx_store_status(store,status), KEY idx_order_date(order_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
