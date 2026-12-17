-- ============================================================================
-- Reversão da Migração v5 — Sinal Obrigatório 20% + Saldo 80%
-- ============================================================================

USE helena_morelin;

ALTER TABLE payments
  DROP INDEX IF EXISTS idx_payments_booking_role_status,
  DROP COLUMN IF EXISTS transaction_ref,
  DROP COLUMN IF EXISTS payment_role;

ALTER TABLE bookings
  DROP COLUMN IF EXISTS no_refund_acknowledged_at,
  DROP COLUMN IF EXISTS no_refund_acknowledged,
  DROP COLUMN IF EXISTS balance_paid_at,
  DROP COLUMN IF EXISTS balance_paid_amount,
  DROP COLUMN IF EXISTS balance_status,
  DROP COLUMN IF EXISTS deposit_paid_at,
  DROP COLUMN IF EXISTS deposit_status,
  DROP COLUMN IF EXISTS remaining_amount,
  DROP COLUMN IF EXISTS deposit_amount,
  DROP COLUMN IF EXISTS deposit_percent,
  MODIFY COLUMN payment_status ENUM('pending', 'paid', 'expired', 'cancelled', 'refunded') NOT NULL DEFAULT 'pending',
  MODIFY COLUMN payment_modality ENUM('in_person', 'online') NOT NULL DEFAULT 'in_person';
