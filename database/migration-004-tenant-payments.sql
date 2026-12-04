USE hotel_saas;

-- Per-hotel settlement and reconciliation. Safe to run once on an existing v2.1 database.
CREATE TABLE IF NOT EXISTS payment_reconciliations (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id BIGINT UNSIGNED NOT NULL,
  payment_id BIGINT UNSIGNED NOT NULL,
  booking_id BIGINT UNSIGNED NOT NULL,
  verified_by BIGINT UNSIGNED NOT NULL,
  bank_transaction_id VARCHAR(120) NULL,
  amount_received DECIMAL(12,2) NOT NULL,
  transfer_at DATETIME NULL,
  note VARCHAR(500) NULL,
  result ENUM('confirmed','rejected') NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_reconcile_bank_tx (tenant_id, bank_transaction_id),
  INDEX idx_reconcile_tenant_created (tenant_id, created_at),
  CONSTRAINT fk_reconcile_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_reconcile_payment FOREIGN KEY (payment_id) REFERENCES payments(id) ON DELETE CASCADE,
  CONSTRAINT fk_reconcile_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
  CONSTRAINT fk_reconcile_user FOREIGN KEY (verified_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

ALTER TABLE notification_logs ADD INDEX idx_notification_booking_channel_status (booking_id, channel, status);
