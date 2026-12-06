-- Лента заказов Ozon — схема базы данных (MySQL 5.7+ / 8.x, MariaDB 10.3+)
-- Применяется автоматически веб-установщиком (/install) или вручную:
--   mysql -u USER -p DBNAME < database/schema.sql

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS users (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  email           VARCHAR(190) NOT NULL,
  password_hash   VARCHAR(255) NOT NULL,
  name            VARCHAR(120) NOT NULL DEFAULT '',
  phone           VARCHAR(20) NULL,
  role            ENUM('user','admin') NOT NULL DEFAULT 'user',
  is_super        TINYINT(1) NOT NULL DEFAULT 0,
  is_blocked      TINYINT(1) NOT NULL DEFAULT 0,
  plan_code       VARCHAR(32) NOT NULL DEFAULT 'free',
  plan_expires_at DATETIME NULL,
  extra_stores    SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  tg_chat_id      BIGINT NULL,
  tg_link_code    VARCHAR(32) NULL,
  max_user_id     BIGINT NULL,
  max_link_code   VARCHAR(32) NULL,
  tg_events       VARCHAR(64) NOT NULL DEFAULT 'created',
  tg_stores       TEXT NULL,
  owner_id        INT UNSIGNED NULL,
  invited_by      INT UNSIGNED NULL,
  store_access    TEXT NULL,
  member_role     VARCHAR(16) NOT NULL DEFAULT 'viewer',
  note            VARCHAR(500) NULL,
  contacts        TEXT NULL,
  profit_settings TEXT NULL,
  show_rub        TINYINT(1) NOT NULL DEFAULT 0,
  remind_sent_for DATETIME NULL,
  created_at      DATETIME NOT NULL,
  last_login_at   DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email),
  KEY idx_users_tg_code (tg_link_code),
  KEY idx_users_owner (owner_id),
  CONSTRAINT fk_users_owner FOREIGN KEY (owner_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Кабинет Ozon: Client-Id + Api-Key. Ключи шифруются AES-256-GCM (Crypto).
CREATE TABLE IF NOT EXISTS stores (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id           INT UNSIGNED NOT NULL,
  name              VARCHAR(120) NOT NULL,
  client_id         VARCHAR(32) NOT NULL DEFAULT '',
  company_name      VARCHAR(255) NOT NULL DEFAULT '',
  company_inn       VARCHAR(20) NOT NULL DEFAULT '',
  company_country   VARCHAR(8) NOT NULL DEFAULT '',
  currency          VARCHAR(8) NULL,
  fin_currency      VARCHAR(8) NULL,
  tax_rate          DECIMAL(5,2) NULL,
  vat_rate          DECIMAL(5,2) NULL,
  weekly_expense    DECIMAL(12,2) NULL,
  api_key_enc       TEXT NOT NULL,
  key_hint          VARCHAR(16) NOT NULL DEFAULT '',
  key_expires_at    DATETIME NULL,
  roles             TEXT NULL,
  is_premium        TINYINT(1) NOT NULL DEFAULT 0,
  is_active         TINYINT(1) NOT NULL DEFAULT 1,
  initial_done      TINYINT(1) NOT NULL DEFAULT 0,
  fbs_next_at       DATETIME NULL,
  fbs_ok_at         DATETIME NULL,
  fbs_high          DATETIME NULL,
  fbs_state         TEXT NULL,
  fbo_next_at       DATETIME NULL,
  fbo_ok_at         DATETIME NULL,
  fbo_high          DATETIME NULL,
  fbo_state         TEXT NULL,
  returns_next_at   DATETIME NULL,
  returns_ok_at     DATETIME NULL,
  returns_high      DATETIME NULL,
  cards_next_at     DATETIME NULL,
  cards_ok_at       DATETIME NULL,
  prices_next_at    DATETIME NULL,
  prices_ok_at      DATETIME NULL,
  stocks_next_at    DATETIME NULL,
  stocks_ok_at      DATETIME NULL,
  fin_next_at       DATETIME NULL,
  fin_ok_at         DATETIME NULL,
  fin_state         TEXT NULL,
  real_next_at      DATETIME NULL,
  real_ok_at        DATETIME NULL,
  real_state        TEXT NULL,
  accr_next_at      DATETIME NULL,
  accr_ok_at        DATETIME NULL,
  accr_state        TEXT NULL,
  ads_next_at       DATETIME NULL,
  ads_ok_at         DATETIME NULL,
  ads_state         TEXT NULL,
  perf_client_id    VARCHAR(190) NULL,
  perf_secret_enc   TEXT NULL,
  perf_token        TEXT NULL,
  perf_token_exp    DATETIME NULL,
  last_error        VARCHAR(500) NULL,
  last_error_at     DATETIME NULL,
  created_at        DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_stores_user (user_id),
  KEY idx_stores_client (client_id),
  CONSTRAINT fk_stores_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Отправление Ozon (заказ). В одном отправлении может быть несколько товаров.
CREATE TABLE IF NOT EXISTS postings (
  id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  store_id        INT UNSIGNED NOT NULL,
  posting_number  VARCHAR(64) NOT NULL,
  order_number    VARCHAR(64) NULL,
  order_id        BIGINT NULL,
  scheme          VARCHAR(16) NOT NULL DEFAULT 'FBS',
  status          VARCHAR(24) NOT NULL DEFAULT 'awaiting_packaging',
  substatus       VARCHAR(48) NULL,
  cancel_reason   VARCHAR(255) NULL,
  currency        VARCHAR(8) NULL,
  created_at      DATETIME NOT NULL,
  in_process_at   DATETIME NULL,
  shipment_date   DATETIME NULL,
  delivering_date DATETIME NULL,
  status_at       DATETIME NULL,
  warehouse       VARCHAR(160) NULL,
  delivery_type   VARCHAR(64) NULL,
  city            VARCHAR(160) NULL,
  region          VARCHAR(160) NULL,
  is_b2b          TINYINT(1) NOT NULL DEFAULT 0,
  is_premium      TINYINT(1) NOT NULL DEFAULT 0,
  is_express      TINYINT(1) NOT NULL DEFAULT 0,
  total_price     DECIMAL(12,2) NULL,
  items_count     INT NOT NULL DEFAULT 0,
  first_seen_at   DATETIME NOT NULL,
  notified_status VARCHAR(24) NULL,
  row_updated_at  TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uq_postings_number (store_id, posting_number),
  KEY idx_postings_created (store_id, created_at),
  KEY idx_postings_status_at (store_id, status_at),
  KEY idx_postings_updated (store_id, row_updated_at),
  KEY idx_postings_status (status, first_seen_at),
  CONSTRAINT fk_postings_store FOREIGN KEY (store_id) REFERENCES stores (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Товары отправления (SKU в Ozon — идентификатор карточки).
CREATE TABLE IF NOT EXISTS posting_items (
  store_id    INT UNSIGNED NOT NULL,
  posting_id  BIGINT UNSIGNED NOT NULL,
  sku         BIGINT NOT NULL,
  offer_id    VARCHAR(120) NULL,
  name        VARCHAR(255) NULL,
  quantity    INT NOT NULL DEFAULT 1,
  price       DECIMAL(12,2) NULL,
  currency    VARCHAR(8) NULL,
  PRIMARY KEY (store_id, posting_id, sku),
  KEY idx_pi_sku (store_id, sku),
  CONSTRAINT fk_pi_posting FOREIGN KEY (posting_id) REFERENCES postings (id) ON DELETE CASCADE,
  CONSTRAINT fk_pi_store FOREIGN KEY (store_id) REFERENCES stores (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Карточки товаров кабинета: себестоимость, тарифы Ozon (из v5/product/info/prices), цены, индекс цен, остатки.
CREATE TABLE IF NOT EXISTS products (
  store_id           INT UNSIGNED NOT NULL,
  sku                BIGINT NOT NULL,
  product_id         BIGINT NULL,
  offer_id           VARCHAR(120) NULL,
  name               VARCHAR(255) NULL,
  category           VARCHAR(255) NULL,
  brand              VARCHAR(160) NULL,
  image              VARCHAR(500) NULL,
  volume_l           DECIMAL(10,3) NULL,
  dims               VARCHAR(40) NULL,
  weight_g           INT NULL,
  cost_price         DECIMAL(12,2) NULL,
  price              DECIMAL(12,2) NULL,
  old_price          DECIMAL(12,2) NULL,
  min_price          DECIMAL(12,2) NULL,
  marketing_price    DECIMAL(12,2) NULL,
  net_price          DECIMAL(12,2) NULL,
  vat                DECIMAL(5,2) NULL,
  commission_fbo     DECIMAL(6,2) NULL,
  commission_fbs     DECIMAL(6,2) NULL,
  commission_rfbs    DECIMAL(6,2) NULL,
  commission_fbp     DECIMAL(6,2) NULL,
  acquiring          DECIMAL(6,2) NULL,
  last_mile_fbo      DECIMAL(10,2) NULL,
  last_mile_fbs      DECIMAL(10,2) NULL,
  direct_flow_fbo    DECIMAL(10,2) NULL,
  direct_flow_fbs    DECIMAL(10,2) NULL,
  return_flow_fbo    DECIMAL(10,2) NULL,
  return_flow_fbs    DECIMAL(10,2) NULL,
  first_mile_fbs     DECIMAL(10,2) NULL,
  price_index        VARCHAR(16) NULL,
  competitor_price   DECIMAL(12,2) NULL,
  stock_fbo          INT NULL,
  stock_fbs          INT NULL,
  stock_rfbs         INT NULL,
  stock_total        INT NULL,
  stock_at           DATETIME NULL,
  updated_at         DATETIME NOT NULL,
  PRIMARY KEY (store_id, sku),
  KEY idx_products_offer (store_id, offer_id),
  CONSTRAINT fk_products_store FOREIGN KEY (store_id) REFERENCES stores (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Возвраты FBO/FBS (/v1/returns/list).
CREATE TABLE IF NOT EXISTS returns (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  store_id       INT UNSIGNED NOT NULL,
  return_id      VARCHAR(64) NOT NULL,
  posting_number VARCHAR(64) NULL,
  order_number   VARCHAR(64) NULL,
  sku            BIGINT NULL,
  offer_id       VARCHAR(120) NULL,
  name           VARCHAR(255) NULL,
  quantity       INT NOT NULL DEFAULT 1,
  price          DECIMAL(12,2) NULL,
  status         VARCHAR(32) NULL,
  return_type    VARCHAR(32) NULL,
  scheme         VARCHAR(16) NULL,
  created_at     DATETIME NULL,
  status_at      DATETIME NULL,
  updated_at     DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_returns_id (store_id, return_id),
  KEY idx_returns_created (store_id, created_at),
  CONSTRAINT fk_returns_store FOREIGN KEY (store_id) REFERENCES stores (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Справочник типов начислений Ozon (/v1/finance/accrual/types).
CREATE TABLE IF NOT EXISTS fin_accrual_types (
  store_id    INT UNSIGNED NOT NULL,
  type_id     INT NOT NULL,
  name        VARCHAR(160) NOT NULL,
  description VARCHAR(500) NULL,
  updated_at  DATETIME NOT NULL,
  PRIMARY KEY (store_id, type_id),
  CONSTRAINT fk_fat_store FOREIGN KEY (store_id) REFERENCES stores (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Начисления Ozon по дням и SKU (/v1/finance/accrual/by-day): основа финансов.
-- Одна строка — часть начисления: sale (реализация товара), delivery (доставка), fee (услуга по SKU или отправлению),
-- non_item (начисление по продавцу), container (по контейнеру). Суммы со знаком: расходы отрицательные.
CREATE TABLE IF NOT EXISTS fin_accruals (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  store_id       INT UNSIGNED NOT NULL,
  accrual_id     BIGINT NOT NULL DEFAULT 0,
  day            DATE NOT NULL,
  kind           VARCHAR(16) NOT NULL DEFAULT 'fee',
  posting_number VARCHAR(64) NULL,
  sku            BIGINT NULL,
  type_id        INT NULL,
  type_name      VARCHAR(160) NULL,
  amount         DECIMAL(14,2) NOT NULL DEFAULT 0,
  currency       VARCHAR(8) NULL,
  sale_amount    DECIMAL(14,2) NOT NULL DEFAULT 0,
  sale_price     DECIMAL(14,2) NOT NULL DEFAULT 0,
  seller_price   DECIMAL(14,2) NOT NULL DEFAULT 0,
  commission     DECIMAL(14,2) NOT NULL DEFAULT 0,
  sale_commission DECIMAL(14,2) NOT NULL DEFAULT 0,
  bonus          DECIMAL(14,2) NOT NULL DEFAULT 0,
  coinvestment   DECIMAL(14,2) NOT NULL DEFAULT 0,
  delivery       DECIMAL(14,2) NOT NULL DEFAULT 0,
  qty            INT NOT NULL DEFAULT 0,
  delivery_schema VARCHAR(16) NULL,
  source         VARCHAR(12) NOT NULL DEFAULT 'accrual',
  accr_key       CHAR(32) NOT NULL,
  created_at     DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_accr (store_id, accr_key),
  KEY idx_accr_day (store_id, day),
  KEY idx_accr_sku (store_id, sku),
  KEY idx_accr_type (store_id, type_id),
  KEY idx_accr_posting (store_id, posting_number),
  CONSTRAINT fk_accr_store FOREIGN KEY (store_id) REFERENCES stores (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Отчёт о реализации Ozon за месяц (/v2/finance/realization), строки по отправлению и SKU.
CREATE TABLE IF NOT EXISTS fin_realization (
  store_id         INT UNSIGNED NOT NULL,
  month            CHAR(7) NOT NULL,
  row_number       INT NOT NULL DEFAULT 0,
  posting_number   VARCHAR(64) NOT NULL DEFAULT '',
  sku              BIGINT NOT NULL DEFAULT 0,
  offer_id         VARCHAR(120) NULL,
  name             VARCHAR(255) NULL,
  barcode          VARCHAR(64) NULL,
  order_date       DATE NULL,
  seller_price     DECIMAL(12,2) NULL,
  commission_ratio DECIMAL(8,4) NULL,
  sales_qty        INT NOT NULL DEFAULT 0,
  sales_price      DECIMAL(14,2) NOT NULL DEFAULT 0,
  sales_total      DECIMAL(14,2) NOT NULL DEFAULT 0,
  sales_commission DECIMAL(14,2) NOT NULL DEFAULT 0,
  sales_bonus      DECIMAL(14,2) NOT NULL DEFAULT 0,
  sales_stars      DECIMAL(14,2) NOT NULL DEFAULT 0,
  sales_comp       DECIMAL(14,2) NOT NULL DEFAULT 0,
  delivery_qty     INT NOT NULL DEFAULT 0,
  delivery_total   DECIMAL(14,2) NOT NULL DEFAULT 0,
  delivery_comm    DECIMAL(14,2) NOT NULL DEFAULT 0,
  return_qty       INT NOT NULL DEFAULT 0,
  return_total     DECIMAL(14,2) NOT NULL DEFAULT 0,
  return_comm      DECIMAL(14,2) NOT NULL DEFAULT 0,
  return_bonus     DECIMAL(14,2) NOT NULL DEFAULT 0,
  raw              JSON NULL,
  updated_at       DATETIME NOT NULL,
  PRIMARY KEY (store_id, month, posting_number, sku, row_number),
  KEY idx_real_month (store_id, month),
  KEY idx_real_sku (store_id, sku),
  CONSTRAINT fk_real_store FOREIGN KEY (store_id) REFERENCES stores (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Транзакции Ozon (/v3/finance/transaction/list): резервный источник расходов и рекламы.
CREATE TABLE IF NOT EXISTS fin_transactions (
  store_id            INT UNSIGNED NOT NULL,
  operation_id        BIGINT NOT NULL,
  operation_date      DATE NOT NULL,
  operation_type      VARCHAR(80) NULL,
  operation_type_name VARCHAR(160) NULL,
  type                VARCHAR(20) NULL,
  amount              DECIMAL(14,2) NOT NULL DEFAULT 0,
  accruals_for_sale   DECIMAL(14,2) NOT NULL DEFAULT 0,
  sale_commission     DECIMAL(14,2) NOT NULL DEFAULT 0,
  delivery_charge     DECIMAL(14,2) NOT NULL DEFAULT 0,
  return_delivery     DECIMAL(14,2) NOT NULL DEFAULT 0,
  posting_number      VARCHAR(64) NULL,
  scheme              VARCHAR(16) NULL,
  items               JSON NULL,
  services            JSON NULL,
  updated_at          DATETIME NOT NULL,
  PRIMARY KEY (store_id, operation_id),
  KEY idx_ft_date (store_id, operation_date),
  CONSTRAINT fk_ft_store FOREIGN KEY (store_id) REFERENCES stores (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Реклама Ozon Performance API: расходы по кампаниям и SKU.
CREATE TABLE IF NOT EXISTS fin_ads (
  store_id      INT UNSIGNED NOT NULL,
  day           DATE NOT NULL,
  campaign_id   VARCHAR(32) NOT NULL DEFAULT '',
  campaign_name VARCHAR(255) NULL,
  sku           BIGINT NOT NULL DEFAULT 0,
  spend         DECIMAL(12,2) NOT NULL DEFAULT 0,
  views         INT NOT NULL DEFAULT 0,
  clicks        INT NOT NULL DEFAULT 0,
  orders        INT NOT NULL DEFAULT 0,
  revenue       DECIMAL(12,2) NOT NULL DEFAULT 0,
  updated_at    DATETIME NOT NULL,
  PRIMARY KEY (store_id, day, campaign_id, sku),
  KEY idx_ads_day (store_id, day),
  KEY idx_ads_sku (store_id, sku),
  CONSTRAINT fk_ads_store FOREIGN KEY (store_id) REFERENCES stores (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Операционные расходы (реклама вне Ozon, зарплаты, аренда и т. п.) — вручную.
CREATE TABLE IF NOT EXISTS fin_expenses (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id     INT UNSIGNED NOT NULL,
  store_id    INT UNSIGNED NULL,
  day         DATE NOT NULL,
  category    VARCHAR(80) NOT NULL,
  sku         BIGINT NULL,
  amount      DECIMAL(12,2) NOT NULL,
  note        VARCHAR(255) NULL,
  created_at  DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_exp_user (user_id, day),
  CONSTRAINT fk_exp_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Сгенерированные отчёты Ozon (хранение/размещение, продажи маркированных и др.): ссылка и период.
CREATE TABLE IF NOT EXISTS fin_reports (
  store_id    INT UNSIGNED NOT NULL,
  code        VARCHAR(120) NOT NULL,
  report_type VARCHAR(64) NOT NULL,
  period_from DATE NULL,
  period_to   DATE NULL,
  state       VARCHAR(20) NOT NULL DEFAULT 'new',
  file_url    VARCHAR(1000) NULL,
  rows_count  INT NOT NULL DEFAULT 0,
  created_at  DATETIME NOT NULL,
  updated_at  DATETIME NOT NULL,
  PRIMARY KEY (store_id, code),
  KEY idx_frep_type (store_id, report_type),
  CONSTRAINT fk_frep_store FOREIGN KEY (store_id) REFERENCES stores (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payments (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id     INT UNSIGNED NOT NULL,
  plan_code   VARCHAR(32) NOT NULL,
  kind        VARCHAR(16) NOT NULL DEFAULT 'plan',
  months      TINYINT UNSIGNED NOT NULL,
  extra_stores SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  ref_id      INT UNSIGNED NULL,
  amount      DECIMAL(10,2) NOT NULL,
  provider    VARCHAR(20) NOT NULL DEFAULT 'yookassa',
  provider_id VARCHAR(64) NULL,
  card        VARCHAR(80) NULL,
  status      VARCHAR(20) NOT NULL DEFAULT 'pending',
  created_at  DATETIME NOT NULL,
  paid_at     DATETIME NULL,
  period_from DATETIME NULL,
  period_to   DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_payments_user (user_id),
  KEY idx_payments_provider (provider_id),
  CONSTRAINT fk_payments_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS password_resets (
  token_hash CHAR(64) NOT NULL,
  user_id    INT UNSIGNED NOT NULL,
  expires_at DATETIME NOT NULL,
  PRIMARY KEY (token_hash),
  KEY idx_resets_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_attempts (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  ip           VARCHAR(45) NOT NULL,
  attempted_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_attempts_ip (ip, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sync_log (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  store_id   INT UNSIGNED NOT NULL,
  source     VARCHAR(16) NOT NULL,
  ok         TINYINT(1) NOT NULL,
  rows_count INT NOT NULL DEFAULT 0,
  message    VARCHAR(500) NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_sync_store (store_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS settings (
  name  VARCHAR(64) NOT NULL,
  value TEXT NULL,
  PRIMARY KEY (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS api_keys (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id      INT UNSIGNED NOT NULL,
  name         VARCHAR(80) NOT NULL,
  token_hash   CHAR(64) NOT NULL,
  token_hint   VARCHAR(16) NOT NULL,
  requests     INT UNSIGNED NOT NULL DEFAULT 0,
  last_used_at DATETIME NULL,
  last_ip      VARCHAR(45) NULL,
  created_at   DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_api_token (token_hash),
  KEY idx_api_user (user_id),
  CONSTRAINT fk_api_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fx_rates (
  code  CHAR(3) NOT NULL,
  day   DATE NOT NULL,
  rate  DECIMAL(16,8) NOT NULL,
  PRIMARY KEY (code, day)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS store_load (
  store_id INT UNSIGNED NOT NULL,
  day      DATE NOT NULL,
  runs     INT UNSIGNED NOT NULL DEFAULT 0,
  ms       INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (store_id, day)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS account_grants (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  owner_id   INT UNSIGNED NOT NULL,
  agency_id  INT UNSIGNED NOT NULL,
  expires_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_grant (owner_id, agency_id),
  KEY idx_grant_agency (agency_id),
  CONSTRAINT fk_grant_owner FOREIGN KEY (owner_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_grant_agency FOREIGN KEY (agency_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS member_requests (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  owner_id   INT UNSIGNED NOT NULL,
  member_id  INT UNSIGNED NOT NULL,
  kind       VARCHAR(16) NOT NULL DEFAULT 'store',
  message    VARCHAR(500) NULL,
  created_at DATETIME NOT NULL,
  done_at    DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_req_owner (owner_id, done_at),
  CONSTRAINT fk_req_owner FOREIGN KEY (owner_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_req_member FOREIGN KEY (member_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS store_clients (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  store_id     INT UNSIGNED NOT NULL,
  owner_id     INT UNSIGNED NOT NULL,
  user_id      INT UNSIGNED NOT NULL,
  token_hash   CHAR(64) NULL,
  created_at   DATETIME NOT NULL,
  confirmed_at DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_store_client (store_id, user_id),
  KEY idx_sc_user (user_id, confirmed_at),
  KEY idx_sc_owner (owner_id),
  CONSTRAINT fk_sc_store FOREIGN KEY (store_id) REFERENCES stores (id) ON DELETE CASCADE,
  CONSTRAINT fk_sc_owner FOREIGN KEY (owner_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_sc_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
