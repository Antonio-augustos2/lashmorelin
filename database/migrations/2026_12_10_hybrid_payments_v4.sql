-- ============================================================================
-- Migração Incremental v4 (Não Destrutiva) — Sistema Híbrido de Pagamentos & Pix Efí
-- Compatível com MySQL 8+ e MariaDB 10.4+
-- ============================================================================

USE helena_morelin;

ALTER TABLE bookings
  MODIFY COLUMN status ENUM('awaiting_payment', 'confirmed', 'completed', 'cancelled') NOT NULL DEFAULT 'confirmed',
  MODIFY COLUMN payment_status ENUM('pending', 'paid', 'expired', 'cancelled', 'refunded') NOT NULL DEFAULT 'pending',
  ADD COLUMN IF NOT EXISTS payment_modality ENUM('in_person', 'online') NOT NULL DEFAULT 'in_person' AFTER notes,
  ADD COLUMN IF NOT EXISTS cancelled_reason VARCHAR(60) NULL AFTER cancelled_at,
  ADD COLUMN IF NOT EXISTS confirmed_at DATETIME NULL AFTER reactivated_at,
  ADD COLUMN IF NOT EXISTS expires_at DATETIME NULL AFTER confirmed_at,
  ADD COLUMN IF NOT EXISTS access_token_hash CHAR(64) NULL AFTER expires_at,
  ADD INDEX IF NOT EXISTS idx_bookings_awaiting_expires (status, expires_at);

UPDATE bookings
SET confirmed_at = created_at
WHERE status IN ('confirmed', 'completed') AND confirmed_at IS NULL;

CREATE TABLE IF NOT EXISTS payments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  booking_id INT UNSIGNED NOT NULL,
  modality ENUM('in_person', 'online') NOT NULL DEFAULT 'in_person',
  payment_method ENUM('pix', 'credit_card', 'debit_card', 'cash') NOT NULL,
  provider VARCHAR(40) NOT NULL DEFAULT 'manual',
  txid VARCHAR(64) NULL UNIQUE,
  loc_id BIGINT UNSIGNED NULL,
  end_to_end_id VARCHAR(64) NULL UNIQUE,
  amount DECIMAL(10, 2) NOT NULL,
  amount_paid DECIMAL(10, 2) NULL,
  status ENUM('pending', 'paid', 'expired', 'cancelled', 'refunded') NOT NULL DEFAULT 'pending',
  qr_code_text TEXT NULL,
  qr_code_image MEDIUMTEXT NULL,
  provider_status VARCHAR(60) NULL,
  expires_at DATETIME NULL,
  paid_at DATETIME NULL,
  refund_id VARCHAR(64) NULL,
  refund_status VARCHAR(40) NULL,
  refunded_at DATETIME NULL,
  confirmed_by_admin_id INT UNSIGNED NULL,
  confirmed_by_username VARCHAR(80) NULL,
  confirmation_source ENUM('manual_admin', 'webhook', 'admin_reconcile', 'admin_exceptional', 'system') NULL,
  notes VARCHAR(255) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_payments_booking_status (booking_id, status),
  INDEX idx_payments_status_expires (status, expires_at),
  CONSTRAINT fk_payments_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payment_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  payment_id INT UNSIGNED NULL,
  booking_id INT UNSIGNED NULL,
  event_type VARCHAR(60) NOT NULL,
  previous_status VARCHAR(30) NULL,
  new_status VARCHAR(30) NULL,
  source ENUM('webhook', 'admin', 'system') NOT NULL,
  actor_username VARCHAR(80) NULL,
  external_event_id VARCHAR(120) NULL UNIQUE,
  txid_ref VARCHAR(64) NULL,
  e2eid_ref VARCHAR(64) NULL,
  amount_ref DECIMAL(10, 2) NULL,
  details TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_pe_payment (payment_id),
  INDEX idx_pe_booking (booking_id),
  INDEX idx_pe_created (created_at),
  CONSTRAINT fk_pe_payment FOREIGN KEY (payment_id) REFERENCES payments(id) ON DELETE CASCADE,
  CONSTRAINT fk_pe_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO payments (
  booking_id, modality, payment_method, provider, amount, amount_paid,
  status, paid_at, confirmation_source, notes, created_at
)
SELECT
  b.id,
  'in_person',
  CASE
    WHEN LOWER(COALESCE(b.payment_method, '')) LIKE '%crédito%' OR LOWER(COALESCE(b.payment_method, '')) LIKE '%credito%' THEN 'credit_card'
    WHEN LOWER(COALESCE(b.payment_method, '')) LIKE '%débito%' OR LOWER(COALESCE(b.payment_method, '')) LIKE '%debito%' THEN 'debit_card'
    WHEN LOWER(COALESCE(b.payment_method, '')) LIKE '%dinheiro%' THEN 'cash'
    ELSE 'pix'
  END,
  'manual',
  b.total_price,
  b.amount_paid,
  CASE
    WHEN b.payment_status = 'paid' THEN 'paid'
    WHEN b.status = 'cancelled' THEN 'cancelled'
    ELSE 'pending'
  END,
  b.paid_at,
  IF(b.payment_status = 'paid', 'manual_admin', NULL),
  b.payment_notes,
  b.created_at
FROM bookings b
WHERE NOT EXISTS (
  SELECT 1 FROM payments p WHERE p.booking_id = b.id
);
