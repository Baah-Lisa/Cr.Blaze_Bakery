-- Stage 6: delivery address fields, notifications, audit, and feedback.

ALTER TABLE customers
    ADD COLUMN town VARCHAR(100) NULL AFTER address,
    ADD COLUMN street VARCHAR(150) NULL AFTER town,
    ADD COLUMN house_number VARCHAR(30) NULL AFTER street,
    ADD COLUMN delivery_directions VARCHAR(300) NULL AFTER house_number;

ALTER TABLE orders
    ADD COLUMN town VARCHAR(100) NULL AFTER address,
    ADD COLUMN street VARCHAR(150) NULL AFTER town,
    ADD COLUMN house_number VARCHAR(30) NULL AFTER street,
    ADD COLUMN delivery_directions VARCHAR(300) NULL AFTER house_number;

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
