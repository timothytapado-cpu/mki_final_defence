-- MKI Dual-Channel Ordering and Distribution Platform
-- PostgreSQL schema, translated from the Commerce Modular ERDs
-- Modules: Access, Business, Catalog, Inventory, Orders, Finance, Governance

-- The seed script (reset.ts) drops and recreates the target schema, then sets search_path before running this file.

-- =====================================================================
-- ACCESS
-- =====================================================================
CREATE TABLE roles (
  role_id   bigserial PRIMARY KEY,
  code      varchar(40) NOT NULL UNIQUE,
  name      varchar(80) NOT NULL
);

CREATE TABLE permissions (
  permission_id bigserial PRIMARY KEY,
  code          varchar(100) NOT NULL UNIQUE,
  description   text NOT NULL
);

CREATE TABLE users (
  user_id       bigserial PRIMARY KEY,
  role_id       bigint NOT NULL REFERENCES roles(role_id),
  email         varchar(254) NOT NULL UNIQUE,
  password_hash text NOT NULL,
  status        varchar(24) NOT NULL DEFAULT 'active'
                CHECK (status IN ('active','pending','rejected','deactivated')),
  created_at    timestamptz NOT NULL DEFAULT now(),
  updated_at    timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE role_permissions (
  role_id       bigint NOT NULL REFERENCES roles(role_id) ON DELETE CASCADE,
  permission_id bigint NOT NULL REFERENCES permissions(permission_id) ON DELETE CASCADE,
  PRIMARY KEY (role_id, permission_id)
);

CREATE TABLE user_permissions (
  user_id       bigint NOT NULL REFERENCES users(user_id) ON DELETE CASCADE,
  permission_id bigint NOT NULL REFERENCES permissions(permission_id) ON DELETE CASCADE,
  effect        varchar(8) NOT NULL CHECK (effect IN ('allow','deny')),
  updated_at    timestamptz NOT NULL DEFAULT now(),
  PRIMARY KEY (user_id, permission_id)
);

-- =====================================================================
-- BUSINESS
-- =====================================================================
CREATE TABLE customer_profiles (
  user_id    bigint PRIMARY KEY REFERENCES users(user_id) ON DELETE CASCADE,
  full_name  varchar(160) NOT NULL,
  phone      varchar(32),
  updated_at timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE customer_addresses (
  address_id     bigserial PRIMARY KEY,
  user_id        bigint NOT NULL REFERENCES users(user_id) ON DELETE CASCADE,
  label          varchar(80),
  recipient_name varchar(160) NOT NULL,
  phone          varchar(32) NOT NULL,
  address_text   text NOT NULL,
  is_active      boolean NOT NULL DEFAULT true,
  created_at     timestamptz NOT NULL DEFAULT now(),
  updated_at     timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE business_profiles (
  business_id      bigserial PRIMARY KEY,
  user_id          bigint NOT NULL UNIQUE REFERENCES users(user_id) ON DELETE CASCADE,
  business_name    varchar(200) NOT NULL,
  contact_name     varchar(160) NOT NULL,
  phone            varchar(32) NOT NULL,
  business_address text NOT NULL,
  updated_at       timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE business_applications (
  application_id   bigserial PRIMARY KEY,
  business_id      bigint NOT NULL REFERENCES business_profiles(business_id) ON DELETE CASCADE,
  application_no   integer NOT NULL,
  business_name    varchar(200) NOT NULL,
  contact_name     varchar(160) NOT NULL,
  contact_email    varchar(254) NOT NULL,
  phone            varchar(32) NOT NULL,
  business_address text NOT NULL,
  status           varchar(20) NOT NULL DEFAULT 'pending'
                   CHECK (status IN ('pending','approved','rejected')),
  submitted_at     timestamptz NOT NULL DEFAULT now(),
  reviewed_by      bigint REFERENCES users(user_id),
  reviewed_at      timestamptz,
  review_reason    text,
  UNIQUE (business_id, application_no)
);

CREATE TABLE business_documents (
  document_id       bigserial PRIMARY KEY,
  application_id    bigint NOT NULL REFERENCES business_applications(application_id) ON DELETE CASCADE,
  document_type     varchar(50) NOT NULL,
  object_key        text NOT NULL UNIQUE,
  original_filename varchar(255) NOT NULL,
  mime_type         varchar(100) NOT NULL,
  uploaded_at       timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE business_payment_terms (
  term_id       bigserial PRIMARY KEY,
  business_id   bigint NOT NULL REFERENCES business_profiles(business_id) ON DELETE CASCADE,
  due_days      integer NOT NULL CHECK (due_days >= 0),
  status        varchar(20) NOT NULL DEFAULT 'proposed'
                CHECK (status IN ('proposed','active','rejected','superseded')),
  proposed_by   bigint NOT NULL REFERENCES users(user_id),
  proposed_at   timestamptz NOT NULL DEFAULT now(),
  reviewed_by   bigint REFERENCES users(user_id),
  reviewed_at   timestamptz,
  review_reason text,
  effective_at  timestamptz
);

-- =====================================================================
-- CATALOG
-- =====================================================================
CREATE TABLE item_categories (
  category_id bigserial PRIMARY KEY,
  name        varchar(100) NOT NULL UNIQUE,
  is_active   boolean NOT NULL DEFAULT true
);

CREATE TABLE units_of_measure (
  unit_id bigserial PRIMARY KEY,
  code    varchar(24) NOT NULL UNIQUE,
  name    varchar(80) NOT NULL
);

CREATE TABLE items (
  item_id       bigserial PRIMARY KEY,
  category_id   bigint REFERENCES item_categories(category_id),
  item_type     varchar(20) NOT NULL CHECK (item_type IN ('finished_product','raw_material')),
  name          varchar(200) NOT NULL,
  base_unit_id  bigint NOT NULL REFERENCES units_of_measure(unit_id),
  description   text,
  is_fractional boolean NOT NULL DEFAULT false,
  is_active     boolean NOT NULL DEFAULT true,
  image_url     text,
  created_at    timestamptz NOT NULL DEFAULT now(),
  updated_at    timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE item_variants (
  variant_id  bigserial PRIMARY KEY,
  item_id     bigint NOT NULL REFERENCES items(item_id) ON DELETE CASCADE,
  sku         varchar(80) NOT NULL UNIQUE,
  variant_key text NOT NULL,
  is_active   boolean NOT NULL DEFAULT true,
  created_at  timestamptz NOT NULL DEFAULT now(),
  updated_at  timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE variant_attributes (
  attribute_id bigserial PRIMARY KEY,
  name         varchar(80) NOT NULL UNIQUE,
  is_active    boolean NOT NULL DEFAULT true
);

CREATE TABLE variant_attribute_values (
  value_id     bigserial PRIMARY KEY,
  attribute_id bigint NOT NULL REFERENCES variant_attributes(attribute_id),
  value_label  varchar(120) NOT NULL,
  is_active    boolean NOT NULL DEFAULT true
);

CREATE TABLE item_variant_attribute_values (
  variant_id   bigint NOT NULL REFERENCES item_variants(variant_id) ON DELETE CASCADE,
  attribute_id bigint NOT NULL REFERENCES variant_attributes(attribute_id),
  value_id     bigint NOT NULL REFERENCES variant_attribute_values(value_id),
  PRIMARY KEY (variant_id, attribute_id)
);

CREATE TABLE item_selling_units (
  selling_unit_id bigserial PRIMARY KEY,
  variant_id      bigint NOT NULL REFERENCES item_variants(variant_id) ON DELETE CASCADE,
  unit_id         bigint NOT NULL REFERENCES units_of_measure(unit_id),
  base_quantity   numeric(18,6) NOT NULL CHECK (base_quantity > 0),
  allows_fraction boolean NOT NULL DEFAULT false,
  is_active       boolean NOT NULL DEFAULT true
);

-- One offer per channel. B2B and B2C never share pricing.
CREATE TABLE catalog_offers (
  offer_id        bigserial PRIMARY KEY,
  selling_unit_id bigint NOT NULL REFERENCES item_selling_units(selling_unit_id) ON DELETE CASCADE,
  channel         varchar(3) NOT NULL CHECK (channel IN ('B2B','B2C')),
  unit_price      numeric(15,2) NOT NULL CHECK (unit_price >= 0),
  unit_discount   numeric(15,2) NOT NULL DEFAULT 0 CHECK (unit_discount >= 0),
  min_order_qty   numeric(18,6) NOT NULL DEFAULT 1,
  is_active       boolean NOT NULL DEFAULT true,
  updated_by      bigint REFERENCES users(user_id),
  updated_at      timestamptz NOT NULL DEFAULT now(),
  UNIQUE (selling_unit_id, channel)
);

-- =====================================================================
-- INVENTORY (finished products and raw materials kept separate)
-- =====================================================================
CREATE TABLE finished_product_inventory (
  variant_id          bigint PRIMARY KEY REFERENCES item_variants(variant_id) ON DELETE CASCADE,
  stock_quantity      numeric(18,6) NOT NULL DEFAULT 0 CHECK (stock_quantity >= 0),
  low_stock_threshold numeric(18,6) NOT NULL DEFAULT 0,
  updated_at          timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE raw_material_inventory (
  variant_id          bigint PRIMARY KEY REFERENCES item_variants(variant_id) ON DELETE CASCADE,
  stock_quantity      numeric(18,6) NOT NULL DEFAULT 0 CHECK (stock_quantity >= 0),
  low_stock_threshold numeric(18,6) NOT NULL DEFAULT 0,
  updated_at          timestamptz NOT NULL DEFAULT now()
);

-- =====================================================================
-- ORDERS
-- =====================================================================
CREATE TABLE carts (
  cart_id    bigserial PRIMARY KEY,
  user_id    bigint NOT NULL UNIQUE REFERENCES users(user_id) ON DELETE CASCADE,
  created_at timestamptz NOT NULL DEFAULT now(),
  updated_at timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE cart_items (
  cart_item_id bigserial PRIMARY KEY,
  cart_id      bigint NOT NULL REFERENCES carts(cart_id) ON DELETE CASCADE,
  offer_id     bigint NOT NULL REFERENCES catalog_offers(offer_id),
  quantity     numeric(18,6) NOT NULL CHECK (quantity > 0),
  updated_at   timestamptz NOT NULL DEFAULT now(),
  UNIQUE (cart_id, offer_id)
);

CREATE TABLE sales_orders (
  order_id            bigserial PRIMARY KEY,
  order_number        varchar(40) NOT NULL UNIQUE,
  user_id             bigint NOT NULL REFERENCES users(user_id),
  channel             varchar(3) NOT NULL CHECK (channel IN ('B2B','B2C')),
  term_id             bigint REFERENCES business_payment_terms(term_id),
  payment_policy      varchar(24) NOT NULL CHECK (payment_policy IN ('prepaid','cod','post_delivery')),
  status              varchar(30) NOT NULL DEFAULT 'pending',
  billing_name        varchar(200) NOT NULL,
  billing_address     text,
  delivery_fee        numeric(15,2) NOT NULL DEFAULT 0,
  vat_rate            numeric(6,4) NOT NULL DEFAULT 0,   -- snapshot; B2B adds VAT, B2C prices are VAT-inclusive
  submitted_at        timestamptz NOT NULL DEFAULT now(),
  confirmed_at        timestamptz,
  payment_deadline_at timestamptz,
  credit_due_on       date,
  updated_at          timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX ON sales_orders (channel, status);
CREATE INDEX ON sales_orders (user_id);

CREATE TABLE sales_order_items (
  order_item_id          bigserial PRIMARY KEY,
  order_id               bigint NOT NULL REFERENCES sales_orders(order_id) ON DELETE CASCADE,
  offer_id               bigint NOT NULL REFERENCES catalog_offers(offer_id),
  sku_snapshot           varchar(80) NOT NULL,
  item_name_snapshot     varchar(200) NOT NULL,
  variant_snapshot       text,
  unit_snapshot          varchar(80) NOT NULL,
  quantity               numeric(18,6) NOT NULL CHECK (quantity > 0),
  base_quantity_per_unit numeric(18,6) NOT NULL,
  unit_price             numeric(15,2) NOT NULL,
  unit_discount          numeric(15,2) NOT NULL DEFAULT 0
);

CREATE TABLE stock_movements (
  movement_id    bigserial PRIMARY KEY,
  variant_id     bigint NOT NULL REFERENCES item_variants(variant_id),
  order_item_id  bigint REFERENCES sales_order_items(order_item_id),
  movement_type  varchar(30) NOT NULL
                 CHECK (movement_type IN ('order_deduction','cancellation_restore','failed_delivery_restore','manual_adjustment','receiving')),
  quantity_delta numeric(18,6) NOT NULL,
  reason         text NOT NULL,
  performed_by   bigint REFERENCES users(user_id),
  created_at     timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE order_status_history (
  history_id  bigserial PRIMARY KEY,
  order_id    bigint NOT NULL REFERENCES sales_orders(order_id) ON DELETE CASCADE,
  from_status varchar(30),
  to_status   varchar(30) NOT NULL,
  reason      text,
  changed_by  bigint REFERENCES users(user_id),
  created_at  timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE cancellation_requests (
  cancellation_id bigserial PRIMARY KEY,
  order_id        bigint NOT NULL REFERENCES sales_orders(order_id) ON DELETE CASCADE,
  requested_by    bigint NOT NULL REFERENCES users(user_id),
  request_type    varchar(24) NOT NULL DEFAULT 'full' CHECK (request_type IN ('full','partial')),
  reason          text NOT NULL,
  status          varchar(20) NOT NULL DEFAULT 'pending'
                  CHECK (status IN ('pending','approved','rejected')),
  requested_at    timestamptz NOT NULL DEFAULT now(),
  reviewed_by     bigint REFERENCES users(user_id),
  reviewed_at     timestamptz,
  review_reason   text
);

CREATE TABLE order_fulfillments (
  fulfillment_id    bigserial PRIMARY KEY,
  order_id          bigint NOT NULL UNIQUE REFERENCES sales_orders(order_id) ON DELETE CASCADE,
  method            varchar(12) NOT NULL CHECK (method IN ('delivery','pickup')),
  source_address_id bigint REFERENCES customer_addresses(address_id),
  recipient_name    varchar(160),
  recipient_phone   varchar(32),
  delivery_address  text,
  scheduled_at      timestamptz,
  status            varchar(24) NOT NULL DEFAULT 'pending',
  fulfilled_at      timestamptz,
  updated_at        timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE fulfillment_attempts (
  attempt_id        bigserial PRIMARY KEY,
  fulfillment_id    bigint NOT NULL REFERENCES order_fulfillments(fulfillment_id) ON DELETE CASCADE,
  attempt_no        integer NOT NULL,
  scheduled_at      timestamptz,
  started_at        timestamptz,
  ended_at          timestamptz,
  outcome           varchar(20) NOT NULL DEFAULT 'scheduled'
                    CHECK (outcome IN ('scheduled','in_transit','delivered','failed')),
  failure_reason    text,
  stock_returned_at timestamptz,
  recorded_by       bigint REFERENCES users(user_id),
  UNIQUE (fulfillment_id, attempt_no)
);

-- =====================================================================
-- FINANCE
-- =====================================================================
CREATE TABLE payment_methods (
  method_id bigserial PRIMARY KEY,
  code      varchar(24) NOT NULL UNIQUE,
  name      varchar(80) NOT NULL,
  channel   varchar(4) NOT NULL DEFAULT 'BOTH' CHECK (channel IN ('B2B','B2C','BOTH')),
  is_active boolean NOT NULL DEFAULT true
);

CREATE TABLE payments (
  payment_id              bigserial PRIMARY KEY,
  order_id                bigint NOT NULL REFERENCES sales_orders(order_id) ON DELETE CASCADE,
  method_id               bigint NOT NULL REFERENCES payment_methods(method_id),
  payment_number          varchar(40) NOT NULL UNIQUE,
  amount                  numeric(15,2) NOT NULL CHECK (amount >= 0),
  external_reference      varchar(200),
  proof_object_key        text,          -- uploaded screenshot of the e-wallet / bank transfer (optional)
  status                  varchar(24) NOT NULL DEFAULT 'pending'
                          CHECK (status IN ('awaiting','pending','verified','rejected','voided')),
  processed_externally_at timestamptz,
  recorded_by             bigint REFERENCES users(user_id),
  confirmed_by            bigint REFERENCES users(user_id),
  received_at             timestamptz,
  confirmed_at            timestamptz,
  created_at              timestamptz NOT NULL DEFAULT now(),
  updated_at              timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE payment_status_history (
  history_id       bigserial PRIMARY KEY,
  payment_id       bigint NOT NULL REFERENCES payments(payment_id) ON DELETE CASCADE,
  from_status      varchar(24),
  to_status        varchar(24) NOT NULL,
  reason           text,
  changed_by       bigint REFERENCES users(user_id),
  gateway_event_id bigint,
  created_at       timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE receipts (
  receipt_id     bigserial PRIMARY KEY,
  payment_id     bigint NOT NULL UNIQUE REFERENCES payments(payment_id),
  receipt_number varchar(40) NOT NULL UNIQUE,
  issued_at      timestamptz NOT NULL DEFAULT now(),
  status         varchar(12) NOT NULL DEFAULT 'issued' CHECK (status IN ('issued','voided')),
  voided_at      timestamptz,
  void_reason    text
);

CREATE TABLE invoices (
  invoice_id     bigserial PRIMARY KEY,
  order_id       bigint NOT NULL UNIQUE REFERENCES sales_orders(order_id),
  invoice_number varchar(40) NOT NULL UNIQUE,
  issued_at      timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE refunds (
  refund_id       bigserial PRIMARY KEY,
  payment_id      bigint NOT NULL REFERENCES payments(payment_id),
  cancellation_id bigint REFERENCES cancellation_requests(cancellation_id),
  amount          numeric(15,2) NOT NULL CHECK (amount >= 0),
  status          varchar(20) NOT NULL DEFAULT 'pending',
  reason          text NOT NULL,
  recorded_by     bigint REFERENCES users(user_id),
  created_at      timestamptz NOT NULL DEFAULT now(),
  updated_at      timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE gateway_transactions (
  gateway_transaction_id bigserial PRIMARY KEY,
  payment_id             bigint NOT NULL UNIQUE REFERENCES payments(payment_id),
  provider               varchar(60) NOT NULL,
  external_reference     varchar(200),
  idempotency_key        varchar(120) NOT NULL UNIQUE,
  provider_status        varchar(50) NOT NULL,
  created_at             timestamptz NOT NULL DEFAULT now(),
  updated_at             timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE gateway_events (
  gateway_event_id       bigserial PRIMARY KEY,
  gateway_transaction_id bigint REFERENCES gateway_transactions(gateway_transaction_id),
  provider               varchar(60) NOT NULL,
  external_event_id      varchar(200) NOT NULL,
  event_type             varchar(80) NOT NULL,
  processing_status      varchar(20) NOT NULL,
  received_at            timestamptz NOT NULL DEFAULT now(),
  processed_at           timestamptz,
  error_note             text,
  UNIQUE (provider, external_event_id)
);

ALTER TABLE payment_status_history
  ADD CONSTRAINT payment_status_history_gateway_event_fk
  FOREIGN KEY (gateway_event_id) REFERENCES gateway_events(gateway_event_id);

-- =====================================================================
-- GOVERNANCE
-- =====================================================================
CREATE TABLE audit_logs (
  audit_id       bigserial PRIMARY KEY,
  actor_user_id  bigint REFERENCES users(user_id),
  acting_role_id bigint REFERENCES roles(role_id),
  actor_type     varchar(16) NOT NULL CHECK (actor_type IN ('user','system')),
  action         varchar(80) NOT NULL,
  entity_name    varchar(100),
  entity_key     text,
  outcome        varchar(16) NOT NULL CHECK (outcome IN ('success','denied','failure')),
  changes        jsonb,
  request_id     varchar(100),
  ip_address     inet,
  created_at     timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX ON audit_logs (created_at DESC);

-- Audit logs are append-only: nobody (including Super Admin) can edit or delete them.
CREATE FUNCTION forbid_audit_change() RETURNS trigger AS $$
BEGIN
  RAISE EXCEPTION 'audit_logs is append-only';
END;
$$ LANGUAGE plpgsql;
CREATE TRIGGER audit_logs_immutable BEFORE UPDATE OR DELETE ON audit_logs
  FOR EACH ROW EXECUTE FUNCTION forbid_audit_change();

CREATE TABLE system_settings (
  setting_key   varchar(100) PRIMARY KEY,
  setting_value jsonb NOT NULL,
  updated_by    bigint REFERENCES users(user_id),
  updated_at    timestamptz NOT NULL DEFAULT now()
);

-- In-app notifications (B2C/B2B "Notifications" screens)
CREATE TABLE notifications (
  notification_id bigserial PRIMARY KEY,
  user_id         bigint NOT NULL REFERENCES users(user_id) ON DELETE CASCADE,
  title           varchar(160) NOT NULL,
  body            text NOT NULL,
  link            text,
  is_read         boolean NOT NULL DEFAULT false,
  created_at      timestamptz NOT NULL DEFAULT now()
);

-- Order totals (B2C prices are VAT-inclusive; B2B adds VAT on top of the subtotal)
CREATE VIEW order_totals AS
SELECT o.order_id,
       COALESCE(SUM(i.quantity * (i.unit_price - i.unit_discount)), 0)::numeric(15,2) AS subtotal,
       CASE WHEN o.channel = 'B2B'
            THEN ROUND(COALESCE(SUM(i.quantity * (i.unit_price - i.unit_discount)), 0) * o.vat_rate, 2)
            ELSE ROUND(COALESCE(SUM(i.quantity * (i.unit_price - i.unit_discount)), 0) * o.vat_rate / (1 + o.vat_rate), 2)
       END::numeric(15,2) AS vat_amount,
       (COALESCE(SUM(i.quantity * (i.unit_price - i.unit_discount)), 0)
        + CASE WHEN o.channel = 'B2B'
               THEN ROUND(COALESCE(SUM(i.quantity * (i.unit_price - i.unit_discount)), 0) * o.vat_rate, 2)
               ELSE 0 END
        + o.delivery_fee)::numeric(15,2) AS total
FROM sales_orders o
LEFT JOIN sales_order_items i ON i.order_id = o.order_id
GROUP BY o.order_id;

-- Inventory separation: a variant lives in exactly one ledger, and only in the ledger that matches its item type.
CREATE FUNCTION enforce_inventory_ledger() RETURNS trigger AS $$
DECLARE t text;
BEGIN
  SELECT i.item_type INTO t FROM item_variants v JOIN items i ON i.item_id = v.item_id WHERE v.variant_id = NEW.variant_id;
  IF TG_TABLE_NAME = 'finished_product_inventory' AND t <> 'finished_product' THEN
    RAISE EXCEPTION 'Variant % is a %, not a finished product', NEW.variant_id, t;
  ELSIF TG_TABLE_NAME = 'raw_material_inventory' AND t <> 'raw_material' THEN
    RAISE EXCEPTION 'Variant % is a %, not a raw material', NEW.variant_id, t;
  END IF;
  RETURN NEW;
END $$ LANGUAGE plpgsql;
CREATE TRIGGER finished_inventory_ledger BEFORE INSERT OR UPDATE OF variant_id ON finished_product_inventory
  FOR EACH ROW EXECUTE FUNCTION enforce_inventory_ledger();
CREATE TRIGGER raw_inventory_ledger BEFORE INSERT OR UPDATE OF variant_id ON raw_material_inventory
  FOR EACH ROW EXECUTE FUNCTION enforce_inventory_ledger();
