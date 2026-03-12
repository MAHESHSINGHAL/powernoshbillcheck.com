-- PowerNoshBillCheck.com Database Schema
-- MySQL 8.0+

SET NAMES utf8mb4;
SET time_zone = '+00:00';
SET foreign_key_checks = 0;

CREATE DATABASE IF NOT EXISTS `powernosh` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `powernosh`;

-- Users (all roles)
CREATE TABLE `users` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(150) NOT NULL,
  `email` VARCHAR(191) NOT NULL UNIQUE,
  `password` VARCHAR(255) NOT NULL,
  `role` ENUM('retailer','wholesaler','admin') NOT NULL DEFAULT 'retailer',
  `email_verified` TINYINT(1) NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE `email_verification_tokens` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT UNSIGNED NOT NULL,
  `token` VARCHAR(100) NOT NULL UNIQUE,
  `expires_at` DATETIME NOT NULL,
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `password_reset_tokens` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT UNSIGNED NOT NULL,
  `token` VARCHAR(100) NOT NULL UNIQUE,
  `expires_at` DATETIME NOT NULL,
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Retailer Profiles
CREATE TABLE `retailer_profiles` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT UNSIGNED NOT NULL UNIQUE,
  `business_name` VARCHAR(200),
  `gstin` VARCHAR(15),
  `phone` VARCHAR(20),
  `address` TEXT,
  `city` VARCHAR(100),
  `state` VARCHAR(100),
  `subscription_plan` ENUM('free','basic','pro','enterprise') NOT NULL DEFAULT 'free',
  `subscription_expires` DATE,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Wholesaler Records (can exist before claiming)
CREATE TABLE `wholesalers` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT UNSIGNED NULL UNIQUE,
  `business_name` VARCHAR(200) NOT NULL,
  `gstin` VARCHAR(15),
  `email` VARCHAR(191),
  `phone` VARCHAR(20),
  `address` TEXT,
  `city` VARCHAR(100),
  `state` VARCHAR(100),
  `status` ENUM('auto_registered','claimed','verified','suspended') NOT NULL DEFAULT 'auto_registered',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Retailer Email Accounts (IMAP)
CREATE TABLE `email_accounts` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `retailer_id` INT UNSIGNED NOT NULL,
  `label` VARCHAR(100),
  `email` VARCHAR(191) NOT NULL,
  `password_encrypted` TEXT NOT NULL,
  `imap_host` VARCHAR(200) NOT NULL,
  `imap_port` SMALLINT UNSIGNED NOT NULL DEFAULT 993,
  `imap_encryption` ENUM('ssl','tls','none') NOT NULL DEFAULT 'ssl',
  `last_fetched_at` DATETIME,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`retailer_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Trusted Wholesaler Emails (per retailer whitelist)
CREATE TABLE `trusted_wholesaler_emails` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `retailer_id` INT UNSIGNED NOT NULL,
  `email` VARCHAR(191) NOT NULL,
  `label` VARCHAR(150),
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `unique_retailer_email` (`retailer_id`, `email`),
  FOREIGN KEY (`retailer_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Products (canonical catalog)
CREATE TABLE `products` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(300) NOT NULL,
  `normalized_name` VARCHAR(300) NOT NULL,
  `category` VARCHAR(100),
  `unit` VARCHAR(30),
  `hsn_code` VARCHAR(10),
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX (`normalized_name`)
) ENGINE=InnoDB;

CREATE TABLE `product_aliases` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `product_id` INT UNSIGNED NOT NULL,
  `alias` VARCHAR(300) NOT NULL,
  `normalized_alias` VARCHAR(300) NOT NULL,
  FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE,
  INDEX (`normalized_alias`)
) ENGINE=InnoDB;

-- Bills
CREATE TABLE `bills` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `retailer_id` INT UNSIGNED NOT NULL,
  `wholesaler_id` INT UNSIGNED,
  `email_account_id` INT UNSIGNED,
  `message_id` VARCHAR(255),
  `bill_number` VARCHAR(100),
  `bill_date` DATE,
  `due_date` DATE,
  `subtotal` DECIMAL(12,2),
  `discount_amount` DECIMAL(12,2) DEFAULT 0,
  `tax_amount` DECIMAL(12,2) DEFAULT 0,
  `total_amount` DECIMAL(12,2),
  `currency` CHAR(3) NOT NULL DEFAULT 'INR',
  `raw_text` LONGTEXT,
  `parsed_data` JSON,
  `file_path` VARCHAR(500),
  `file_type` ENUM('pdf','csv','excel','html','text'),
  `parse_status` ENUM('pending','processing','parsed','failed','manual') NOT NULL DEFAULT 'pending',
  `parse_error` TEXT,
  `source` ENUM('email','manual_upload') NOT NULL DEFAULT 'email',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`retailer_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`wholesaler_id`) REFERENCES `wholesalers`(`id`) ON DELETE SET NULL,
  FOREIGN KEY (`email_account_id`) REFERENCES `email_accounts`(`id`) ON DELETE SET NULL,
  UNIQUE KEY `unique_message` (`retailer_id`, `message_id`)
) ENGINE=InnoDB;

-- Bill Line Items
CREATE TABLE `bill_items` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `bill_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED,
  `raw_description` VARCHAR(500) NOT NULL,
  `quantity` DECIMAL(10,3),
  `unit` VARCHAR(30),
  `unit_price` DECIMAL(12,4),
  `discount_pct` DECIMAL(5,2) DEFAULT 0,
  `taxable_amount` DECIMAL(12,2),
  `gst_rate` DECIMAL(5,2),
  `cgst_amount` DECIMAL(10,2) DEFAULT 0,
  `sgst_amount` DECIMAL(10,2) DEFAULT 0,
  `igst_amount` DECIMAL(10,2) DEFAULT 0,
  `total_price` DECIMAL(12,2),
  `hsn_code` VARCHAR(10),
  FOREIGN KEY (`bill_id`) REFERENCES `bills`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Subscriptions & Payments
