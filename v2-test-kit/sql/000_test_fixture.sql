-- Только НОВАЯ пустая тестовая БД. Не является схемой действующего сайта.
-- Не импортировать вместе с настоящей таблицей employees.
CREATE TABLE employees (
 id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 phone VARCHAR(20) NOT NULL UNIQUE,
 password VARCHAR(255) NOT NULL,
 first_name VARCHAR(100) NOT NULL,
 last_name VARCHAR(100) NOT NULL,
 store VARCHAR(100) NOT NULL,
 role ENUM('employee','manager','deputy','admin') NOT NULL,
 is_active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE v2_fixture_marker (id INT PRIMARY KEY) ENGINE=InnoDB;
INSERT INTO v2_fixture_marker VALUES (1);
-- Фиктивные номера. Пароли только для изолированного теста.
INSERT INTO employees (phone,password,first_name,last_name,store,role) VALUES
 ('00000000001','Demo-only-1!','Тест','Продавец','Тестовый магазин','employee'),
 ('00000000002','Demo-only-2!','Тест','Менеджер','Тестовый магазин','manager'),
 ('00000000003','Demo-only-3!','Тест','Заместитель','Тестовый магазин','deputy'),
 ('00000000004','Demo-only-4!','Тест','Директор','Тестовый магазин','admin');
