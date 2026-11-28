-- phpMyAdmin SQL Dump
-- version 5.2.1-1.el8
-- https://www.phpmyadmin.net/
--
-- Хост: localhost
-- Время создания: Ноя 28 2026 г., 23:46
-- Версия сервера: 5.7.44-48
-- Версия PHP: 8.2.36

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- База данных: `u1677858_report`
--

-- --------------------------------------------------------

--
-- Структура таблицы `comm_report_avtik`
--

CREATE TABLE `comm_report_avtik` (
  `id` int(11) NOT NULL,
  `id_report` text NOT NULL,
  `comm_kassa_ytro` text NOT NULL,
  `comm_zakypka` text NOT NULL,
  `comm_rashod` text NOT NULL,
  `comm_prihod` text NOT NULL,
  `comm_inkassaciya` text NOT NULL,
  `comm_virychka` text NOT NULL,
  `comm_bn` text NOT NULL,
  `comm_kassa_vecher` text NOT NULL,
  `comm_skidki` text NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=cp1251;

-- --------------------------------------------------------

--
-- Структура таблицы `employees`
--

CREATE TABLE `employees` (
  `id` int(11) NOT NULL,
  `last_name` varchar(100) NOT NULL,
  `first_name` varchar(100) NOT NULL,
  `phone` varchar(20) NOT NULL,
  `password` varchar(255) NOT NULL,
  `store` varchar(100) NOT NULL,
  `additional_store` varchar(100) DEFAULT NULL,
  `additional_store_2` varchar(100) DEFAULT NULL,
  `role` enum('employee','manager','deputy','admin') DEFAULT 'employee',
  `hire_date` date NOT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `is_active` tinyint(1) DEFAULT '1'
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Структура таблицы `employeesnew`
--

CREATE TABLE `employeesnew` (
  `id` int(11) NOT NULL,
  `login` text NOT NULL,
  `password` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `firstName` text NOT NULL,
  `lastName` text NOT NULL,
  `shop` int(11) NOT NULL,
  `dostyp` text NOT NULL,
  `rights` int(11) NOT NULL,
  `creater` text NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=cp1251;

-- --------------------------------------------------------

--
-- Структура таблицы `employeestest`
--

CREATE TABLE `employeestest` (
  `id` int(11) NOT NULL,
  `last_name` varchar(100) NOT NULL,
  `first_name` varchar(100) NOT NULL,
  `phone` varchar(20) NOT NULL,
  `password` varchar(255) NOT NULL,
  `store` varchar(100) NOT NULL,
  `role` enum('employee','manager','deputy','admin') DEFAULT 'employee',
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `is_active` tinyint(1) DEFAULT '1'
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Структура таблицы `employee_dashboard_data`
--

CREATE TABLE `employee_dashboard_data` (
  `id` int(11) NOT NULL,
  `employee_id` int(11) NOT NULL,
  `month` int(11) NOT NULL,
  `year` int(11) NOT NULL,
  `late_count` int(11) DEFAULT '0',
  `monthly_sales` decimal(10,2) DEFAULT '0.00',
  `sales_target` decimal(10,2) DEFAULT '0.00',
  `rating` decimal(3,2) DEFAULT '0.00',
  `reports_count` int(11) DEFAULT '0',
  `total_working_days` int(11) DEFAULT '0',
  `last_month_sales` decimal(10,2) DEFAULT '0.00',
  `total_employees` int(11) DEFAULT '0',
  `user_rank` int(11) DEFAULT '0',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Структура таблицы `expired_products`
--

CREATE TABLE `expired_products` (
  `id` int(11) NOT NULL,
  `store` varchar(50) NOT NULL,
  `product_name` varchar(255) NOT NULL,
  `product_kod` varchar(11) DEFAULT NULL,
  `expiry_date` date NOT NULL,
  `quantity` int(11) NOT NULL DEFAULT '0',
  `comment` text,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Структура таблицы `expired_products_log`
--

CREATE TABLE `expired_products_log` (
  `id` int(11) NOT NULL,
  `product_id` int(11) DEFAULT NULL,
  `action` varchar(20) NOT NULL COMMENT 'add, update, delete',
  `old_data` text COMMENT 'старые данные в JSON',
  `new_data` text COMMENT 'новые данные в JSON',
  `changed_by` int(11) NOT NULL,
  `changed_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Структура таблицы `incassation_checks`
--

CREATE TABLE `incassation_checks` (
  `id` int(11) NOT NULL,
  `report_id` int(11) NOT NULL,
  `is_checked` tinyint(1) NOT NULL DEFAULT '0',
  `checked_by` int(11) DEFAULT NULL,
  `checked_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Структура таблицы `ip_store_mapping`
--

CREATE TABLE `ip_store_mapping` (
  `id` int(11) NOT NULL,
  `ip_address` varchar(45) NOT NULL,
  `store_name` varchar(100) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Структура таблицы `item`
--

CREATE TABLE `item` (
  `id` int(11) NOT NULL,
  `item_name` text NOT NULL,
  `item_date` date NOT NULL,
  `statys` int(11) NOT NULL,
  `shop` int(11) NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=cp1251;

-- --------------------------------------------------------

--
-- Структура таблицы `itemlog`
--

CREATE TABLE `itemlog` (
  `id` int(11) NOT NULL,
  `itemlog_name` text NOT NULL,
  `itemlog_date` date NOT NULL,
  `shop` int(11) NOT NULL,
  `user` text NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=cp1251;

-- --------------------------------------------------------

--
-- Структура таблицы `item_1`
--

CREATE TABLE `item_1` (
  `id` int(11) NOT NULL,
  `name` text NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Структура таблицы `item_dann`
--

CREATE TABLE `item_dann` (
  `id_ai` int(11) NOT NULL,
  `id` int(11) NOT NULL,
  `name` text NOT NULL,
  `shop` text NOT NULL,
  `ostatok` int(11) NOT NULL,
  `oper` text NOT NULL,
  `date` date NOT NULL,
  `colvo` int(11) NOT NULL,
  `prihod` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Структура таблицы `late_records`
--

CREATE TABLE `late_records` (
  `id` int(11) NOT NULL,
  `employee_id` int(11) NOT NULL,
  `store` varchar(100) NOT NULL,
  `work_date` date NOT NULL,
  `arrival_time` time NOT NULL,
  `departure_time` time DEFAULT NULL,
  `late_reason` text,
  `is_excused` tinyint(1) DEFAULT '0',
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `has_bonus` tinyint(1) DEFAULT '0'
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Структура таблицы `late_rules`
--

CREATE TABLE `late_rules` (
  `id` int(11) NOT NULL,
  `store` varchar(50) NOT NULL DEFAULT 'all',
  `late_rule_time` time NOT NULL DEFAULT '10:00:00',
  `bonus_rule_time` time NOT NULL DEFAULT '09:45:00',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Структура таблицы `lottery_processed`
--

CREATE TABLE `lottery_processed` (
  `id` int(11) NOT NULL,
  `draw_date` date NOT NULL,
  `processed_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Структура таблицы `lottery_settings`
--

CREATE TABLE `lottery_settings` (
  `id` int(11) NOT NULL,
  `setting_key` varchar(50) NOT NULL,
  `setting_value` text,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Структура таблицы `lottery_winners`
--

CREATE TABLE `lottery_winners` (
  `id` int(11) NOT NULL,
  `employee_id` int(11) NOT NULL,
  `draw_date` date NOT NULL,
  `amount` decimal(10,2) DEFAULT '1000.00',
  `is_fake` tinyint(1) DEFAULT '0',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Структура таблицы `pet_orders`
--

CREATE TABLE `pet_orders` (
  `id` int(11) NOT NULL,
  `store` varchar(100) NOT NULL,
  `size_05` int(11) DEFAULT '0',
  `size_1` int(11) DEFAULT '0',
  `size_15` int(11) DEFAULT '0',
  `employee_id` int(11) NOT NULL,
  `order_date` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `status` enum('pending','sent') NOT NULL DEFAULT 'pending',
  `updated_at` datetime DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Структура таблицы `plan`
--

CREATE TABLE `plan` (
  `id` int(11) NOT NULL,
  `mesyac` date NOT NULL,
  `plan` int(11) NOT NULL,
  `shop` int(11) NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=cp1251;

-- --------------------------------------------------------

--
-- Структура таблицы `report`
--

CREATE TABLE `report` (
  `id` int(11) NOT NULL,
  `shop` int(11) NOT NULL,
  `data_report` date NOT NULL,
  `vremya` int(11) NOT NULL,
  `kassa_ytro` text NOT NULL,
  `zakypka` text NOT NULL,
  `rashod` text NOT NULL,
  `prihod` text NOT NULL,
  `inkassaciya` text NOT NULL,
  `virychka` int(11) NOT NULL,
  `bn` text NOT NULL,
  `kassa_vecher` text NOT NULL,
  `skidki` text NOT NULL,
  `otvetstvennyi` text NOT NULL,
  `vecher_1c` text NOT NULL,
  `kassa` text NOT NULL,
  `data_real` date NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=cp1251;

-- --------------------------------------------------------

--
-- Структура таблицы `reports`
--

CREATE TABLE `reports` (
  `id` int(11) NOT NULL,
  `employee_id` int(11) NOT NULL,
  `report_date` date NOT NULL,
  `store` varchar(100) NOT NULL,
  `cash_start` int(11) NOT NULL DEFAULT '0',
  `purchase` int(11) NOT NULL DEFAULT '0',
  `purchase_comment` text,
  `expense` int(11) NOT NULL DEFAULT '0',
  `expense_comment` text,
  `income` int(11) NOT NULL DEFAULT '0',
  `encashment` int(11) NOT NULL DEFAULT '0',
  `revenue` int(11) NOT NULL DEFAULT '0',
  `cashless` int(11) NOT NULL DEFAULT '0',
  `cash_end` int(11) NOT NULL DEFAULT '0',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Структура таблицы `reportsnew`
--

CREATE TABLE `reportsnew` (
  `id` int(11) NOT NULL,
  `store` varchar(100) NOT NULL,
  `report_date` date NOT NULL,
  `cash_start` int(11) NOT NULL DEFAULT '0',
  `purchase` int(11) NOT NULL DEFAULT '0',
  `purchase_comment` text,
  `expense` int(11) NOT NULL DEFAULT '0',
  `expense_comment` text,
  `income` int(11) NOT NULL DEFAULT '0',
  `encashment` int(11) NOT NULL DEFAULT '0',
  `revenue` int(11) NOT NULL DEFAULT '0',
  `cashless` int(11) NOT NULL DEFAULT '0',
  `cash_end` int(11) NOT NULL DEFAULT '0',
  `employee_id` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `co2_full` int(11) DEFAULT '0',
  `co2_empty` int(11) DEFAULT '0',
  `nitrogen_full` int(11) DEFAULT '0',
  `nitrogen_empty` int(11) DEFAULT '0'
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Структура таблицы `reportsnew_old`
--

CREATE TABLE `reportsnew_old` (
  `id` int(11) NOT NULL,
  `store` varchar(100) CHARACTER SET cp1251 NOT NULL,
  `report_date` date NOT NULL,
  `cash_start` int(11) NOT NULL DEFAULT '0',
  `purchase` int(11) NOT NULL DEFAULT '0',
  `purchase_comment` text,
  `expense` int(11) NOT NULL DEFAULT '0',
  `expense_comment` text,
  `income` int(11) NOT NULL DEFAULT '0',
  `encashment` int(11) NOT NULL DEFAULT '0',
  `revenue` int(11) NOT NULL DEFAULT '0',
  `cashless` int(11) NOT NULL DEFAULT '0',
  `cash_end` int(11) NOT NULL DEFAULT '0',
  `employee_id` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Структура таблицы `reportsnew_rez`
--

CREATE TABLE `reportsnew_rez` (
  `id` int(11) NOT NULL,
  `store` varchar(100) NOT NULL,
  `report_date` date NOT NULL,
  `cash_start` int(11) NOT NULL DEFAULT '0',
  `purchase` int(11) NOT NULL DEFAULT '0',
  `purchase_comment` text,
  `expense` int(11) NOT NULL DEFAULT '0',
  `expense_comment` text,
  `income` int(11) NOT NULL DEFAULT '0',
  `encashment` int(11) NOT NULL DEFAULT '0',
  `revenue` int(11) NOT NULL DEFAULT '0',
  `cashless` int(11) NOT NULL DEFAULT '0',
  `cash_end` int(11) NOT NULL DEFAULT '0',
  `employee_id` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Структура таблицы `reportsnew_rez290426`
--

CREATE TABLE `reportsnew_rez290426` (
  `id` int(11) NOT NULL,
  `store` varchar(100) NOT NULL,
  `report_date` date NOT NULL,
  `cash_start` int(11) NOT NULL DEFAULT '0',
  `purchase` int(11) NOT NULL DEFAULT '0',
  `purchase_comment` text,
  `expense` int(11) NOT NULL DEFAULT '0',
  `expense_comment` text,
  `income` int(11) NOT NULL DEFAULT '0',
  `encashment` int(11) NOT NULL DEFAULT '0',
  `revenue` int(11) NOT NULL DEFAULT '0',
  `cashless` int(11) NOT NULL DEFAULT '0',
  `cash_end` int(11) NOT NULL DEFAULT '0',
  `employee_id` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Структура таблицы `report_avtik`
--

CREATE TABLE `report_avtik` (
  `id` int(11) NOT NULL,
  `shop` varchar(100) NOT NULL,
  `data_report` date NOT NULL,
  `vremya` int(11) NOT NULL DEFAULT '0',
  `kassa_ytro` int(11) NOT NULL,
  `zakypka` int(11) NOT NULL DEFAULT '0',
  `purchase_comment` text,
  `rashod` int(11) NOT NULL DEFAULT '0',
  `expense_comment` text,
  `prihod` int(11) DEFAULT '0',
  `inkassaciya` int(11) NOT NULL DEFAULT '0',
  `virychka` int(11) NOT NULL,
  `bn` int(11) NOT NULL,
  `kassa_vecher` int(11) NOT NULL,
  `skidki` int(11) NOT NULL DEFAULT '0',
  `otvetstvennyi` int(11) NOT NULL,
  `vecher_1c` int(11) NOT NULL DEFAULT '0',
  `kassa` text CHARACTER SET cp1251 NOT NULL,
  `data_real` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `co2_full` int(11) DEFAULT '0',
  `co2_empty` int(11) DEFAULT '0',
  `nitrogen_full` int(11) DEFAULT '0',
  `nitrogen_empty` int(11) DEFAULT '0'
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Структура таблицы `report_avtik_old`
--

CREATE TABLE `report_avtik_old` (
  `id` int(11) NOT NULL,
  `shop` int(11) NOT NULL,
  `data_report` date NOT NULL,
  `vremya` int(11) NOT NULL,
  `kassa_ytro` text NOT NULL,
  `zakypka` text NOT NULL,
  `purchase_comment` text NOT NULL,
  `rashod` text NOT NULL,
  `expense_comment` text NOT NULL,
  `prihod` text NOT NULL,
  `inkassaciya` text NOT NULL,
  `virychka` int(11) NOT NULL,
  `bn` text NOT NULL,
  `kassa_vecher` text NOT NULL,
  `skidki` text NOT NULL,
  `otvetstvennyi` text NOT NULL,
  `vecher_1c` text NOT NULL,
  `kassa` text NOT NULL,
  `data_real` date NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=cp1251;

-- --------------------------------------------------------

--
-- Структура таблицы `report_history`
--

CREATE TABLE `report_history` (
  `id` int(11) NOT NULL,
  `report_id` int(11) NOT NULL,
  `changed_by` int(11) NOT NULL,
  `changed_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `field_name` varchar(50) NOT NULL,
  `old_value` text,
  `new_value` text
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Структура таблицы `report_history_rez`
--

CREATE TABLE `report_history_rez` (
  `id` int(11) NOT NULL,
  `report_id` int(11) NOT NULL,
  `changed_by` int(11) NOT NULL,
  `changed_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `field_name` varchar(50) NOT NULL,
  `old_value` text,
  `new_value` text
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Структура таблицы `sales_data`
--

CREATE TABLE `sales_data` (
  `id` int(11) NOT NULL,
  `store_id` int(11) NOT NULL,
  `sale_date` date NOT NULL,
  `cash_amount` int(11) NOT NULL DEFAULT '0',
  `card_amount` int(11) NOT NULL DEFAULT '0',
  `total_amount` int(11) NOT NULL DEFAULT '0',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Структура таблицы `sales_data_arhive_180826`
--

CREATE TABLE `sales_data_arhive_180826` (
  `id` int(11) NOT NULL,
  `store_id` int(11) NOT NULL,
  `sale_date` date NOT NULL,
  `cash_amount` int(11) NOT NULL DEFAULT '0',
  `card_amount` int(11) NOT NULL DEFAULT '0',
  `total_amount` int(11) NOT NULL DEFAULT '0',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Структура таблицы `sessions`
--

CREATE TABLE `sessions` (
  `id` int(11) NOT NULL,
  `employee_id` int(11) NOT NULL,
  `token` varchar(255) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `expires_at` timestamp NOT NULL DEFAULT '0000-00-00 00:00:00'
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Структура таблицы `shops`
--

CREATE TABLE `shops` (
  `id` int(11) NOT NULL,
  `shop_name` text NOT NULL,
  `cheki` int(11) NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=cp1251;

-- --------------------------------------------------------

--
-- Структура таблицы `stores`
--

CREATE TABLE `stores` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `address` text,
  `is_active` tinyint(1) DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Структура таблицы `tabl_avtik`
--

CREATE TABLE `tabl_avtik` (
  `id` int(11) NOT NULL,
  `name` text NOT NULL,
  `gradys` text NOT NULL,
  `plot` text NOT NULL,
  `hit` text NOT NULL,
  `new` text NOT NULL,
  `cena_avtik` int(11) NOT NULL,
  `cena_kiev` int(11) NOT NULL,
  `sort` int(11) NOT NULL,
  `activ` text NOT NULL,
  `top` int(11) NOT NULL,
  `temnoe` text NOT NULL,
  `statys` int(11) NOT NULL,
  `nalichie` text NOT NULL,
  `image` text NOT NULL,
  `zavod` text NOT NULL,
  `opis` text NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Структура таблицы `tabl_kiev`
--

CREATE TABLE `tabl_kiev` (
  `id` int(11) NOT NULL,
  `name` text NOT NULL,
  `gradys` text NOT NULL,
  `plot` text NOT NULL,
  `hit` text NOT NULL,
  `new` text NOT NULL,
  `cena` int(11) NOT NULL,
  `cena_new` text NOT NULL,
  `sort` int(11) NOT NULL,
  `activ` text NOT NULL,
  `top` int(11) NOT NULL,
  `temnoe` text NOT NULL,
  `statys` int(11) NOT NULL,
  `nalichie` text NOT NULL,
  `image` text NOT NULL,
  `zavod` text NOT NULL,
  `opis` text NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Структура таблицы `tabl_strog`
--

CREATE TABLE `tabl_strog` (
  `id` int(11) NOT NULL,
  `name` text NOT NULL,
  `gradys` text NOT NULL,
  `plot` text NOT NULL,
  `hit` text NOT NULL,
  `new` text NOT NULL,
  `cena` int(11) NOT NULL,
  `cena_new` varchar(11) NOT NULL,
  `sort` int(11) NOT NULL,
  `activ` text NOT NULL,
  `top` int(11) NOT NULL,
  `temnoe` text NOT NULL,
  `statys` int(11) NOT NULL,
  `nalichie` text NOT NULL,
  `image` text NOT NULL,
  `zavod` text NOT NULL,
  `opis` text NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Структура таблицы `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `login` text NOT NULL,
  `password` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `firstName` text NOT NULL,
  `lastName` text NOT NULL,
  `shop` int(11) NOT NULL,
  `dostyp` text NOT NULL,
  `rights` int(11) NOT NULL,
  `creater` text NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=cp1251;

-- --------------------------------------------------------

--
-- Структура таблицы `users_rez`
--

CREATE TABLE `users_rez` (
  `id` int(11) NOT NULL,
  `login` text NOT NULL,
  `password` text NOT NULL,
  `firstName` text NOT NULL,
  `lastName` text NOT NULL,
  `shop` int(11) NOT NULL,
  `dostyp` text NOT NULL,
  `rights` int(11) NOT NULL,
  `creater` text NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=cp1251;

--
-- Индексы сохранённых таблиц
--

--
-- Индексы таблицы `comm_report_avtik`
--
ALTER TABLE `comm_report_avtik`
  ADD PRIMARY KEY (`id`);

--
-- Индексы таблицы `employees`
--
ALTER TABLE `employees`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `phone` (`phone`),
  ADD KEY `created_by` (`created_by`),
  ADD KEY `idx_employees_role` (`role`),
  ADD KEY `idx_employees_active` (`is_active`),
  ADD KEY `fk_employee_store` (`store`),
  ADD KEY `fk_employee_additional_store` (`additional_store`),
  ADD KEY `fk_employee_additional_store_2` (`additional_store_2`);

--
-- Индексы таблицы `employeesnew`
--
ALTER TABLE `employeesnew`
  ADD PRIMARY KEY (`id`);

--
-- Индексы таблицы `employeestest`
--
ALTER TABLE `employeestest`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `phone` (`phone`),
  ADD KEY `created_by` (`created_by`),
  ADD KEY `idx_employees_role` (`role`),
  ADD KEY `idx_employees_active` (`is_active`),
  ADD KEY `fk_employee_store` (`store`);

--
-- Индексы таблицы `employee_dashboard_data`
--
ALTER TABLE `employee_dashboard_data`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_employee_month_year` (`employee_id`,`month`,`year`);

--
-- Индексы таблицы `expired_products`
--
ALTER TABLE `expired_products`
  ADD PRIMARY KEY (`id`),
  ADD KEY `store` (`store`),
  ADD KEY `expiry_date` (`expiry_date`),
  ADD KEY `created_by` (`created_by`);

--
-- Индексы таблицы `expired_products_log`
--
ALTER TABLE `expired_products_log`
  ADD PRIMARY KEY (`id`);

--
-- Индексы таблицы `incassation_checks`
--
ALTER TABLE `incassation_checks`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `report_id` (`report_id`),
  ADD KEY `checked_by` (`checked_by`);

--
-- Индексы таблицы `ip_store_mapping`
--
ALTER TABLE `ip_store_mapping`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_ip` (`ip_address`);

--
-- Индексы таблицы `item`
--
ALTER TABLE `item`
  ADD PRIMARY KEY (`id`);

--
-- Индексы таблицы `itemlog`
--
ALTER TABLE `itemlog`
  ADD PRIMARY KEY (`id`);

--
-- Индексы таблицы `item_1`
--
ALTER TABLE `item_1`
  ADD PRIMARY KEY (`id`);

--
-- Индексы таблицы `item_dann`
--
ALTER TABLE `item_dann`
  ADD PRIMARY KEY (`id_ai`);

--
-- Индексы таблицы `late_records`
--
ALTER TABLE `late_records`
  ADD PRIMARY KEY (`id`),
  ADD KEY `created_by` (`created_by`),
  ADD KEY `idx_late_employee_date` (`employee_id`,`work_date`),
  ADD KEY `idx_late_store_date` (`store`,`work_date`),
  ADD KEY `idx_late_date` (`work_date`);

--
-- Индексы таблицы `late_rules`
--
ALTER TABLE `late_rules`
  ADD PRIMARY KEY (`id`);

--
-- Индексы таблицы `lottery_processed`
--
ALTER TABLE `lottery_processed`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `draw_date` (`draw_date`);

--
-- Индексы таблицы `lottery_settings`
--
ALTER TABLE `lottery_settings`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `setting_key` (`setting_key`);

--
-- Индексы таблицы `lottery_winners`
--
ALTER TABLE `lottery_winners`
  ADD PRIMARY KEY (`id`),
  ADD KEY `draw_date` (`draw_date`);

--
-- Индексы таблицы `pet_orders`
--
ALTER TABLE `pet_orders`
  ADD PRIMARY KEY (`id`),
  ADD KEY `store` (`store`),
  ADD KEY `order_date` (`order_date`),
  ADD KEY `idx_status` (`status`);

--
-- Индексы таблицы `plan`
--
ALTER TABLE `plan`
  ADD PRIMARY KEY (`id`);

--
-- Индексы таблицы `report`
--
ALTER TABLE `report`
  ADD UNIQUE KEY `id` (`id`);

--
-- Индексы таблицы `reports`
--
ALTER TABLE `reports`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_reports_date` (`report_date`),
  ADD KEY `idx_reports_employee` (`employee_id`),
  ADD KEY `idx_reports_store` (`store`);

--
-- Индексы таблицы `reportsnew`
--
ALTER TABLE `reportsnew`
  ADD PRIMARY KEY (`id`),
  ADD KEY `employee_id` (`employee_id`),
  ADD KEY `report_date` (`report_date`),
  ADD KEY `store` (`store`),
  ADD KEY `idx_reports_date` (`report_date`),
  ADD KEY `idx_reports_employee` (`employee_id`),
  ADD KEY `idx_reports_store` (`store`);

--
-- Индексы таблицы `reportsnew_old`
--
ALTER TABLE `reportsnew_old`
  ADD PRIMARY KEY (`id`),
  ADD KEY `employee_id` (`employee_id`),
  ADD KEY `report_date` (`report_date`),
  ADD KEY `store` (`store`),
  ADD KEY `idx_reports_date` (`report_date`),
  ADD KEY `idx_reports_employee` (`employee_id`),
  ADD KEY `idx_reports_store` (`store`);

--
-- Индексы таблицы `reportsnew_rez`
--
ALTER TABLE `reportsnew_rez`
  ADD PRIMARY KEY (`id`),
  ADD KEY `employee_id` (`employee_id`),
  ADD KEY `report_date` (`report_date`),
  ADD KEY `store` (`store`),
  ADD KEY `idx_reports_date` (`report_date`),
  ADD KEY `idx_reports_employee` (`employee_id`),
  ADD KEY `idx_reports_store` (`store`);

--
-- Индексы таблицы `reportsnew_rez290426`
--
ALTER TABLE `reportsnew_rez290426`
  ADD PRIMARY KEY (`id`),
  ADD KEY `employee_id` (`employee_id`),
  ADD KEY `report_date` (`report_date`),
  ADD KEY `store` (`store`),
  ADD KEY `idx_reports_date` (`report_date`),
  ADD KEY `idx_reports_employee` (`employee_id`),
  ADD KEY `idx_reports_store` (`store`);

--
-- Индексы таблицы `report_avtik`
--
ALTER TABLE `report_avtik`
  ADD UNIQUE KEY `id` (`id`);

--
-- Индексы таблицы `report_avtik_old`
--
ALTER TABLE `report_avtik_old`
  ADD UNIQUE KEY `id` (`id`);

--
-- Индексы таблицы `report_history`
--
ALTER TABLE `report_history`
  ADD PRIMARY KEY (`id`),
  ADD KEY `changed_by` (`changed_by`),
  ADD KEY `report_history_ibfk_1` (`report_id`);

--
-- Индексы таблицы `report_history_rez`
--
ALTER TABLE `report_history_rez`
  ADD PRIMARY KEY (`id`),
  ADD KEY `changed_by` (`changed_by`),
  ADD KEY `report_history_ibfk_1` (`report_id`);

--
-- Индексы таблицы `sales_data`
--
ALTER TABLE `sales_data`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_store_date` (`store_id`,`sale_date`);

--
-- Индексы таблицы `sales_data_arhive_180826`
--
ALTER TABLE `sales_data_arhive_180826`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_store_date` (`store_id`,`sale_date`);

--
-- Индексы таблицы `sessions`
--
ALTER TABLE `sessions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `token` (`token`),
  ADD KEY `employee_id` (`employee_id`);

--
-- Индексы таблицы `shops`
--
ALTER TABLE `shops`
  ADD PRIMARY KEY (`id`);

--
-- Индексы таблицы `stores`
--
ALTER TABLE `stores`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `name` (`name`);

--
-- Индексы таблицы `tabl_avtik`
--
ALTER TABLE `tabl_avtik`
  ADD PRIMARY KEY (`id`);

--
-- Индексы таблицы `tabl_kiev`
--
ALTER TABLE `tabl_kiev`
  ADD PRIMARY KEY (`id`);

--
-- Индексы таблицы `tabl_strog`
--
ALTER TABLE `tabl_strog`
  ADD PRIMARY KEY (`id`);

--
-- Индексы таблицы `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`);

--
-- Индексы таблицы `users_rez`
--
ALTER TABLE `users_rez`
  ADD PRIMARY KEY (`id`);

--
-- AUTO_INCREMENT для сохранённых таблиц
--

--
-- AUTO_INCREMENT для таблицы `comm_report_avtik`
--
ALTER TABLE `comm_report_avtik`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `employees`
--
ALTER TABLE `employees`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `employeesnew`
--
ALTER TABLE `employeesnew`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `employeestest`
--
ALTER TABLE `employeestest`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `employee_dashboard_data`
--
ALTER TABLE `employee_dashboard_data`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `expired_products`
--
ALTER TABLE `expired_products`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `expired_products_log`
--
ALTER TABLE `expired_products_log`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `incassation_checks`
--
ALTER TABLE `incassation_checks`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `ip_store_mapping`
--
ALTER TABLE `ip_store_mapping`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `item`
--
ALTER TABLE `item`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `itemlog`
--
ALTER TABLE `itemlog`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `item_1`
--
ALTER TABLE `item_1`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `item_dann`
--
ALTER TABLE `item_dann`
  MODIFY `id_ai` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `late_records`
--
ALTER TABLE `late_records`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `late_rules`
--
ALTER TABLE `late_rules`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `lottery_processed`
--
ALTER TABLE `lottery_processed`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `lottery_settings`
--
ALTER TABLE `lottery_settings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `lottery_winners`
--
ALTER TABLE `lottery_winners`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `pet_orders`
--
ALTER TABLE `pet_orders`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `plan`
--
ALTER TABLE `plan`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `report`
--
ALTER TABLE `report`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `reports`
--
ALTER TABLE `reports`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `reportsnew`
--
ALTER TABLE `reportsnew`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `reportsnew_old`
--
ALTER TABLE `reportsnew_old`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `reportsnew_rez`
--
ALTER TABLE `reportsnew_rez`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `reportsnew_rez290426`
--
ALTER TABLE `reportsnew_rez290426`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `report_avtik`
--
ALTER TABLE `report_avtik`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `report_avtik_old`
--
ALTER TABLE `report_avtik_old`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `report_history`
--
ALTER TABLE `report_history`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `report_history_rez`
--
ALTER TABLE `report_history_rez`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `sales_data`
--
ALTER TABLE `sales_data`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `sales_data_arhive_180826`
--
ALTER TABLE `sales_data_arhive_180826`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `sessions`
--
ALTER TABLE `sessions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `shops`
--
ALTER TABLE `shops`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `stores`
--
ALTER TABLE `stores`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `tabl_avtik`
--
ALTER TABLE `tabl_avtik`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `tabl_kiev`
--
ALTER TABLE `tabl_kiev`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `tabl_strog`
--
ALTER TABLE `tabl_strog`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `users_rez`
--
ALTER TABLE `users_rez`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- Ограничения внешнего ключа сохраненных таблиц
--

--
-- Ограничения внешнего ключа таблицы `employees`
--
ALTER TABLE `employees`
  ADD CONSTRAINT `employees_ibfk_1` FOREIGN KEY (`created_by`) REFERENCES `employees` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_employee_additional_store` FOREIGN KEY (`additional_store`) REFERENCES `stores` (`name`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_employee_additional_store_2` FOREIGN KEY (`additional_store_2`) REFERENCES `stores` (`name`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_employee_store` FOREIGN KEY (`store`) REFERENCES `stores` (`name`) ON UPDATE CASCADE;

--
-- Ограничения внешнего ключа таблицы `employee_dashboard_data`
--
ALTER TABLE `employee_dashboard_data`
  ADD CONSTRAINT `employee_dashboard_data_ibfk_1` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`) ON DELETE CASCADE;

--
-- Ограничения внешнего ключа таблицы `late_records`
--
ALTER TABLE `late_records`
  ADD CONSTRAINT `late_records_ibfk_1` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `late_records_ibfk_2` FOREIGN KEY (`created_by`) REFERENCES `employees` (`id`) ON DELETE SET NULL;

--
-- Ограничения внешнего ключа таблицы `reports`
--
ALTER TABLE `reports`
  ADD CONSTRAINT `fk_report_store` FOREIGN KEY (`store`) REFERENCES `stores` (`name`) ON UPDATE CASCADE,
  ADD CONSTRAINT `reports_ibfk_1` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`) ON DELETE CASCADE;

--
-- Ограничения внешнего ключа таблицы `report_history`
--
ALTER TABLE `report_history`
  ADD CONSTRAINT `report_history_ibfk_1` FOREIGN KEY (`report_id`) REFERENCES `reportsnew` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `report_history_ibfk_2` FOREIGN KEY (`changed_by`) REFERENCES `employees` (`id`) ON DELETE CASCADE;

--
-- Ограничения внешнего ключа таблицы `sales_data`
--
ALTER TABLE `sales_data`
  ADD CONSTRAINT `sales_data_ibfk_1` FOREIGN KEY (`store_id`) REFERENCES `stores` (`id`) ON DELETE CASCADE;

--
-- Ограничения внешнего ключа таблицы `sessions`
--
ALTER TABLE `sessions`
  ADD CONSTRAINT `sessions_ibfk_1` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
