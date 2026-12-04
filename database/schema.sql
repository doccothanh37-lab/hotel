CREATE DATABASE IF NOT EXISTS hotel_saas CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE hotel_saas;
CREATE TABLE tenants (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(190) NOT NULL, slug VARCHAR(120) NOT NULL UNIQUE,
 email VARCHAR(190), phone VARCHAR(40), address TEXT, description TEXT, logo VARCHAR(255), status ENUM('active','suspended') NOT NULL DEFAULT 'active',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE users (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NULL, name VARCHAR(190) NOT NULL,
 email VARCHAR(190) NOT NULL UNIQUE, password_hash VARCHAR(255) NOT NULL,
 role ENUM('superadmin','owner','manager','staff') NOT NULL DEFAULT 'staff', active TINYINT(1) NOT NULL DEFAULT 1,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE room_types (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, name VARCHAR(150) NOT NULL,
 description TEXT, capacity INT NOT NULL DEFAULT 2, base_price DECIMAL(12,2) NOT NULL, amenities JSON NULL,
 active TINYINT(1) NOT NULL DEFAULT 1, FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 INDEX(tenant_id)
) ENGINE=InnoDB;
CREATE TABLE rooms (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, room_type_id BIGINT UNSIGNED NOT NULL,
 room_number VARCHAR(30) NOT NULL, floor VARCHAR(20), door_password_enc TEXT NULL, wifi_name VARCHAR(120), wifi_password_enc TEXT NULL,
 status ENUM('available','maintenance','inactive') NOT NULL DEFAULT 'available', UNIQUE KEY uq_room(tenant_id,room_number),
 FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE, FOREIGN KEY (room_type_id) REFERENCES room_types(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE room_images (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, room_type_id BIGINT UNSIGNED NOT NULL, image_path VARCHAR(255) NOT NULL,
 sort_order INT NOT NULL DEFAULT 0, FOREIGN KEY (room_type_id) REFERENCES room_types(id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE customers (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, name VARCHAR(190) NOT NULL,
 phone VARCHAR(40) NOT NULL, email VARCHAR(190), zalo_user_id VARCHAR(120), zalo_consent_at DATETIME NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 INDEX(tenant_id,phone), FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE bookings (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, booking_code VARCHAR(32) NOT NULL UNIQUE,
 customer_id BIGINT UNSIGNED NOT NULL, room_type_id BIGINT UNSIGNED NOT NULL, room_id BIGINT UNSIGNED NULL,
 checkin DATE NOT NULL, checkout DATE NOT NULL, guests INT NOT NULL DEFAULT 1, amount DECIMAL(12,2) NOT NULL,
 status ENUM('pending_payment','confirmed','checked_in','checked_out','cancelled','expired') NOT NULL DEFAULT 'pending_payment',
 payment_status ENUM('unpaid','paid','refunded','failed') NOT NULL DEFAULT 'unpaid',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 FOREIGN KEY (customer_id) REFERENCES customers(id), FOREIGN KEY (room_type_id) REFERENCES room_types(id), FOREIGN KEY (room_id) REFERENCES rooms(id),
 INDEX(tenant_id,checkin,checkout,status)
) ENGINE=InnoDB;
CREATE TABLE payments (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, booking_id BIGINT UNSIGNED NOT NULL,
 provider ENUM('vietqr','bank_api','momo','gateway') NOT NULL, transaction_ref VARCHAR(120) NOT NULL UNIQUE, provider_transaction_id VARCHAR(120) NULL, amount DECIMAL(12,2) NOT NULL,
 status ENUM('pending','paid','failed','refunded') NOT NULL DEFAULT 'pending', raw_payload JSON NULL, request_payload JSON NULL, paid_at DATETIME NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 FOREIGN KEY (booking_id) REFERENCES bookings(id), INDEX(booking_id,status), UNIQUE KEY uq_provider_transaction(provider,provider_transaction_id)
) ENGINE=InnoDB;
CREATE TABLE tenant_settings (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, setting_key VARCHAR(100) NOT NULL,
 setting_value TEXT, UNIQUE KEY uq_setting(tenant_id,setting_key), FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE notification_logs (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, booking_id BIGINT UNSIGNED NOT NULL,
 channel VARCHAR(30) NOT NULL, recipient VARCHAR(120), provider_message_id VARCHAR(120) NULL, status ENUM('queued','sent','failed') NOT NULL DEFAULT 'queued', response TEXT,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 FOREIGN KEY (booking_id) REFERENCES bookings(id), INDEX idx_notification_booking_channel_status (booking_id,channel,status)
) ENGINE=InnoDB;
-- Initial platform administrator: replace email/password after installation.
-- Generate hash with: php -r "echo password_hash('ChangeMe!123', PASSWORD_DEFAULT), PHP_EOL;"

CREATE TABLE payment_reconciliations (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL,
 payment_id BIGINT UNSIGNED NOT NULL, booking_id BIGINT UNSIGNED NOT NULL, verified_by BIGINT UNSIGNED NOT NULL,
 bank_transaction_id VARCHAR(120) NULL, amount_received DECIMAL(12,2) NOT NULL, transfer_at DATETIME NULL,
 note VARCHAR(500) NULL, result ENUM('confirmed','rejected') NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_reconcile_bank_tx (tenant_id, bank_transaction_id), INDEX idx_reconcile_tenant_created (tenant_id, created_at),
 CONSTRAINT fk_reconcile_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_reconcile_payment FOREIGN KEY (payment_id) REFERENCES payments(id) ON DELETE CASCADE,
 CONSTRAINT fk_reconcile_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
 CONSTRAINT fk_reconcile_user FOREIGN KEY (verified_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE bank_webhook_events (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, provider VARCHAR(40) NOT NULL,
 provider_event_id VARCHAR(120) NOT NULL, transaction_ref VARCHAR(120) NOT NULL,
 payload JSON NOT NULL, created_at DATETIME NOT NULL,
 UNIQUE KEY uq_bank_event(provider,provider_event_id), INDEX idx_bank_event_ref(transaction_ref)
) ENGINE=InnoDB;
