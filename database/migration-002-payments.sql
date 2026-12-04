USE hotel_saas;
ALTER TABLE payments MODIFY provider ENUM('vietqr','bank_api','momo','gateway') NOT NULL;
ALTER TABLE payments ADD COLUMN provider_transaction_id VARCHAR(120) NULL AFTER transaction_ref;
ALTER TABLE payments ADD COLUMN request_payload JSON NULL AFTER raw_payload;
ALTER TABLE payments ADD UNIQUE KEY uq_provider_transaction(provider,provider_transaction_id);
ALTER TABLE customers ADD COLUMN zalo_consent_at DATETIME NULL AFTER zalo_user_id;
ALTER TABLE notification_logs ADD COLUMN provider_message_id VARCHAR(120) NULL AFTER recipient;