CREATE TABLE `subscription_plans` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `name` ENUM('free','basic','pro','enterprise') NOT NULL UNIQUE,
  `display_name` VARCHAR(50) NOT NULL,
  `price_monthly` DECIMAL(8,2) NOT NULL DEFAULT 0,
  `price_yearly` DECIMAL(8,2) NOT NULL DEFAULT 0,
  `max_email_accounts` TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `max_bills_per_month` SMALLINT UNSIGNED NOT NULL DEFAULT 20,
  `max_wholesalers` SMALLINT UNSIGNED NOT NULL DEFAULT 5,
  `ai_parsing` TINYINT(1) NOT NULL DEFAULT 0,
  `advanced_reports` TINYINT(1) NOT NULL DEFAULT 0,
  `features_json` JSON
) ENGINE=InnoDB;

INSERT INTO `subscription_plans` VALUES
(1,'free','Free',0,0,1,20,5,0,0,NULL),
(2,'basic','Basic',499,4999,2,100,20,1,0,NULL),
(3,'pro','Pro',999,9999,5,500,100,1,1,NULL),
(4,'enterprise','Enterprise',2999,29999,20,0,0,1,1,NULL);

CREATE TABLE `subscriptions` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT UNSIGNED NOT NULL,
  `plan` ENUM('free','basic','pro','enterprise') NOT NULL,
  `billing_cycle` ENUM('monthly','yearly') NOT NULL DEFAULT 'monthly',
  `amount` DECIMAL(10,2) NOT NULL DEFAULT 0,
  `currency` CHAR(3) NOT NULL DEFAULT 'INR',
  `start_date` DATE NOT NULL,
  `end_date` DATE,
  `status` ENUM('active','expired','cancelled','trial') NOT NULL DEFAULT 'active',
  `payment_gateway` VARCHAR(50),
  `external_subscription_id` VARCHAR(200),
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `payments` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT UNSIGNED NOT NULL,
  `subscription_id` INT UNSIGNED,
  `amount` DECIMAL(10,2) NOT NULL,
  `currency` CHAR(3) NOT NULL DEFAULT 'INR',
  `gateway` VARCHAR(50) NOT NULL DEFAULT 'razorpay',
  `order_id` VARCHAR(200),
  `payment_id` VARCHAR(200),
  `signature` VARCHAR(500),
  `status` ENUM('created','paid','failed','refunded') NOT NULL DEFAULT 'created',
  `metadata` JSON,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`subscription_id`) REFERENCES `subscriptions`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB;

-- System Settings
CREATE TABLE `system_settings` (
  `setting_key` VARCHAR(100) PRIMARY KEY,
  `setting_value` TEXT,
  `description` VARCHAR(300),
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT INTO `system_settings` VALUES
('site_name','PowerNoshBillCheck','Site display name', NOW()),
('email_fetch_interval','60','Minutes between automatic email fetches', NOW()),
('max_attachment_size_mb','25','Maximum attachment size in MB', NOW()),
('ai_model','claude-sonnet-4-6','Claude model for AI parsing', NOW()),
('razorpay_key_id','','Razorpay Key ID', NOW()),
('razorpay_key_secret','','Razorpay Key Secret', NOW()),
('smtp_host','','SMTP host for system emails', NOW()),
('smtp_port','587','SMTP port', NOW()),
('smtp_user','','SMTP username', NOW()),
('smtp_pass','','SMTP password', NOW()),
('smtp_from_email','noreply@powernoshbillcheck.com','From email for system mails', NOW()),
('smtp_from_name','PowerNoshBillCheck','From name for system mails', NOW()),
('anthropic_api_key','','Claude API key', NOW()),
('app_url','https://powernoshbillcheck.com','Application base URL', NOW()),
('encryption_key','CHANGE_THIS_TO_RANDOM_32_CHARS_12','Key for encrypting IMAP passwords', NOW());

-- Activity Logs
CREATE TABLE `activity_logs` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT UNSIGNED,
  `action` VARCHAR(100) NOT NULL,
  `details` TEXT,
  `ip_address` VARCHAR(45),
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`user_id`),
  INDEX (`created_at`)
) ENGINE=InnoDB;

-- Job Queue for background tasks
CREATE TABLE `job_queue` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `job_type` VARCHAR(50) NOT NULL,
  `payload` JSON,
  `status` ENUM('queued','running','done','failed') NOT NULL DEFAULT 'queued',
  `attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `error_message` TEXT,
  `queued_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `started_at` DATETIME,
  `finished_at` DATETIME,
  INDEX (`status`, `job_type`)
) ENGINE=InnoDB;

-- Wholesaler Claim Invitations
CREATE TABLE `wholesaler_invitations` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `wholesaler_id` INT UNSIGNED NOT NULL,
  `token` VARCHAR(100) NOT NULL UNIQUE,
  `sent_to_email` VARCHAR(191) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `claimed` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`wholesaler_id`) REFERENCES `wholesalers`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

SET foreign_key_checks = 1;
