-- ============================================================================
-- Migração Incremental v5 (Não Destrutiva) — Sinal Obrigatório 20% + Saldo 80%
-- Compatível com MySQL 8+ e MariaDB 10.4+
-- ============================================================================

USE helena_morelin;

ALTER TABLE bookings
  MODIFY COLUMN payment_modality ENUM('in_person', 'online') NOT NULL DEFAULT 'online',
  MODIFY COLUMN payment_status ENUM('pending', 'partial', 'paid', 'expired', 'cancelled', 'refunded') NOT NULL DEFAULT 'pending',
  ADD COLUMN IF NOT EXISTS deposit_percent DECIMAL(5, 2) NOT NULL DEFAULT 20.00 AFTER total_price,
  ADD COLUMN IF NOT EXISTS deposit_amount DECIMAL(10, 2) NOT NULL DEFAULT 0.00 AFTER deposit_percent,
  ADD COLUMN IF NOT EXISTS remaining_amount DECIMAL(10, 2) NOT NULL DEFAULT 0.00 AFTER deposit_amount,
  ADD COLUMN IF NOT EXISTS deposit_status ENUM('pending', 'paid', 'expired', 'cancelled', 'refunded') NOT NULL DEFAULT 'pending' AFTER payment_modality,
  ADD COLUMN IF NOT EXISTS deposit_paid_at DATETIME NULL AFTER deposit_status,
  ADD COLUMN IF NOT EXISTS balance_status ENUM('pending', 'partial', 'paid', 'cancelled') NOT NULL DEFAULT 'pending' AFTER deposit_paid_at,
  ADD COLUMN IF NOT EXISTS balance_paid_amount DECIMAL(10, 2) NOT NULL DEFAULT 0.00 AFTER balance_status,
  ADD COLUMN IF NOT EXISTS balance_paid_at DATETIME NULL AFTER balance_paid_amount,
  ADD COLUMN IF NOT EXISTS no_refund_acknowledged TINYINT(1) NOT NULL DEFAULT 0 AFTER access_token_hash,
  ADD COLUMN IF NOT EXISTS no_refund_acknowledged_at DATETIME NULL AFTER no_refund_acknowledged;

UPDATE bookings
SET deposit_percent = 20.00,
    deposit_amount = ROUND(total_price * 0.20, 2),
    remaining_amount = ROUND(total_price - ROUND(total_price * 0.20, 2), 2)
WHERE deposit_amount = 0.00 AND total_price > 0.00;

UPDATE bookings
SET deposit_status = 'paid',
    deposit_paid_at = COALESCE(paid_at, created_at),
    balance_status = 'paid',
    balance_paid_amount = remaining_amount,
    balance_paid_at = COALESCE(paid_at, created_at)
WHERE payment_status = 'paid' AND deposit_status = 'pending' AND balance_status = 'pending';

UPDATE bookings
SET deposit_status = 'cancelled',
    balance_status = 'cancelled'
WHERE status = 'cancelled' AND deposit_status = 'pending';

ALTER TABLE payments
  ADD COLUMN IF NOT EXISTS payment_role ENUM('deposit', 'balance') NOT NULL DEFAULT 'deposit' AFTER booking_id,
  ADD COLUMN IF NOT EXISTS transaction_ref VARCHAR(120) NULL AFTER end_to_end_id,
  ADD INDEX IF NOT EXISTS idx_payments_booking_role_status (booking_id, payment_role, status);

UPDATE payments
SET payment_role = CASE
  WHEN modality = 'in_person' THEN 'balance'
  ELSE 'deposit'
END;
