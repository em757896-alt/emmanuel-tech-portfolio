-- VANTEX POS upgrade migration (safe for existing VANTEX/Elevate Retail POS installs)
-- Run on an EXISTING database. Do NOT run schema.sql on a DB with live data.
-- Review before running. Tested for MySQL/MariaDB (InnoDB).

SET NAMES utf8mb4;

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

CREATE TABLE IF NOT EXISTS expenses (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 title VARCHAR(160) NOT NULL,
 category VARCHAR(100) NULL,
 amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
 expense_date DATE NOT NULL,
 notes VARCHAR(255) NULL,
 created_by INT UNSIGNED NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_expenses_date(expense_date),
 CONSTRAINT fk_expenses_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Sales table additive columns (ignore errors if columns already exist)
ALTER TABLE sales ADD COLUMN customer_id INT UNSIGNED NULL;
ALTER TABLE sales ADD COLUMN payment_reference VARCHAR(100) NULL;
ALTER TABLE sales ADD COLUMN notes VARCHAR(255) NULL;
ALTER TABLE sales MODIFY payment_method ENUM('cash','card','mobile_money','bank_transfer','other') NOT NULL DEFAULT 'cash';

-- Add index/foreign key if missing (may error if exists; safe to ignore)
ALTER TABLE sales ADD INDEX idx_sales_customer(customer_id);
-- ALTER TABLE sales ADD CONSTRAINT fk_sales_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL;

INSERT INTO store_settings(setting_key,setting_value) VALUES
('store_name','VANTEX Demo Store'),
('currency','KES'),
('tax_rate','16'),
('receipt_footer','Thank you for shopping with us.')
ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value);

-- Ensure receipt/payment reference lookups are fast
ALTER TABLE sales ADD INDEX idx_sales_receipt(receipt_no);
