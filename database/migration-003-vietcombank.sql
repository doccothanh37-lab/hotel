-- Run once on an existing Hotel SaaS v2 database.
CREATE TABLE IF NOT EXISTS bank_webhook_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  provider VARCHAR(40) NOT NULL,
  provider_event_id VARCHAR(120) NOT NULL,
  transaction_ref VARCHAR(120) NOT NULL,
  payload JSON NOT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_bank_event(provider, provider_event_id),
  INDEX idx_bank_event_ref(transaction_ref)
) ENGINE=InnoDB;
