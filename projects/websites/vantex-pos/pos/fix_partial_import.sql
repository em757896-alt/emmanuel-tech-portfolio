-- Fix for partial/failed schema import (safe to run)
SET FOREIGN_KEY_CHECKS=0;
DROP TABLE IF EXISTS sale_items, sales;
SET FOREIGN_KEY_CHECKS=1;

CREATE TABLE IF NOT EXISTS customers (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(160) NOT NULL,
 phone VARCHAR(40) NULL,
 email VARCHAR(160) NULL,
 notes VARCHAR(255) NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_customers_name(name),
 INDEX idx_customers_phone(phone)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS sales (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 receipt_no VARCHAR(40) NOT NULL UNIQUE,
 cashier_id INT UNSIGNED NULL,
 customer_id INT UNSIGNED NULL,
 subtotal DECIMAL(12,2) NOT NULL,
 discount DECIMAL(12,2) NOT NULL DEFAULT 0,
 tax DECIMAL(12,2) NOT NULL DEFAULT 0,
 total DECIMAL(12,2) NOT NULL,
 amount_paid DECIMAL(12,2) NOT NULL,
 change_due DECIMAL(12,2) NOT NULL DEFAULT 0,
 payment_method ENUM('cash','card','mobile_money','bank_transfer','other') NOT NULL DEFAULT 'cash',
 payment_reference VARCHAR(100) NULL,
 notes VARCHAR(255) NULL,
 status ENUM('completed','voided','refunded') NOT NULL DEFAULT 'completed',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(cashier_id) REFERENCES users(id) ON DELETE SET NULL,
 FOREIGN KEY(customer_id) REFERENCES customers(id) ON DELETE SET NULL,
 INDEX idx_sales_date(created_at), INDEX idx_sales_status(status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS sale_items (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 sale_id BIGINT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 product_name VARCHAR(160) NOT NULL,
 sku VARCHAR(60) NOT NULL,
 quantity INT NOT NULL,
 unit_price DECIMAL(12,2) NOT NULL,
 unit_cost DECIMAL(12,2) NOT NULL DEFAULT 0,
 line_total DECIMAL(12,2) NOT NULL,
 FOREIGN KEY(sale_id) REFERENCES sales(id) ON DELETE CASCADE,
 FOREIGN KEY(product_id) REFERENCES products(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
