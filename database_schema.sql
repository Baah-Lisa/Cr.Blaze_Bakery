-- Cr. Blaze Bakery production schema.
-- Run this once against the configured MySQL database before first launch.

CREATE TABLE IF NOT EXISTS products (
  id INT NOT NULL AUTO_INCREMENT,
  name VARCHAR(100) NOT NULL,
  description TEXT NULL,
  price DECIMAL(10,2) NOT NULL,
  image VARCHAR(255) NULL,
  stock INT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS customers (
  id INT NOT NULL AUTO_INCREMENT,
  full_name VARCHAR(100) NOT NULL,
  phone VARCHAR(20) NOT NULL,
  email VARCHAR(100) NULL,
  address TEXT NULL,
  town VARCHAR(100) NULL,
  street VARCHAR(150) NULL,
  house_number VARCHAR(30) NULL,
  delivery_directions VARCHAR(300) NULL,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS orders (
  id INT NOT NULL AUTO_INCREMENT,
  order_reference VARCHAR(32) NOT NULL,
  customer_id INT NULL,
  customer_name VARCHAR(100) NOT NULL,
  phone VARCHAR(20) NOT NULL,
  address TEXT NULL,
  town VARCHAR(100) NULL,
  street VARCHAR(150) NULL,
  house_number VARCHAR(30) NULL,
  delivery_directions VARCHAR(300) NULL,
  delivery_location VARCHAR(150) NULL,
  total_amount DECIMAL(10,2) NOT NULL,
  payment_method ENUM('cod','momo') NOT NULL DEFAULT 'cod',
  payment_status ENUM('pending','paid','failed','refunded') NOT NULL DEFAULT 'pending',
  idempotency_key CHAR(64) NULL,
  payment_reference VARCHAR(80) NULL,
  payment_verified_at TIMESTAMP NULL DEFAULT NULL,
  order_date TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  status VARCHAR(30) NULL DEFAULT 'Pending',
  PRIMARY KEY (id),
  UNIQUE KEY uq_orders_order_reference (order_reference),
  UNIQUE KEY uq_orders_idempotency_key (idempotency_key),
  UNIQUE KEY uq_orders_payment_reference (payment_reference),
  KEY idx_orders_phone (phone),
  KEY idx_orders_status (status),
  KEY fk_orders_customer (customer_id),
  CONSTRAINT fk_orders_customer FOREIGN KEY (customer_id) REFERENCES customers(id)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS order_items (
  id INT NOT NULL AUTO_INCREMENT,
  order_id INT NOT NULL,
  product_id INT NOT NULL,
  quantity INT NOT NULL,
  price DECIMAL(10,2) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_order_items_order (order_id),
  KEY idx_order_items_product (product_id),
  CONSTRAINT fk_order_items_order FOREIGN KEY (order_id) REFERENCES orders(id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_order_items_product FOREIGN KEY (product_id) REFERENCES products(id)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS admin_users (
  id INT NOT NULL AUTO_INCREMENT,
  username VARCHAR(80) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_login_at TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_admin_users_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO products (id, name, description, price, image, stock) VALUES
  (1, 'Cookies', 'Fresh and delicious cookies', 15.00, 'cookies.jpg', 19),
  (2, 'Sweets and Candies', 'Sweet treats for every occasion', 10.00, 'sweets.jpg', 30),
  (3, 'Meat Pies', 'Tasty and freshly baked meat pies', 15.00, 'meat-pies.jpg', 20)
ON DUPLICATE KEY UPDATE
  name = VALUES(name), description = VALUES(description), price = VALUES(price),
  image = VALUES(image), stock = VALUES(stock);

CREATE TABLE IF NOT EXISTS audit_logs (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  admin_id INT NULL,
  admin_username VARCHAR(80) NULL,
  action VARCHAR(100) NOT NULL,
  description TEXT NOT NULL,
  record_reference VARCHAR(100) NULL,
  ip_address VARCHAR(45) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_audit_created (created_at),
  INDEX idx_audit_action (action)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS notification_logs (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  order_id INT NULL,
  channel ENUM('email','sms') NOT NULL,
  recipient VARCHAR(255) NOT NULL,
  status ENUM('pending','sent','failed') NOT NULL DEFAULT 'pending',
  provider_reference VARCHAR(100) NULL,
  message TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  sent_at TIMESTAMP NULL DEFAULT NULL,
  attempt_count INT NOT NULL DEFAULT 1,
  last_attempt_at TIMESTAMP NULL DEFAULT NULL,
  UNIQUE KEY uq_notification_once (order_id, channel),
  INDEX idx_notification_status (status),
  CONSTRAINT fk_notification_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS feedback (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  customer_name VARCHAR(100) NOT NULL,
  phone VARCHAR(20) NULL,
  email VARCHAR(100) NULL,
  category ENUM('complaint','suggestion','feedback','product','delivery','payment') NOT NULL,
  subject VARCHAR(150) NOT NULL,
  message TEXT NOT NULL,
  status ENUM('pending','under_review','resolved','closed') NOT NULL DEFAULT 'pending',
  internal_notes TEXT NULL,
  resolution_details TEXT NULL,
  submitted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NULL DEFAULT NULL,
  INDEX idx_feedback_status (status),
  INDEX idx_feedback_category (category)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
