-- ============================================================================
-- Helena Morelin | Schema MySQL (InnoDB) para Agendamento com Bloqueio Atômico
-- ============================================================================

CREATE DATABASE IF NOT EXISTS helena_morelin
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE helena_morelin;

-- 1. Catálogo de Serviços
CREATE TABLE IF NOT EXISTS services (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(100) NOT NULL UNIQUE,
  name VARCHAR(150) NOT NULL,
  category VARCHAR(80) NOT NULL,
  description TEXT NOT NULL,
  duration_minutes SMALLINT UNSIGNED NOT NULL,
  price DECIMAL(10, 2) NOT NULL,
  badge VARCHAR(60) NULL,
  sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_services_active_sort (is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Reservas / Agendamentos
CREATE TABLE IF NOT EXISTS bookings (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  booking_code VARCHAR(20) NOT NULL UNIQUE,
  booking_date DATE NOT NULL,
  start_time TIME NOT NULL,
  end_time TIME NOT NULL,
  total_duration_minutes SMALLINT UNSIGNED NOT NULL,
  subtotal_price DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
  discount_amount DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
  total_price DECIMAL(10, 2) NOT NULL,
  deposit_percent DECIMAL(5, 2) NOT NULL DEFAULT 20.00,
  deposit_amount DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
  remaining_amount DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
  coupon_id INT UNSIGNED NULL,
  coupon_code VARCHAR(40) NULL,
  coupon_campaign_name VARCHAR(150) NULL,
  coupon_discount_type ENUM('percent', 'fixed') NULL,
  coupon_discount_value DECIMAL(10, 2) NULL,
  client_name VARCHAR(150) NOT NULL,
  client_whatsapp VARCHAR(30) NOT NULL,
  notes TEXT NULL,
  payment_modality ENUM('in_person', 'online') NOT NULL DEFAULT 'online',
  deposit_status ENUM('pending', 'paid', 'expired', 'cancelled', 'refunded') NOT NULL DEFAULT 'pending',
  deposit_paid_at DATETIME NULL,
  balance_status ENUM('pending', 'partial', 'paid', 'cancelled') NOT NULL DEFAULT 'pending',
  balance_paid_amount DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
  balance_paid_at DATETIME NULL,
  payment_status ENUM('pending', 'partial', 'paid', 'expired', 'cancelled', 'refunded') NOT NULL DEFAULT 'pending',
  amount_paid DECIMAL(10, 2) NULL,
  payment_method VARCHAR(60) NULL,
  payment_notes VARCHAR(255) NULL,
  paid_at DATETIME NULL,
  completed_at DATETIME NULL,
  status ENUM('awaiting_payment', 'confirmed', 'completed', 'cancelled') NOT NULL DEFAULT 'awaiting_payment',
  cancelled_at DATETIME NULL,
  cancelled_reason VARCHAR(60) NULL,
  reactivated_at DATETIME NULL,
  confirmed_at DATETIME NULL,
  expires_at DATETIME NULL,
  access_token_hash CHAR(64) NULL,
  no_refund_acknowledged TINYINT(1) NOT NULL DEFAULT 0,
  no_refund_acknowledged_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_bookings_date_status (booking_date, status),
  INDEX idx_bookings_awaiting_expires (status, expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Itens (Serviços) de cada Agendamento
CREATE TABLE IF NOT EXISTS booking_services (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  booking_id INT UNSIGNED NOT NULL,
  service_id INT UNSIGNED NOT NULL,
  service_name VARCHAR(150) NOT NULL,
  service_duration_minutes SMALLINT UNSIGNED NOT NULL,
  service_price DECIMAL(10, 2) NOT NULL,
  CONSTRAINT fk_bs_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
  CONSTRAINT fk_bs_service FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Trava de Horários por Slot de 30 Minutos (Impede Double Booking no Banco)
CREATE TABLE IF NOT EXISTS booking_slots (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  booking_id INT UNSIGNED NOT NULL,
  slot_date DATE NOT NULL,
  slot_time TIME NOT NULL,
  UNIQUE KEY uq_slot_date_time (slot_date, slot_time),
  CONSTRAINT fk_slots_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Bloqueios Manuais (Folgas, Feriados e Compromissos Pessoais)
CREATE TABLE IF NOT EXISTS manual_blocks (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  block_date DATE NOT NULL,
  is_full_day TINYINT(1) NOT NULL DEFAULT 0,
  start_time TIME NULL,
  end_time TIME NULL,
  reason VARCHAR(200) NOT NULL DEFAULT 'Indisponível',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_manual_blocks_date (block_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Usuários Administrativos (/admin)
CREATE TABLE IF NOT EXISTS admin_users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(80) NOT NULL UNIQUE,
  display_name VARCHAR(120) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Auditoria Administrativa
CREATE TABLE IF NOT EXISTS booking_audit_logs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  booking_id INT UNSIGNED NOT NULL,
  action VARCHAR(40) NOT NULL,
  details TEXT NULL,
  admin_username VARCHAR(80) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_audit_booking (booking_id),
  CONSTRAINT fk_audit_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Depoimentos do Portfólio
CREATE TABLE IF NOT EXISTS portfolio_testimonials (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  portfolio_key VARCHAR(80) NOT NULL,
  portfolio_title VARCHAR(150) NOT NULL,
  service_id INT UNSIGNED NULL,
  client_display_name VARCHAR(100) NULL,
  consent_confirmed TINYINT(1) NOT NULL DEFAULT 0,
  quote_text TEXT NOT NULL,
  is_published TINYINT(1) NOT NULL DEFAULT 0,
  sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_testimonials_pub_key (is_published, portfolio_key),
  CONSTRAINT fk_testimonial_service FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. Cupons e Campanhas Sazonais
CREATE TABLE IF NOT EXISTS seasonal_campaigns (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  coupon_code VARCHAR(40) NULL UNIQUE,
  discount_type ENUM('percent', 'fixed') NOT NULL DEFAULT 'percent',
  discount_value DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
  starts_at DATETIME NOT NULL,
  ends_at DATETIME NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  activation_mode ENUM('scheduled', 'manual') NOT NULL DEFAULT 'scheduled',
  min_order_value DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
  rules_text TEXT NULL,
  seasonal_theme ENUM('default', 'natal', 'pascoa', 'halloween', 'festa_junina', 'custom') NOT NULL DEFAULT 'default',
  banner_text VARCHAR(255) NULL,
  theme_accent_color VARCHAR(20) NULL,
  theme_secondary_color VARCHAR(20) NULL,
  theme_banner_bg VARCHAR(20) NULL,
  theme_banner_text_color VARCHAR(20) NULL,
  theme_starts_at DATETIME NULL,
  theme_ends_at DATETIME NULL,
  card_decorations_enabled TINYINT(1) NOT NULL DEFAULT 1,
  decoration_density ENUM('off', 'low', 'standard') NOT NULL DEFAULT 'standard',
  animations_enabled TINYINT(1) NOT NULL DEFAULT 1,
  animation_intensity ENUM('off', 'low', 'standard') NOT NULL DEFAULT 'standard',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_campaigns_active_dates (is_active, starts_at, ends_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS campaign_services (
  campaign_id INT UNSIGNED NOT NULL,
  service_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (campaign_id, service_id),
  CONSTRAINT fk_cs_campaign FOREIGN KEY (campaign_id) REFERENCES seasonal_campaigns(id) ON DELETE CASCADE,
  CONSTRAINT fk_cs_service FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. Logs de Notificações por E-mail (Gmail API)
CREATE TABLE IF NOT EXISTS notification_logs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  booking_id INT UNSIGNED NULL,
  event_type VARCHAR(40) NOT NULL,
  idempotency_key VARCHAR(120) NOT NULL UNIQUE,
  recipient_email VARCHAR(190) NOT NULL,
  status ENUM('sent', 'skipped', 'failed') NOT NULL,
  error_message VARCHAR(255) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_notif_booking (booking_id),
  CONSTRAINT fk_notif_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. Pagamentos Híbridos (Sinal 20% Pix Efí & Saldo 80% no Atendimento)
CREATE TABLE IF NOT EXISTS payments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  booking_id INT UNSIGNED NOT NULL,
  payment_role ENUM('deposit', 'balance') NOT NULL DEFAULT 'deposit',
  modality ENUM('in_person', 'online') NOT NULL DEFAULT 'online',
  payment_method ENUM('pix', 'credit_card', 'debit_card', 'cash') NOT NULL,
  provider VARCHAR(40) NOT NULL DEFAULT 'manual',
  txid VARCHAR(64) NULL UNIQUE,
  loc_id BIGINT UNSIGNED NULL,
  end_to_end_id VARCHAR(64) NULL UNIQUE,
  transaction_ref VARCHAR(120) NULL,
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
  INDEX idx_payments_booking_role_status (booking_id, payment_role, status),
  INDEX idx_payments_status_expires (status, expires_at),
  CONSTRAINT fk_payments_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. Histórico / Auditoria Imutável de Eventos Financeiros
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

-- ============================================================================
-- Seed Inicial do Catálogo Helena Morelin (Cílios & Sobrancelhas)
-- ============================================================================
INSERT INTO services (slug, name, category, description, duration_minutes, price, badge, sort_order, is_active)
VALUES
  (
    'volume-brasileiro',
    'Volume Brasileiro',
    'Extensão de Cílios',
    'Fios tecnológicos em formato de Y que entregam preenchimento marcante, leveza e excelente retenção sem perder a elegância natural.',
    120,
    170.00,
    'Mais pedido',
    1,
    1
  ),
  (
    'volume-egipcio',
    'Volume Egípcio',
    'Extensão de Cílios',
    'Técnica com fios em W que proporciona olhar sofisticado, alinhado e com textura aveludada de alto padrão.',
    120,
    185.00,
    'Sofisticado',
    2,
    1
  ),
  (
    'efeito-fox-eyes',
    'Efeito Fox Eyes',
    'Extensão de Cílios',
    'Mapeamento estratégico alongando o canto externo para criar um olhar felino, sensual e harmonizado ao formato do rosto.',
    120,
    190.00,
    'Editorial',
    3,
    1
  ),
  (
    'volume-express',
    'Volume Express',
    'Extensão de Cílios',
    'Aplicação estratégica de preenchimento leve e rápido, ideal para realçar o olhar em eventos ou rotinas dinâmicas.',
    60,
    115.00,
    'Prático',
    4,
    1
  ),
  (
    'manutencao-cilios',
    'Manutenção de Cílios',
    'Manutenção',
    'Reposição cuidadosa e higienização dos fios para manter o volume impecável e saudável entre 15 e 21 dias.',
    90,
    110.00,
    NULL,
    5,
    1
  ),
  (
    'remocao-higienizacao',
    'Remoção Segura',
    'Manutenção',
    'Remoção delicada com produto específico que preserva a integridade e saúde dos cílios naturais.',
    30,
    45.00,
    NULL,
    6,
    1
  ),
  (
    'design-sobrancelhas',
    'Design de Sobrancelhas Personalizado',
    'Sobrancelhas & Lifting',
    'Mapeamento facial exclusivo respeitando a simetria e expressão natural do seu rosto com acabamento refinado.',
    30,
    55.00,
    NULL,
    7,
    1
  ),
  (
    'brow-lamination',
    'Brow Lamination',
    'Sobrancelhas & Lifting',
    'Alinhamento e nutrição dos fios das sobrancelhas para efeito preenchido, elegante e naturalmente encorpado.',
    60,
    130.00,
    'Tendência',
    8,
    1
  ),
  (
    'lash-lifting',
    'Lash Lifting',
    'Sobrancelhas & Lifting',
    'Curvatura, hidratação e nutrição dos cílios naturais da raiz às pontas para quem busca praticidade sem extensões.',
    60,
    120.00,
    'Natural',
    9,
    1
  )
ON DUPLICATE KEY UPDATE
  name = VALUES(name),
  category = VALUES(category),
  description = VALUES(description),
  duration_minutes = VALUES(duration_minutes),
  price = VALUES(price),
  badge = VALUES(badge),
  sort_order = VALUES(sort_order);
