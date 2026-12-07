-- =====================================================================
-- Metro Kitchen Innovations Inc. (Top Tokyo Grocers)
-- Dual-Channel Ordering and Distribution Platform
-- MySQL / MariaDB schema (XAMPP). Translated from the Commerce Modular ERDs.
-- Modules: Access, Business, Catalog, Inventory, Orders, Finance, Governance
--
-- You normally do NOT need to import this file yourself: the app creates the
-- database, the tables and the demo data the first time you open it.
-- To import by hand in phpMyAdmin: create a database named metro_kitchen_db,
-- import this file, then import database/demo_data.sql.
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- =====================================================================
-- ACCESS
-- =====================================================================
CREATE TABLE roles (
  role_id   BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  code      VARCHAR(40) NOT NULL UNIQUE,
  name      VARCHAR(80) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE permissions (
  permission_id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  code          VARCHAR(100) NOT NULL UNIQUE,
  description   TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE users (
  user_id       BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  role_id       BIGINT NOT NULL,
  email         VARCHAR(254) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  status        VARCHAR(24) NOT NULL DEFAULT 'active',
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT users_status_chk CHECK (status IN ('active','pending','rejected','deactivated')),
  CONSTRAINT users_role_fk FOREIGN KEY (role_id) REFERENCES roles(role_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE role_permissions (
  role_id       BIGINT NOT NULL,
  permission_id BIGINT NOT NULL,
  revoked_at    DATETIME NULL,  -- soft delete: permission taken from the role; the row is kept
  PRIMARY KEY (role_id, permission_id),
  FOREIGN KEY (role_id) REFERENCES roles(role_id) ON DELETE CASCADE,
  FOREIGN KEY (permission_id) REFERENCES permissions(permission_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_permissions (
  user_id       BIGINT NOT NULL,
  permission_id BIGINT NOT NULL,
  effect        VARCHAR(8) NOT NULL,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  revoked_at    DATETIME NULL,  -- soft delete: override removed; the row is kept
  PRIMARY KEY (user_id, permission_id),
  CONSTRAINT user_permissions_effect_chk CHECK (effect IN ('allow','deny')),
  FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
  FOREIGN KEY (permission_id) REFERENCES permissions(permission_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- BUSINESS
-- =====================================================================
CREATE TABLE customer_profiles (
  user_id    BIGINT NOT NULL PRIMARY KEY,
  full_name  VARCHAR(160) NOT NULL,
  phone      VARCHAR(32),
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE customer_addresses (
  address_id     BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id        BIGINT NOT NULL,
  label          VARCHAR(80),
  recipient_name VARCHAR(160) NOT NULL,
  phone          VARCHAR(32) NOT NULL,
  address_text   TEXT NOT NULL,
  is_active      TINYINT(1) NOT NULL DEFAULT 1,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE business_profiles (
  business_id      BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id          BIGINT NOT NULL UNIQUE,
  business_name    VARCHAR(200) NOT NULL,
  contact_name     VARCHAR(160) NOT NULL,
  phone            VARCHAR(32) NOT NULL,
  business_address TEXT NOT NULL,
  updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  tin              VARCHAR(20) NULL,
  shipping_address TEXT NULL,
  credit_limit     DECIMAL(15,2) NULL,
  FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE business_applications (
  application_id   BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  business_id      BIGINT NOT NULL,
  application_no   INT NOT NULL,
  business_name    VARCHAR(200) NOT NULL,
  contact_name     VARCHAR(160) NOT NULL,
  contact_email    VARCHAR(254) NOT NULL,
  phone            VARCHAR(32) NOT NULL,
  business_address TEXT NOT NULL,
  status           VARCHAR(20) NOT NULL DEFAULT 'pending',
  submitted_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  reviewed_by      BIGINT NULL,
  reviewed_at      DATETIME NULL,
  review_reason    TEXT,
  tin              VARCHAR(20) NULL,
  shipping_address TEXT NULL,
  UNIQUE KEY (business_id, application_no),
  CONSTRAINT business_applications_status_chk CHECK (status IN ('pending','approved','rejected')),
  FOREIGN KEY (business_id) REFERENCES business_profiles(business_id) ON DELETE CASCADE,
  FOREIGN KEY (reviewed_by) REFERENCES users(user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE business_documents (
  document_id       BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  application_id    BIGINT NOT NULL,
  document_type     VARCHAR(50) NOT NULL,
  object_key        VARCHAR(255) NOT NULL UNIQUE,
  original_filename VARCHAR(255) NOT NULL,
  mime_type         VARCHAR(100) NOT NULL,
  uploaded_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (application_id) REFERENCES business_applications(application_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE business_payment_terms (
  term_id       BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  business_id   BIGINT NOT NULL,
  due_days      INT NOT NULL,
  status        VARCHAR(20) NOT NULL DEFAULT 'proposed',
  proposed_by   BIGINT NOT NULL,
  proposed_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  reviewed_by   BIGINT NULL,
  reviewed_at   DATETIME NULL,
  review_reason TEXT,
  effective_at  DATETIME NULL,
  CONSTRAINT business_payment_terms_days_chk CHECK (due_days >= 0),
  CONSTRAINT business_payment_terms_status_chk CHECK (status IN ('proposed','active','rejected','superseded')),
  FOREIGN KEY (business_id) REFERENCES business_profiles(business_id) ON DELETE CASCADE,
  FOREIGN KEY (proposed_by) REFERENCES users(user_id),
  FOREIGN KEY (reviewed_by) REFERENCES users(user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- CATALOG
-- =====================================================================
CREATE TABLE item_categories (
  category_id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name        VARCHAR(100) NOT NULL UNIQUE,
  is_active   TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE units_of_measure (
  unit_id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  code    VARCHAR(24) NOT NULL UNIQUE,
  name    VARCHAR(80) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE items (
  item_id       BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  category_id   BIGINT NULL,
  item_type     VARCHAR(20) NOT NULL,
  name          VARCHAR(200) NOT NULL,
  base_unit_id  BIGINT NOT NULL,
  description   TEXT,
  is_fractional TINYINT(1) NOT NULL DEFAULT 0,
  is_active     TINYINT(1) NOT NULL DEFAULT 1,
  image_url     VARCHAR(255),
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT items_type_chk CHECK (item_type IN ('finished_product')),
  FOREIGN KEY (category_id) REFERENCES item_categories(category_id),
  FOREIGN KEY (base_unit_id) REFERENCES units_of_measure(unit_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE item_variants (
  variant_id  BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  item_id     BIGINT NOT NULL,
  sku         VARCHAR(80) NOT NULL UNIQUE,
  variant_key VARCHAR(255) NOT NULL,
  is_active   TINYINT(1) NOT NULL DEFAULT 1,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (item_id) REFERENCES items(item_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE variant_attributes (
  attribute_id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name         VARCHAR(80) NOT NULL UNIQUE,
  is_active    TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE variant_attribute_values (
  value_id     BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  attribute_id BIGINT NOT NULL,
  value_label  VARCHAR(120) NOT NULL,
  is_active    TINYINT(1) NOT NULL DEFAULT 1,
  FOREIGN KEY (attribute_id) REFERENCES variant_attributes(attribute_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE item_variant_attribute_values (
  variant_id   BIGINT NOT NULL,
  attribute_id BIGINT NOT NULL,
  value_id     BIGINT NOT NULL,
  PRIMARY KEY (variant_id, attribute_id),
  FOREIGN KEY (variant_id) REFERENCES item_variants(variant_id) ON DELETE CASCADE,
  FOREIGN KEY (attribute_id) REFERENCES variant_attributes(attribute_id),
  FOREIGN KEY (value_id) REFERENCES variant_attribute_values(value_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE item_selling_units (
  selling_unit_id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  variant_id      BIGINT NOT NULL,
  unit_id         BIGINT NOT NULL,
  base_quantity   DECIMAL(18,6) NOT NULL,
  allows_fraction TINYINT(1) NOT NULL DEFAULT 0,
  is_active       TINYINT(1) NOT NULL DEFAULT 1,
  CONSTRAINT item_selling_units_qty_chk CHECK (base_quantity > 0),
  FOREIGN KEY (variant_id) REFERENCES item_variants(variant_id) ON DELETE CASCADE,
  FOREIGN KEY (unit_id) REFERENCES units_of_measure(unit_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One offer per channel. B2B and B2C never share pricing.
CREATE TABLE catalog_offers (
  offer_id        BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  selling_unit_id BIGINT NOT NULL,
  channel         VARCHAR(3) NOT NULL,
  unit_price      DECIMAL(15,2) NOT NULL,
  unit_discount   DECIMAL(15,2) NOT NULL DEFAULT 0,
  min_order_qty   DECIMAL(18,6) NOT NULL DEFAULT 1,
  is_active       TINYINT(1) NOT NULL DEFAULT 1,
  updated_by      BIGINT NULL,
  updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY (selling_unit_id, channel),
  CONSTRAINT catalog_offers_channel_chk CHECK (channel IN ('B2B','B2C')),
  CONSTRAINT catalog_offers_price_chk CHECK (unit_price >= 0 AND unit_discount >= 0),
  FOREIGN KEY (selling_unit_id) REFERENCES item_selling_units(selling_unit_id) ON DELETE CASCADE,
  FOREIGN KEY (updated_by) REFERENCES users(user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- INVENTORY (finished products only; MKI keeps no raw-material stock in this system)
-- =====================================================================
CREATE TABLE finished_product_inventory (
  variant_id          BIGINT NOT NULL PRIMARY KEY,
  stock_quantity      DECIMAL(18,6) NOT NULL DEFAULT 0,
  low_stock_threshold DECIMAL(18,6) NOT NULL DEFAULT 0,
  expiration_date     DATE NULL,
  updated_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT finished_stock_chk CHECK (stock_quantity >= 0),
  FOREIGN KEY (variant_id) REFERENCES item_variants(variant_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- =====================================================================
-- ORDERS
-- =====================================================================
CREATE TABLE carts (
  cart_id    BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id    BIGINT NOT NULL UNIQUE,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE cart_items (
  cart_item_id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  cart_id      BIGINT NOT NULL,
  offer_id     BIGINT NOT NULL,
  quantity     DECIMAL(18,6) NOT NULL,
  updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  removed_at     DATETIME NULL,     -- soft delete: removed from the cart or turned into an order; the row is kept
  removal_reason VARCHAR(16) NULL,  -- 'removed' or 'ordered'
  KEY cart_items_active (cart_id, offer_id, removed_at),
  CONSTRAINT cart_items_qty_chk CHECK (quantity > 0),
  FOREIGN KEY (cart_id) REFERENCES carts(cart_id) ON DELETE CASCADE,
  FOREIGN KEY (offer_id) REFERENCES catalog_offers(offer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE sales_orders (
  order_id            BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  order_number        VARCHAR(40) NOT NULL UNIQUE,
  user_id             BIGINT NOT NULL,
  channel             VARCHAR(3) NOT NULL,
  term_id             BIGINT NULL,
  payment_policy      VARCHAR(24) NOT NULL,
  status              VARCHAR(30) NOT NULL DEFAULT 'pending',
  billing_name        VARCHAR(200) NOT NULL,
  billing_address     TEXT,
  delivery_fee        DECIMAL(15,2) NOT NULL DEFAULT 0,
  vat_rate            DECIMAL(6,4) NOT NULL DEFAULT 0,   -- snapshot; B2B adds VAT, B2C prices are VAT-inclusive
  submitted_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  confirmed_at        DATETIME NULL,
  payment_deadline_at DATETIME NULL,
  credit_due_on       DATE NULL,
  updated_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  prices_include_vat  TINYINT(1) NOT NULL DEFAULT 0,
  KEY sales_orders_channel_status (channel, status),
  KEY sales_orders_user (user_id),
  KEY sales_orders_submitted (submitted_at),
  CONSTRAINT sales_orders_channel_chk CHECK (channel IN ('B2B','B2C')),
  CONSTRAINT sales_orders_policy_chk CHECK (payment_policy IN ('prepaid','cod','post_delivery')),
  FOREIGN KEY (user_id) REFERENCES users(user_id),
  FOREIGN KEY (term_id) REFERENCES business_payment_terms(term_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE sales_order_items (
  order_item_id          BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  order_id               BIGINT NOT NULL,
  offer_id               BIGINT NOT NULL,
  sku_snapshot           VARCHAR(80) NOT NULL,
  item_name_snapshot     VARCHAR(200) NOT NULL,
  variant_snapshot       VARCHAR(255),
  unit_snapshot          VARCHAR(80) NOT NULL,
  quantity               DECIMAL(18,6) NOT NULL,
  base_quantity_per_unit DECIMAL(18,6) NOT NULL,
  unit_price             DECIMAL(15,2) NOT NULL,
  unit_discount          DECIMAL(15,2) NOT NULL DEFAULT 0,
  CONSTRAINT sales_order_items_qty_chk CHECK (quantity > 0),
  FOREIGN KEY (order_id) REFERENCES sales_orders(order_id) ON DELETE CASCADE,
  FOREIGN KEY (offer_id) REFERENCES catalog_offers(offer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE stock_movements (
  movement_id    BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  variant_id     BIGINT NOT NULL,
  order_item_id  BIGINT NULL,
  movement_type  VARCHAR(30) NOT NULL,
  quantity_delta DECIMAL(18,6) NOT NULL,
  reason         TEXT NOT NULL,
  performed_by   BIGINT NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY stock_movements_created (created_at),
  CONSTRAINT stock_movements_type_chk CHECK (movement_type IN ('order_deduction','cancellation_restore','failed_delivery_restore','manual_adjustment','receiving')),
  FOREIGN KEY (variant_id) REFERENCES item_variants(variant_id),
  FOREIGN KEY (order_item_id) REFERENCES sales_order_items(order_item_id),
  FOREIGN KEY (performed_by) REFERENCES users(user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE order_status_history (
  history_id  BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  order_id    BIGINT NOT NULL,
  from_status VARCHAR(30),
  to_status   VARCHAR(30) NOT NULL,
  reason      TEXT,
  changed_by  BIGINT NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (order_id) REFERENCES sales_orders(order_id) ON DELETE CASCADE,
  FOREIGN KEY (changed_by) REFERENCES users(user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE cancellation_requests (
  cancellation_id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  order_id        BIGINT NOT NULL,
  requested_by    BIGINT NOT NULL,
  request_type    VARCHAR(24) NOT NULL DEFAULT 'full',
  reason          TEXT NOT NULL,
  status          VARCHAR(20) NOT NULL DEFAULT 'pending',
  requested_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  reviewed_by     BIGINT NULL,
  reviewed_at     DATETIME NULL,
  review_reason   TEXT,
  CONSTRAINT cancellation_type_chk CHECK (request_type IN ('full','partial')),
  CONSTRAINT cancellation_status_chk CHECK (status IN ('pending','approved','rejected')),
  FOREIGN KEY (order_id) REFERENCES sales_orders(order_id) ON DELETE CASCADE,
  FOREIGN KEY (requested_by) REFERENCES users(user_id),
  FOREIGN KEY (reviewed_by) REFERENCES users(user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE order_fulfillments (
  fulfillment_id    BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  order_id          BIGINT NOT NULL UNIQUE,
  method            VARCHAR(12) NOT NULL,
  source_address_id BIGINT NULL,
  recipient_name    VARCHAR(160),
  recipient_phone   VARCHAR(32),
  delivery_address  TEXT,
  scheduled_at      DATETIME NULL,
  status            VARCHAR(24) NOT NULL DEFAULT 'pending',
  fulfilled_at      DATETIME NULL,
  updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fulfillment_method_chk CHECK (method IN ('delivery','pickup')),
  FOREIGN KEY (order_id) REFERENCES sales_orders(order_id) ON DELETE CASCADE,
  FOREIGN KEY (source_address_id) REFERENCES customer_addresses(address_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fulfillment_attempts (
  attempt_id        BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  fulfillment_id    BIGINT NOT NULL,
  attempt_no        INT NOT NULL,
  scheduled_at      DATETIME NULL,
  started_at        DATETIME NULL,
  ended_at          DATETIME NULL,
  outcome           VARCHAR(20) NOT NULL DEFAULT 'scheduled',
  failure_reason    TEXT,
  stock_returned_at DATETIME NULL,
  recorded_by       BIGINT NULL,
  UNIQUE KEY (fulfillment_id, attempt_no),
  CONSTRAINT attempt_outcome_chk CHECK (outcome IN ('scheduled','in_transit','delivered','failed')),
  FOREIGN KEY (fulfillment_id) REFERENCES order_fulfillments(fulfillment_id) ON DELETE CASCADE,
  FOREIGN KEY (recorded_by) REFERENCES users(user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- FINANCE
-- =====================================================================
CREATE TABLE payment_methods (
  method_id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  code      VARCHAR(24) NOT NULL UNIQUE,
  name      VARCHAR(80) NOT NULL,
  channel   VARCHAR(4) NOT NULL DEFAULT 'BOTH',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  CONSTRAINT payment_methods_channel_chk CHECK (channel IN ('B2B','B2C','BOTH'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payments (
  payment_id              BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  order_id                BIGINT NOT NULL,
  method_id               BIGINT NOT NULL,
  payment_number          VARCHAR(40) NOT NULL UNIQUE,
  amount                  DECIMAL(15,2) NOT NULL,
  external_reference      VARCHAR(200),
  proof_object_key        VARCHAR(255),          -- uploaded screenshot of the e-wallet / bank transfer (optional)
  status                  VARCHAR(24) NOT NULL DEFAULT 'pending',
  processed_externally_at DATETIME NULL,
  recorded_by             BIGINT NULL,
  confirmed_by            BIGINT NULL,
  received_at             DATETIME NULL,
  confirmed_at            DATETIME NULL,
  created_at              DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at              DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY payments_order (order_id),
  KEY payments_status (status),
  CONSTRAINT payments_amount_chk CHECK (amount >= 0),
  CONSTRAINT payments_status_chk CHECK (status IN ('awaiting','pending','verified','rejected','voided')),
  FOREIGN KEY (order_id) REFERENCES sales_orders(order_id) ON DELETE CASCADE,
  FOREIGN KEY (method_id) REFERENCES payment_methods(method_id),
  FOREIGN KEY (recorded_by) REFERENCES users(user_id),
  FOREIGN KEY (confirmed_by) REFERENCES users(user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE gateway_transactions (
  gateway_transaction_id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  payment_id             BIGINT NOT NULL UNIQUE,
  provider               VARCHAR(60) NOT NULL,
  external_reference     VARCHAR(200),
  idempotency_key        VARCHAR(120) NOT NULL UNIQUE,
  provider_status        VARCHAR(50) NOT NULL,
  created_at             DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at             DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (payment_id) REFERENCES payments(payment_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE gateway_events (
  gateway_event_id       BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  gateway_transaction_id BIGINT NULL,
  provider               VARCHAR(60) NOT NULL,
  external_event_id      VARCHAR(200) NOT NULL,
  event_type             VARCHAR(80) NOT NULL,
  processing_status      VARCHAR(20) NOT NULL,
  received_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  processed_at           DATETIME NULL,
  error_note             TEXT,
  UNIQUE KEY (provider, external_event_id),
  FOREIGN KEY (gateway_transaction_id) REFERENCES gateway_transactions(gateway_transaction_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Demo only: payments made on the simulated e-wallet screen (pay.php), opened by scanning the payment QR code.
CREATE TABLE wallet_simulations (
  sim_id      BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  bill_ref    VARCHAR(40) NOT NULL,
  method_code VARCHAR(40) NOT NULL,
  amount      DECIMAL(15,2) NOT NULL,
  reference   VARCHAR(30) NOT NULL UNIQUE,
  payment_id  BIGINT NULL,
  paid_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_wallet_bill (bill_ref, method_code, amount),
  FOREIGN KEY (payment_id) REFERENCES payments(payment_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payment_status_history (
  history_id       BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  payment_id       BIGINT NOT NULL,
  from_status      VARCHAR(24),
  to_status        VARCHAR(24) NOT NULL,
  reason           TEXT,
  changed_by       BIGINT NULL,
  gateway_event_id BIGINT NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (payment_id) REFERENCES payments(payment_id) ON DELETE CASCADE,
  FOREIGN KEY (changed_by) REFERENCES users(user_id),
  FOREIGN KEY (gateway_event_id) REFERENCES gateway_events(gateway_event_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE receipts (
  receipt_id     BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  payment_id     BIGINT NOT NULL UNIQUE,
  receipt_number VARCHAR(40) NOT NULL UNIQUE,
  issued_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  status         VARCHAR(12) NOT NULL DEFAULT 'issued',
  voided_at      DATETIME NULL,
  void_reason    TEXT,
  CONSTRAINT receipts_status_chk CHECK (status IN ('issued','voided')),
  FOREIGN KEY (payment_id) REFERENCES payments(payment_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE invoices (
  invoice_id     BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  order_id       BIGINT NOT NULL UNIQUE,
  invoice_number VARCHAR(40) NOT NULL UNIQUE,
  issued_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (order_id) REFERENCES sales_orders(order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE refunds (
  refund_id       BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  payment_id      BIGINT NOT NULL,
  cancellation_id BIGINT NULL,
  amount          DECIMAL(15,2) NOT NULL,
  status          VARCHAR(20) NOT NULL DEFAULT 'pending',
  reason          TEXT NOT NULL,
  recorded_by     BIGINT NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT refunds_amount_chk CHECK (amount >= 0),
  FOREIGN KEY (payment_id) REFERENCES payments(payment_id),
  FOREIGN KEY (cancellation_id) REFERENCES cancellation_requests(cancellation_id),
  FOREIGN KEY (recorded_by) REFERENCES users(user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- GOVERNANCE
-- =====================================================================
CREATE TABLE audit_logs (
  audit_id       BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  actor_user_id  BIGINT NULL,
  acting_role_id BIGINT NULL,
  actor_type     VARCHAR(16) NOT NULL,
  action         VARCHAR(80) NOT NULL,
  entity_name    VARCHAR(100),
  entity_key     VARCHAR(255),
  outcome        VARCHAR(16) NOT NULL,
  changes        LONGTEXT,
  request_id     VARCHAR(100),
  ip_address     VARCHAR(45),
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY audit_logs_created (created_at),
  CONSTRAINT audit_actor_type_chk CHECK (actor_type IN ('user','system')),
  CONSTRAINT audit_outcome_chk CHECK (outcome IN ('success','denied','failure')),
  FOREIGN KEY (actor_user_id) REFERENCES users(user_id),
  FOREIGN KEY (acting_role_id) REFERENCES roles(role_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE system_settings (
  setting_key   VARCHAR(100) NOT NULL PRIMARY KEY,
  setting_value LONGTEXT NOT NULL,
  updated_by    BIGINT NULL,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (updated_by) REFERENCES users(user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- In-app notifications (B2C/B2B "Notifications" screens)
CREATE TABLE notifications (
  notification_id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id         BIGINT NOT NULL,
  title           VARCHAR(160) NOT NULL,
  body            TEXT NOT NULL,
  link            VARCHAR(255),
  is_read         TINYINT(1) NOT NULL DEFAULT 0,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  deleted_at      DATETIME NULL,  -- soft delete: hidden from the user, kept in the database
  KEY notifications_user (user_id, created_at),
  FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- Order totals (B2C prices are VAT-inclusive; B2B adds VAT on top of the subtotal)
-- prices_include_vat = 1: VAT is inside the prices; 0: VAT is added on top (Top Tokyo Grocers rule, both channels).
CREATE OR REPLACE VIEW order_totals AS
SELECT o.order_id,
       CAST(COALESCE(SUM(i.quantity * (i.unit_price - i.unit_discount)), 0) AS DECIMAL(15,2)) AS subtotal,
       CAST(CASE WHEN o.prices_include_vat = 0
            THEN ROUND(COALESCE(SUM(i.quantity * (i.unit_price - i.unit_discount)), 0) * o.vat_rate, 2)
            ELSE ROUND(COALESCE(SUM(i.quantity * (i.unit_price - i.unit_discount)), 0) * o.vat_rate / (1 + o.vat_rate), 2)
       END AS DECIMAL(15,2)) AS vat_amount,
       CAST(COALESCE(SUM(i.quantity * (i.unit_price - i.unit_discount)), 0)
        + CASE WHEN o.prices_include_vat = 0
               THEN ROUND(COALESCE(SUM(i.quantity * (i.unit_price - i.unit_discount)), 0) * o.vat_rate, 2)
               ELSE 0 END
        + o.delivery_fee AS DECIMAL(15,2)) AS total
FROM sales_orders o
LEFT JOIN sales_order_items i ON i.order_id = o.order_id
GROUP BY o.order_id, o.channel, o.vat_rate, o.delivery_fee, o.prices_include_vat;

-- The triggers below are created AFTER the demo data is loaded (see database/triggers.sql).
