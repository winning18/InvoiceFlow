-- ============================================================
--  InvoiceFlow — Production Database Schema
--  Version    : 1.0.0
--  Charset    : utf8mb4 / utf8mb4_unicode_ci
--  Engine     : InnoDB
--
--  HOW TO IMPORT:
--  1. Open phpMyAdmin
--  2. Click "New" → create database "invoiceflow_db"
--  3. Select invoiceflow_db → Import tab
--  4. Choose this file → click Go
-- ============================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';
SET time_zone = '+00:00';

-- ============================================================
--  DROP TABLES (clean reinstall safe)
-- ============================================================
DROP TABLE IF EXISTS email_logs;
DROP TABLE IF EXISTS online_payments;
DROP TABLE IF EXISTS payments;
DROP TABLE IF EXISTS invoice_items;
DROP TABLE IF EXISTS invoices;
DROP TABLE IF EXISTS products;
DROP TABLE IF EXISTS customers;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS settings;
DROP TABLE IF EXISTS accounts;
DROP TABLE IF EXISTS guest_invoice_items;
DROP TABLE IF EXISTS guest_invoices;
DROP TABLE IF EXISTS guest_customers;
DROP TABLE IF EXISTS guest_products;
DROP TABLE IF EXISTS guest_sessions;

-- ============================================================
--  TABLE: accounts
--  One row per subscribed business (tenant). All of a business's
--  users/customers/products/invoices/payments/settings hang off
--  its account_id — this is what makes the app multi-tenant.
-- ============================================================
CREATE TABLE accounts (
    id                       INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    business_name            VARCHAR(150)  NOT NULL,
    country_code             CHAR(2)           NULL DEFAULT NULL COMMENT 'ISO 3166-1 alpha-2, set at signup — feeds getCurrencyFromCountryCode()',
    plan_slug                VARCHAR(50)       NULL DEFAULT NULL COMMENT 'e.g. single_6m, business_1y — null for legacy/manual accounts',
    subscription_status      ENUM(
                                 'active',
                                 'trialing',
                                 'past_due',
                                 'cancelled',
                                 'expired'
                             )             NOT NULL DEFAULT 'active',
    subscription_expires_at  DATE              NULL DEFAULT NULL,
    plan_started_at          DATETIME          NULL DEFAULT NULL COMMENT 'when plan_slug last changed (signup or upgrade) — invoice-limit counting starts here, see getInvoiceCountForCurrentTerm()',
    reminder_7d_sent         TINYINT(1)    NOT NULL DEFAULT 0 COMMENT 'expiry reminder cron dedup flags',
    reminder_3d_sent         TINYINT(1)    NOT NULL DEFAULT 0,
    reminder_1d_sent         TINYINT(1)    NOT NULL DEFAULT 0,
    created_at               TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at               TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP
                                                     ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id)

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci
  COMMENT='Subscriber businesses (tenants)';


-- ============================================================
--  TABLE: users
--  Stores admin and staff accounts
-- ============================================================
CREATE TABLE users (
    id           INT UNSIGNED     NOT NULL AUTO_INCREMENT,
    account_id   INT UNSIGNED     NOT NULL DEFAULT 1      COMMENT 'tenant this user belongs to',
    name         VARCHAR(100)     NOT NULL,
    email        VARCHAR(150)     NOT NULL,
    password     VARCHAR(255)     NOT NULL               COMMENT 'bcrypt hashed password',
    role         ENUM(
                     'admin',
                     'staff'
                 )                NOT NULL DEFAULT 'staff',
    avatar       VARCHAR(255)         NULL DEFAULT NULL  COMMENT 'relative path to uploaded avatar',
    must_change_password TINYINT(1) NOT NULL DEFAULT 0   COMMENT 'forces password reset on next login',
    newsletter_opt_in TINYINT(1)  NOT NULL DEFAULT 0     COMMENT 'opted into marketing newsletter at signup',
    theme_preference ENUM(
                         'light',
                         'dark',
                         'system'
                     )                NOT NULL DEFAULT 'system' COMMENT 'UI theme; mirrored into the if_theme cookie for server-side render',
    is_active    TINYINT(1)       NOT NULL DEFAULT 1,
    last_login   TIMESTAMP            NULL DEFAULT NULL,
    created_at   TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP
                                              ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY  (id),
    UNIQUE  KEY  uq_users_email   (email),
    KEY          idx_users_role   (role),
    KEY          idx_users_active (is_active),
    KEY          idx_users_account (account_id),

    CONSTRAINT fk_users_account
        FOREIGN KEY (account_id) REFERENCES accounts (id)
        ON DELETE CASCADE
        ON UPDATE CASCADE

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci
  COMMENT='System users — admins and staff members';


-- ============================================================
--  TABLE: customers
--  Business clients that receive invoices
-- ============================================================
CREATE TABLE customers (
    id           INT UNSIGNED     NOT NULL AUTO_INCREMENT,
    account_id   INT UNSIGNED     NOT NULL DEFAULT 1      COMMENT 'tenant this customer belongs to',
    name         VARCHAR(150)     NOT NULL,
    email        VARCHAR(150)     NOT NULL,
    phone        VARCHAR(30)          NULL DEFAULT NULL,
    company      VARCHAR(150)         NULL DEFAULT NULL,
    address      TEXT                 NULL DEFAULT NULL,
    city         VARCHAR(100)         NULL DEFAULT NULL,
    state        VARCHAR(100)         NULL DEFAULT NULL,
    zip          VARCHAR(20)          NULL DEFAULT NULL,
    country      VARCHAR(100)     NOT NULL DEFAULT 'United States',
    notes        TEXT                 NULL DEFAULT NULL  COMMENT 'internal notes about customer',
    is_active    TINYINT(1)       NOT NULL DEFAULT 1,
    created_at   TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP
                                              ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY  (id),
    UNIQUE  KEY  uq_customers_account_email (account_id, email),
    KEY          idx_customers_name   (name),
    KEY          idx_customers_active (is_active),
    KEY          idx_customers_city   (city),
    KEY          idx_customers_account (account_id),

    CONSTRAINT fk_customers_account
        FOREIGN KEY (account_id) REFERENCES accounts (id)
        ON DELETE CASCADE
        ON UPDATE CASCADE

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci
  COMMENT='Clients who receive invoices';


-- ============================================================
--  TABLE: products
--  Catalogue of billable services or physical products
-- ============================================================
CREATE TABLE products (
    id           INT UNSIGNED     NOT NULL AUTO_INCREMENT,
    account_id   INT UNSIGNED     NOT NULL DEFAULT 1      COMMENT 'tenant this product belongs to',
    name         VARCHAR(150)     NOT NULL,
    category     VARCHAR(100)         NULL DEFAULT NULL,
    description  TEXT                 NULL DEFAULT NULL,
    price        DECIMAL(10,2)    NOT NULL DEFAULT 0.00,
    currency     CHAR(3)          NOT NULL DEFAULT 'USD'
                                              COMMENT 'ISO 4217 code the price is quoted in',
    stock_quantity INT UNSIGNED   NOT NULL DEFAULT 0,
    product_image VARCHAR(255)        NULL DEFAULT NULL  COMMENT 'relative path under uploads/products/',
    unit         VARCHAR(50)      NOT NULL DEFAULT 'pcs'
                                              COMMENT 'e.g. pcs, hr, month, project',
    tax_rate     DECIMAL(5,2)     NOT NULL DEFAULT 10.00
                                              COMMENT 'product-level tax override (%)',
    is_active    TINYINT(1)       NOT NULL DEFAULT 1,
    created_at   TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP
                                              ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY  (id),
    KEY          idx_products_name   (name),
    KEY          idx_products_active (is_active),
    KEY          idx_products_price  (price),
    KEY          idx_products_account (account_id),

    CONSTRAINT fk_products_account
        FOREIGN KEY (account_id) REFERENCES accounts (id)
        ON DELETE CASCADE
        ON UPDATE CASCADE

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci
  COMMENT='Billable products and services catalogue';


-- ============================================================
--  TABLE: invoices
--  Master invoice records
-- ============================================================
CREATE TABLE invoices (
    id              INT UNSIGNED    NOT NULL AUTO_INCREMENT,
    account_id      INT UNSIGNED    NOT NULL DEFAULT 1        COMMENT 'tenant this invoice belongs to',
    invoice_number  VARCHAR(50)     NOT NULL                   COMMENT 'e.g. INV-202506-0001',
    customer_id     INT UNSIGNED    NOT NULL,
    user_id         INT UNSIGNED    NOT NULL                   COMMENT 'staff member who created it',
    issue_date      DATE            NOT NULL,
    due_date        DATE            NOT NULL,
    subtotal        DECIMAL(10,2)   NOT NULL DEFAULT 0.00,
    tax_rate        DECIMAL(5,2)    NOT NULL DEFAULT 10.00     COMMENT 'invoice-level tax rate (%)',
    tax_amount      DECIMAL(10,2)   NOT NULL DEFAULT 0.00,
    discount        DECIMAL(10,2)   NOT NULL DEFAULT 0.00      COMMENT 'flat discount amount',
    total           DECIMAL(10,2)   NOT NULL DEFAULT 0.00,
    amount_paid     DECIMAL(10,2)   NOT NULL DEFAULT 0.00      COMMENT 'running total of payments received',
    balance_due     DECIMAL(10,2)   NOT NULL DEFAULT 0.00      COMMENT 'total - amount_paid',
    status          ENUM(
                        'draft',
                        'sent',
                        'paid',
                        'partial',
                        'overdue',
                        'cancelled',
                        'voided'
                    )               NOT NULL DEFAULT 'draft',
    void_reason     VARCHAR(255)        NULL DEFAULT NULL      COMMENT 'reason entered when status set to voided',
    discount_amount DECIMAL(10,2)   NOT NULL DEFAULT 0.00      COMMENT 'invoice-level discount used by create/edit forms',
    terms           TEXT                NULL DEFAULT NULL      COMMENT 'payment terms shown on invoice',
    currency        VARCHAR(3)      NOT NULL DEFAULT 'USD',
    notes           TEXT                NULL DEFAULT NULL      COMMENT 'visible on invoice',
    internal_notes  TEXT                NULL DEFAULT NULL      COMMENT 'staff only, not on invoice',
    payment_token             VARCHAR(64) NULL DEFAULT NULL    COMMENT 'public token for the pay/ self-service payment link',
    payment_token_created_at  TIMESTAMP   NULL DEFAULT NULL,
    sent_at         TIMESTAMP           NULL DEFAULT NULL      COMMENT 'when invoice was emailed',
    paid_at         TIMESTAMP           NULL DEFAULT NULL      COMMENT 'when fully paid',
    created_at      TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP
                                                ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY  (id),
    UNIQUE  KEY  uq_invoice_account_number  (account_id, invoice_number),
    UNIQUE  KEY  uq_invoice_payment_token   (payment_token),
    KEY          idx_invoices_customer       (customer_id),
    KEY          idx_invoices_user           (user_id),
    KEY          idx_invoices_status         (status),
    KEY          idx_invoices_issue_date     (issue_date),
    KEY          idx_invoices_due_date       (due_date),
    KEY          idx_invoices_total          (total),
    KEY          idx_invoices_status_due     (status, due_date),
    KEY          idx_invoices_account        (account_id),

    CONSTRAINT fk_invoices_customer
        FOREIGN KEY (customer_id) REFERENCES customers (id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    CONSTRAINT fk_invoices_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    CONSTRAINT fk_invoices_account
        FOREIGN KEY (account_id) REFERENCES accounts (id)
        ON DELETE CASCADE
        ON UPDATE CASCADE

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci
  COMMENT='Master invoice records';


-- ============================================================
--  TABLE: invoice_items
--  Line items belonging to an invoice
-- ============================================================
CREATE TABLE invoice_items (
    id           INT UNSIGNED    NOT NULL AUTO_INCREMENT,
    invoice_id   INT UNSIGNED    NOT NULL,
    product_id   INT UNSIGNED        NULL DEFAULT NULL   COMMENT 'NULL = custom line item',
    description  VARCHAR(255)    NOT NULL,
    quantity     DECIMAL(10,2)   NOT NULL DEFAULT 1.00,
    unit_price   DECIMAL(10,2)   NOT NULL DEFAULT 0.00,
    discount     DECIMAL(10,2)   NOT NULL DEFAULT 0.00   COMMENT 'line-level flat discount',
    total        DECIMAL(10,2)   NOT NULL DEFAULT 0.00   COMMENT '(qty * unit_price) - discount',
    sort_order   TINYINT UNSIGNED NOT NULL DEFAULT 0     COMMENT 'display ordering',
    created_at   TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY  (id),
    KEY          idx_items_invoice   (invoice_id),
    KEY          idx_items_product   (product_id),
    KEY          idx_items_order     (invoice_id, sort_order),

    CONSTRAINT fk_items_invoice
        FOREIGN KEY (invoice_id) REFERENCES invoices (id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,

    CONSTRAINT fk_items_product
        FOREIGN KEY (product_id) REFERENCES products (id)
        ON DELETE SET NULL
        ON UPDATE CASCADE

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci
  COMMENT='Individual line items for each invoice';


-- ============================================================
--  TABLE: payments
--  Records every payment received against an invoice
-- ============================================================
CREATE TABLE payments (
    id              INT UNSIGNED    NOT NULL AUTO_INCREMENT,
    account_id      INT UNSIGNED    NOT NULL DEFAULT 1        COMMENT 'tenant this payment belongs to',
    invoice_id      INT UNSIGNED    NOT NULL,
    amount          DECIMAL(10,2)   NOT NULL DEFAULT 0.00,
    payment_date    DATE            NOT NULL,
    method          ENUM(
                        'cash',
                        'bank_transfer',
                        'credit_card',
                        'paypal',
                        'cheque',
                        'crypto',
                        'other'
                    )               NOT NULL DEFAULT 'bank_transfer',
    reference       VARCHAR(100)        NULL DEFAULT NULL  COMMENT 'transaction ID or cheque number',
    notes           TEXT                NULL DEFAULT NULL,
    recorded_by     INT UNSIGNED    NOT NULL               COMMENT 'user who recorded the payment',
    created_at      TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP
                                                ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY  (id),
    KEY          idx_payments_invoice (invoice_id),
    KEY          idx_payments_date    (payment_date),
    KEY          idx_payments_method  (method),
    KEY          idx_payments_user    (recorded_by),
    KEY          idx_payments_account (account_id),

    CONSTRAINT fk_payments_invoice
        FOREIGN KEY (invoice_id) REFERENCES invoices (id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    CONSTRAINT fk_payments_user
        FOREIGN KEY (recorded_by) REFERENCES users (id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    CONSTRAINT fk_payments_account
        FOREIGN KEY (account_id) REFERENCES accounts (id)
        ON DELETE CASCADE
        ON UPDATE CASCADE

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci
  COMMENT='Payment records linked to invoices';


-- ============================================================
--  TABLE: email_logs
--  Tracks every invoice email sent through the system
-- ============================================================
CREATE TABLE email_logs (
    id              INT UNSIGNED    NOT NULL AUTO_INCREMENT,
    invoice_id      INT UNSIGNED        NULL DEFAULT NULL  COMMENT 'null for emails not tied to an invoice, e.g. new-user welcome emails',
    user_id         INT UNSIGNED    NOT NULL DEFAULT 0     COMMENT 'redundant alias of sent_by, written by cron/send_email',
    sent_by         INT                 NULL DEFAULT NULL  COMMENT 'user who triggered the send',
    recipient_email VARCHAR(150)    NOT NULL,
    recipient_name  VARCHAR(150)        NULL DEFAULT NULL,
    subject         VARCHAR(255)    NOT NULL,
    body            TEXT                NULL DEFAULT NULL  COMMENT 'email body snapshot',
    status          ENUM(
                        'sent',
                        'failed',
                        'bounced',
                        'opened'
                    )               NOT NULL DEFAULT 'sent',
    mailer_response TEXT                NULL DEFAULT NULL  COMMENT 'raw SMTP / API response',
    opened_at       TIMESTAMP           NULL DEFAULT NULL,
    sent_at         TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_at      TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY  (id),
    KEY          idx_email_invoice   (invoice_id),
    KEY          idx_email_sent_by   (sent_by),
    KEY          idx_email_status    (status),
    KEY          idx_email_recipient (recipient_email),
    KEY          idx_email_sent_at   (sent_at),

    CONSTRAINT fk_email_invoice
        FOREIGN KEY (invoice_id) REFERENCES invoices (id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,

    CONSTRAINT fk_email_sent_by
        FOREIGN KEY (sent_by) REFERENCES users (id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci
  COMMENT='Audit log of all invoice emails sent';


-- ============================================================
--  TABLE: online_payments
--  Records every Paystack (or other gateway) transaction
--  attempted against an invoice's public payment link
-- ============================================================
CREATE TABLE online_payments (
    id           INT UNSIGNED    NOT NULL AUTO_INCREMENT,
    invoice_id   INT UNSIGNED    NOT NULL,
    gateway      VARCHAR(50)     NOT NULL DEFAULT 'paystack',
    reference    VARCHAR(100)    NOT NULL                  COMMENT 'gateway transaction reference',
    amount       DECIMAL(10,2)   NOT NULL DEFAULT 0.00,
    currency     VARCHAR(3)      NOT NULL DEFAULT 'USD',
    type         ENUM(
                     'full',
                     'partial'
                 )               NOT NULL DEFAULT 'full',
    status       ENUM(
                     'pending',
                     'success',
                     'failed',
                     'refunded'
                 )               NOT NULL DEFAULT 'pending',
    channel      VARCHAR(50)         NULL DEFAULT NULL     COMMENT 'card, mobile_money, bank, ussd, etc.',
    payer_email  VARCHAR(150)        NULL DEFAULT NULL,
    payer_name   VARCHAR(150)        NULL DEFAULT NULL,
    paid_at      TIMESTAMP           NULL DEFAULT NULL,
    meta         LONGTEXT            NULL DEFAULT NULL     COMMENT 'raw gateway payload (JSON)',
    created_at   TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP
                                             ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY  (id),
    UNIQUE  KEY  uq_online_payments_reference (reference),
    KEY          idx_online_payments_invoice   (invoice_id),
    KEY          idx_online_payments_status    (status),

    CONSTRAINT fk_online_payments_invoice
        FOREIGN KEY (invoice_id) REFERENCES invoices (id)
        ON DELETE CASCADE
        ON UPDATE CASCADE

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci
  COMMENT='Online (Paystack) payment transactions against invoices';


-- ============================================================
--  TABLE: settings
--  Key-value store for business/app settings
--  (see config/settings_helper.php — getSetting()/getAllSettings())
-- ============================================================
CREATE TABLE settings (
    id         INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    account_id INT UNSIGNED  NOT NULL DEFAULT 1            COMMENT 'tenant these settings belong to',
    `key`      VARCHAR(100)  NOT NULL,
    `value`    TEXT              NULL DEFAULT NULL,
    created_at TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP
                                          ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY  uq_settings_account_key (account_id, `key`),
    KEY         idx_settings_account (account_id),

    CONSTRAINT fk_settings_account
        FOREIGN KEY (account_id) REFERENCES accounts (id)
        ON DELETE CASCADE
        ON UPDATE CASCADE

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci
  COMMENT='Key-value business/application settings, per tenant';


-- ============================================================
--  TABLE: exchange_rates
--  Cached FX rates, refreshed by cron/cron_fx_rates.php (see config/fx.php).
--  rate = units of `currency` per 1 unit of config/fx.php's base_currency (USD).
--  Not tenant-scoped — rates are global, not per-account.
-- ============================================================
CREATE TABLE exchange_rates (
    currency   CHAR(3)        NOT NULL,
    rate       DECIMAL(18,6)  NOT NULL,
    updated_at TIMESTAMP      NOT NULL DEFAULT CURRENT_TIMESTAMP
                                            ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (currency)

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci
  COMMENT='Cached FX rates against config/fx.php base_currency';


-- ============================================================
--  TABLE: guest_sessions
--  Ephemeral session for unauthenticated ("limited") users who
--  have not subscribed. Rows + all children are purged 1 hour
--  after creation by cron/cron_guest_cleanup.php.
-- ============================================================
CREATE TABLE guest_sessions (
    id               INT UNSIGNED    NOT NULL AUTO_INCREMENT,
    token            CHAR(64)        NOT NULL               COMMENT 'random token stored in the guest cookie',
    business_name    VARCHAR(150)        NULL DEFAULT NULL,
    business_email   VARCHAR(150)        NULL DEFAULT NULL,
    business_phone   VARCHAR(30)         NULL DEFAULT NULL,
    business_address TEXT                NULL DEFAULT NULL,
    business_state   VARCHAR(100)        NULL DEFAULT NULL,
    business_zip     VARCHAR(20)         NULL DEFAULT NULL,
    business_country VARCHAR(100)        NULL DEFAULT NULL,
    business_logo    VARCHAR(255)        NULL DEFAULT NULL  COMMENT 'relative path under uploads/guest_logos/, deleted with the session',
    ip_address       VARCHAR(45)         NULL DEFAULT NULL,
    created_at       TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at       TIMESTAMP           NULL DEFAULT NULL COMMENT 'NULL until the first invoice is saved — the 1-hour clock starts there, not at session creation',

    PRIMARY KEY (id),
    UNIQUE KEY uq_guest_sessions_token   (token),
    KEY        idx_guest_sessions_expires (expires_at)

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci
  COMMENT='Ephemeral guest (no-login, no-subscription) sessions';


-- ============================================================
--  TABLE: guest_customers
-- ============================================================
CREATE TABLE guest_customers (
    id               INT UNSIGNED    NOT NULL AUTO_INCREMENT,
    guest_session_id INT UNSIGNED    NOT NULL,
    name             VARCHAR(150)    NOT NULL,
    email            VARCHAR(150)        NULL DEFAULT NULL,
    phone            VARCHAR(30)         NULL DEFAULT NULL,
    address          TEXT                NULL DEFAULT NULL,
    state            VARCHAR(100)        NULL DEFAULT NULL,
    zip              VARCHAR(20)         NULL DEFAULT NULL,
    country          VARCHAR(100)        NULL DEFAULT NULL,
    created_at       TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    KEY idx_guest_customers_session (guest_session_id),

    CONSTRAINT fk_guest_customers_session
        FOREIGN KEY (guest_session_id) REFERENCES guest_sessions (id)
        ON DELETE CASCADE
        ON UPDATE CASCADE

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci
  COMMENT='Customers entered during a guest session';


-- ============================================================
--  TABLE: guest_products
-- ============================================================
CREATE TABLE guest_products (
    id               INT UNSIGNED    NOT NULL AUTO_INCREMENT,
    guest_session_id INT UNSIGNED    NOT NULL,
    name             VARCHAR(150)    NOT NULL,
    description      TEXT                NULL DEFAULT NULL,
    price            DECIMAL(10,2)   NOT NULL DEFAULT 0.00,
    unit             VARCHAR(50)     NOT NULL DEFAULT 'pcs',
    tax_rate         DECIMAL(5,2)    NOT NULL DEFAULT 0.00,
    created_at       TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    KEY idx_guest_products_session (guest_session_id),

    CONSTRAINT fk_guest_products_session
        FOREIGN KEY (guest_session_id) REFERENCES guest_sessions (id)
        ON DELETE CASCADE
        ON UPDATE CASCADE

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci
  COMMENT='Products/services entered during a guest session';


-- ============================================================
--  TABLE: guest_invoices
-- ============================================================
CREATE TABLE guest_invoices (
    id                INT UNSIGNED   NOT NULL AUTO_INCREMENT,
    guest_session_id  INT UNSIGNED   NOT NULL,
    guest_customer_id INT UNSIGNED   NOT NULL,
    invoice_number    VARCHAR(50)    NOT NULL,
    issue_date        DATE           NOT NULL,
    due_date          DATE           NOT NULL,
    currency          VARCHAR(3)     NOT NULL DEFAULT 'USD',
    subtotal          DECIMAL(10,2)  NOT NULL DEFAULT 0.00,
    tax_rate          DECIMAL(5,2)   NOT NULL DEFAULT 0.00,
    tax_amount        DECIMAL(10,2)  NOT NULL DEFAULT 0.00,
    discount          DECIMAL(10,2)  NOT NULL DEFAULT 0.00,
    total             DECIMAL(10,2)  NOT NULL DEFAULT 0.00,
    status            ENUM('draft','sent') NOT NULL DEFAULT 'draft',
    notes             TEXT               NULL DEFAULT NULL,
    created_at        TIMESTAMP      NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY uq_guest_invoice_number   (invoice_number),
    KEY        idx_guest_invoices_session  (guest_session_id),
    KEY        idx_guest_invoices_customer (guest_customer_id),

    CONSTRAINT fk_guest_invoices_session
        FOREIGN KEY (guest_session_id) REFERENCES guest_sessions (id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,

    CONSTRAINT fk_guest_invoices_customer
        FOREIGN KEY (guest_customer_id) REFERENCES guest_customers (id)
        ON DELETE CASCADE
        ON UPDATE CASCADE

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci
  COMMENT='Invoices created during a guest session (auto-purged on expiry)';


-- ============================================================
--  TABLE: guest_invoice_items
-- ============================================================
CREATE TABLE guest_invoice_items (
    id               INT UNSIGNED    NOT NULL AUTO_INCREMENT,
    guest_invoice_id INT UNSIGNED    NOT NULL,
    guest_product_id INT UNSIGNED        NULL DEFAULT NULL,
    description      VARCHAR(255)    NOT NULL,
    quantity         DECIMAL(10,2)   NOT NULL DEFAULT 1.00,
    unit_price       DECIMAL(10,2)   NOT NULL DEFAULT 0.00,
    unit             VARCHAR(50)     NOT NULL DEFAULT 'pcs',
    discount         DECIMAL(10,2)   NOT NULL DEFAULT 0.00,
    total            DECIMAL(10,2)   NOT NULL DEFAULT 0.00,
    sort_order       TINYINT UNSIGNED NOT NULL DEFAULT 0,

    PRIMARY KEY (id),
    KEY idx_guest_items_invoice (guest_invoice_id),

    CONSTRAINT fk_guest_items_invoice
        FOREIGN KEY (guest_invoice_id) REFERENCES guest_invoices (id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,

    CONSTRAINT fk_guest_items_product
        FOREIGN KEY (guest_product_id) REFERENCES guest_products (id)
        ON DELETE SET NULL
        ON UPDATE CASCADE

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci
  COMMENT='Line items for guest invoices';


-- ============================================================
--  TABLE: password_resets
--  Forgot-password tokens for authenticated users
-- ============================================================
CREATE TABLE password_resets (
    id         INT UNSIGNED    NOT NULL AUTO_INCREMENT,
    user_id    INT UNSIGNED    NOT NULL,
    token_hash CHAR(64)        NOT NULL COMMENT 'sha256 hex of the raw token emailed to the user',
    expires_at DATETIME        NOT NULL,
    used_at    DATETIME            NULL DEFAULT NULL,
    created_at TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    KEY idx_password_resets_token (token_hash),
    KEY idx_password_resets_user  (user_id),

    CONSTRAINT fk_password_resets_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE
        ON UPDATE CASCADE

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci
  COMMENT='Forgot-password reset tokens';


-- ============================================================
--  TABLE: categories
--  Product/service categories, per account
-- ============================================================
CREATE TABLE categories (
    id         INT UNSIGNED    NOT NULL AUTO_INCREMENT,
    account_id INT UNSIGNED    NOT NULL,
    name       VARCHAR(100)    NOT NULL,
    created_at TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY uq_categories_account_name (account_id, name),
    KEY idx_categories_account (account_id),

    CONSTRAINT fk_categories_account
        FOREIGN KEY (account_id) REFERENCES accounts (id)
        ON DELETE CASCADE
        ON UPDATE CASCADE

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci
  COMMENT='Product/service categories, per account';


-- ============================================================
--  TABLE: login_otps
--  Login one-time-code verification (email 2FA)
-- ============================================================
CREATE TABLE login_otps (
    id         INT UNSIGNED    NOT NULL AUTO_INCREMENT,
    user_id    INT UNSIGNED    NOT NULL,
    code_hash  CHAR(64)        NOT NULL COMMENT 'sha256 hex of the 6-digit code emailed to the user',
    expires_at DATETIME        NOT NULL,
    used_at    DATETIME            NULL DEFAULT NULL,
    attempts   TINYINT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    KEY idx_login_otps_user (user_id),

    CONSTRAINT fk_login_otps_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE
        ON UPDATE CASCADE

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci
  COMMENT='Login one-time-code verification (email 2FA)';


-- ============================================================
--  Re-enable foreign key checks
-- ============================================================
SET FOREIGN_KEY_CHECKS = 1;


-- ============================================================
--  SEED DATA
-- ============================================================

-- ── ACCOUNTS ─────────────────────────────────────────────────
-- account_id = 1 is the original single-tenant business; every
-- account_id column above defaults to 1, so all seed rows below
-- automatically belong to it.
INSERT INTO accounts (id, business_name, country_code, plan_slug, subscription_status) VALUES
(1, 'InvoiceFlow Demo Business', 'US', NULL, 'active');


-- ── USERS ────────────────────────────────────────────────────
-- IMPORTANT: Password hash below is a placeholder.
-- After import, run invoiceflow/generate_hash.php in your
-- browser, copy the hash, then run:
-- UPDATE users SET password='<your_hash>' WHERE email='admin@invoiceflow.com';
-- ─────────────────────────────────────────────────────────────
INSERT INTO users (name, email, password, role, is_active) VALUES
('Admin User',  'admin@invoiceflow.com', 'REPLACE_WITH_BCRYPT_HASH', 'admin', 1),
('Jane Cooper', 'jane@invoiceflow.com',  'REPLACE_WITH_BCRYPT_HASH', 'staff', 1),
('Mark Ellis',  'mark@invoiceflow.com',  'REPLACE_WITH_BCRYPT_HASH', 'staff', 1);


-- ── CUSTOMERS ────────────────────────────────────────────────
INSERT INTO customers (name, email, phone, company, address, city, state, zip, country) VALUES
('James Carter',    'james@acmecorp.com',      '+1-212-555-0101', 'Acme Corporation',   '123 Broadway St',        'New York',    'NY', '10001', 'United States'),
('Sarah Mitchell',  'sarah@globexind.com',     '+1-310-555-0188', 'Globex Industries',  '742 Evergreen Terrace',  'Los Angeles', 'CA', '90001', 'United States'),
('Robert Nguyen',   'robert@initech.io',       '+1-512-555-0145', 'Initech LLC',        '4120 Freidrich Lane',    'Austin',      'TX', '73301', 'United States'),
('Linda Zhao',      'linda@umbrellagroup.com', '+1-312-555-0173', 'Umbrella Group',     '1407 Graymalkin Lane',   'Chicago',     'IL', '60601', 'United States'),
('David Okafor',    'david@starkventures.com', '+1-646-555-0199', 'Stark Ventures',     '200 Park Avenue, Fl 12', 'New York',    'NY', '10166', 'United States');


-- ── PRODUCTS ─────────────────────────────────────────────────
INSERT INTO products (name, description, price, unit, tax_rate, is_active) VALUES
('Web Design',           'Custom responsive website design',            1500.00, 'project',  10.00, 1),
('SEO Package',          'Monthly search engine optimisation service',   499.00, 'month',    10.00, 1),
('Logo & Branding',      'Full brand identity and logo creation',        450.00, 'project',  10.00, 1),
('Cloud Hosting',        'Managed cloud hosting — annual plan',          299.00, 'year',      0.00, 1),
('Social Media Mgmt',   'Full social media management per month',       750.00, 'month',    10.00, 1),
('Copywriting',          'Professional web copy — per page rate',        120.00, 'page',     10.00, 1),
('Email Marketing',      'Campaign design, setup and delivery',          450.00, 'campaign', 10.00, 1),
('Strategy Consult',     'Hourly strategic business consultation',       150.00, 'hour',     10.00, 1);


-- ── INVOICES ─────────────────────────────────────────────────
-- Spread across months so the revenue chart has data to display
INSERT INTO invoices
    (invoice_number, customer_id, user_id, issue_date, due_date,
     subtotal, tax_rate, tax_amount, discount, total,
     amount_paid, balance_due, status, currency, notes, sent_at, paid_at)
VALUES
-- January
('INV-202501-0001', 1, 1, '2026-01-05', '2026-02-05',
  1500.00, 10, 150.00,   0.00, 1650.00, 1650.00,    0.00, 'paid',     'USD', 'Thank you for your business!',           '2026-01-05 09:00:00', '2026-01-20 14:30:00'),

('INV-202501-0002', 2, 2, '2026-01-12', '2026-02-12',
   750.00, 10,  75.00,   0.00,  825.00,  825.00,    0.00, 'paid',     'USD', 'Monthly retainer — January.',            '2026-01-12 10:15:00', '2026-02-01 09:00:00'),

-- February
('INV-202502-0001', 3, 1, '2026-02-01', '2026-03-01',
   899.00, 10,  89.90,  50.00,  938.90,  938.90,    0.00, 'paid',     'USD', 'Discount applied as agreed.',            '2026-02-01 08:30:00', '2026-02-25 11:00:00'),

('INV-202502-0002', 4, 2, '2026-02-14', '2026-03-14',
  1200.00, 10, 120.00,   0.00, 1320.00, 1320.00,    0.00, 'paid',     'USD', 'Net 30 payment terms apply.',            '2026-02-14 09:00:00', '2026-03-10 15:45:00'),

-- March
('INV-202503-0001', 5, 1, '2026-03-03', '2026-04-03',
  2100.00, 10, 210.00, 100.00, 2210.00, 2210.00,    0.00, 'paid',     'USD', 'Full package deal — Q1.',                '2026-03-03 08:00:00', '2026-03-28 10:00:00'),

('INV-202503-0002', 1, 3, '2026-03-20', '2026-04-20',
   450.00, 10,  45.00,   0.00,  495.00,  495.00,    0.00, 'paid',     'USD', 'Brand refresh project.',                 '2026-03-20 11:00:00', '2026-04-15 09:30:00'),

-- April
('INV-202504-0001', 2, 1, '2026-04-01', '2026-05-01',
  1249.00, 10, 124.90,  50.00, 1323.90, 1323.90,    0.00, 'paid',     'USD', 'April retainer package.',                '2026-04-01 09:00:00', '2026-04-29 16:00:00'),

('INV-202504-0002', 3, 2, '2026-04-15', '2026-05-15',
   750.00, 10,  75.00,   0.00,  825.00,  412.50,  412.50, 'partial',  'USD', 'Partial payment received.',              '2026-04-15 10:00:00', NULL),

-- May
('INV-202505-0001', 4, 1, '2026-05-01', '2026-05-31',
  1800.00, 10, 180.00,   0.00, 1980.00, 1980.00,    0.00, 'paid',     'USD', 'May campaign delivery.',                 '2026-05-01 08:45:00', '2026-05-28 12:00:00'),

('INV-202505-0002', 5, 3, '2026-05-10', '2026-06-10',
  2250.00, 10, 225.00, 100.00, 2375.00,    0.00, 2375.00, 'sent',     'USD', 'Awaiting payment.',                      '2026-05-10 09:30:00', NULL),

-- June (current month)
('INV-202506-0001', 1, 1, '2026-06-01', '2026-07-01',
  1500.00, 10, 150.00,   0.00, 1650.00,    0.00, 1650.00, 'sent',     'USD', 'June web project kickoff.',              '2026-06-01 08:00:00', NULL),

('INV-202506-0002', 2, 2, '2026-06-02', '2026-06-30',
   499.00, 10,  49.90,   0.00,  548.90,    0.00,  548.90, 'overdue',  'USD', 'Overdue — please remit immediately.',    '2026-06-02 09:00:00', NULL),

('INV-202506-0003', 3, 1, '2026-06-04', '2026-07-04',
   900.00, 10,  90.00,   0.00,  990.00,    0.00,  990.00, 'draft',    'USD', NULL,                                     NULL, NULL),

('INV-202506-0004', 4, 3, '2026-06-04', '2026-07-04',
  1200.00, 10, 120.00,  50.00, 1270.00,    0.00, 1270.00, 'draft',    'USD', NULL,                                     NULL, NULL);


-- ── INVOICE ITEMS ─────────────────────────────────────────────

-- INV-202501-0001 (Web Design)
INSERT INTO invoice_items (invoice_id, product_id, description, quantity, unit_price, discount, total, sort_order) VALUES
(1, 1, 'Web Design — 5-page responsive website', 1, 1500.00, 0, 1500.00, 1);

-- INV-202501-0002 (Social Media)
INSERT INTO invoice_items (invoice_id, product_id, description, quantity, unit_price, discount, total, sort_order) VALUES
(2, 5, 'Social Media Management — January', 1, 750.00, 0, 750.00, 1);

-- INV-202502-0001 (SEO + Hosting)
INSERT INTO invoice_items (invoice_id, product_id, description, quantity, unit_price, discount, total, sort_order) VALUES
(3, 2, 'SEO Package — Monthly',    1, 499.00, 0, 499.00, 1),
(3, 4, 'Cloud Hosting — Annual',   1, 299.00, 0, 299.00, 2),
(3, 8, 'Strategy Consultation',    1, 150.00, 0, 150.00, 3);

-- INV-202502-0002 (Email Marketing + Consult)
INSERT INTO invoice_items (invoice_id, product_id, description, quantity, unit_price, discount, total, sort_order) VALUES
(4, 7, 'Email Marketing Campaign',   1, 450.00, 0, 450.00, 1),
(4, 8, 'Strategy Consultation — 5hrs', 5, 150.00, 0, 750.00, 2);

-- INV-202503-0001 (Full Package)
INSERT INTO invoice_items (invoice_id, product_id, description, quantity, unit_price, discount, total, sort_order) VALUES
(5, 1, 'Web Design — eCommerce',     1, 1500.00, 0, 1500.00, 1),
(5, 3, 'Logo & Branding',            1,  450.00, 0,  450.00, 2),
(5, 6, 'Copywriting — 1 page',       1,  120.00, 0,  120.00, 3),
(5, 8, 'Strategy Consultation — 2hrs', 2, 150.00, 0,  300.00, 4);

-- INV-202503-0002 (Branding)
INSERT INTO invoice_items (invoice_id, product_id, description, quantity, unit_price, discount, total, sort_order) VALUES
(6, 3, 'Logo & Branding — Full Suite', 1, 450.00, 0, 450.00, 1);

-- INV-202504-0001 (SEO + Social)
INSERT INTO invoice_items (invoice_id, product_id, description, quantity, unit_price, discount, total, sort_order) VALUES
(7, 2, 'SEO Package — Monthly',         1, 499.00, 0, 499.00, 1),
(7, 5, 'Social Media Management',       1, 750.00, 0, 750.00, 2);

-- INV-202504-0002 (Social Media partial)
INSERT INTO invoice_items (invoice_id, product_id, description, quantity, unit_price, discount, total, sort_order) VALUES
(8, 5, 'Social Media Management — April', 1, 750.00, 0, 750.00, 1);

-- INV-202505-0001 (Campaign)
INSERT INTO invoice_items (invoice_id, product_id, description, quantity, unit_price, discount, total, sort_order) VALUES
(9, 7, 'Email Marketing — May Campaign', 2, 450.00, 0, 900.00, 1),
(9, 8, 'Strategy Consultation — 6hrs',  6, 150.00, 0, 900.00, 2);

-- INV-202505-0002 (Full Package Q2)
INSERT INTO invoice_items (invoice_id, product_id, description, quantity, unit_price, discount, total, sort_order) VALUES
(10, 1, 'Web Design — Landing Pages',     1, 1500.00, 0, 1500.00, 1),
(10, 5, 'Social Media Management',        1,  750.00, 0,  750.00, 2);

-- INV-202506-0001 (June Web)
INSERT INTO invoice_items (invoice_id, product_id, description, quantity, unit_price, discount, total, sort_order) VALUES
(11, 1, 'Web Design — Portfolio Site',    1, 1500.00, 0, 1500.00, 1);

-- INV-202506-0002 (Overdue SEO)
INSERT INTO invoice_items (invoice_id, product_id, description, quantity, unit_price, discount, total, sort_order) VALUES
(12, 2, 'SEO Package — June',             1, 499.00, 0, 499.00, 1);

-- INV-202506-0003 (Draft)
INSERT INTO invoice_items (invoice_id, product_id, description, quantity, unit_price, discount, total, sort_order) VALUES
(13, 5, 'Social Media Management — June', 1, 750.00, 0, 750.00, 1),
(13, 6, 'Copywriting — 1 page',           1, 120.00, 0, 120.00, 2),
(13, 8, 'Strategy Consultation — 2hrs',   2, 150.00, 0, 300.00, 3);

-- INV-202506-0004 (Draft)
INSERT INTO invoice_items (invoice_id, product_id, description, quantity, unit_price, discount, total, sort_order) VALUES
(14, 7, 'Email Marketing Campaign',        1, 450.00, 0,  450.00, 1),
(14, 3, 'Logo & Branding',                 1, 450.00, 0,  450.00, 2),
(14, 6, 'Copywriting — 2 pages',           2, 120.00, 0,  240.00, 3),
(14, 8, 'Strategy Consultation',           1, 150.00, 0,  150.00, 4);


-- ── PAYMENTS ─────────────────────────────────────────────────
INSERT INTO payments (invoice_id, amount, payment_date, method, reference, notes, recorded_by) VALUES
(1,  1650.00, '2026-01-20', 'bank_transfer', 'TXN-001-2026', 'Full payment received.',          1),
(2,   825.00, '2026-02-01', 'credit_card',   'CC-20260201',  'Charged successfully.',           1),
(3,   938.90, '2026-02-25', 'bank_transfer', 'TXN-003-2026', 'Payment confirmed.',              2),
(4,  1320.00, '2026-03-10', 'paypal',        'PP-20260310',  'PayPal transfer received.',       2),
(5,  2210.00, '2026-03-28', 'bank_transfer', 'TXN-005-2026', 'Wire transfer confirmed.',        1),
(6,   495.00, '2026-04-15', 'cash',          'CASH-0006',    'Cash collected in office.',       3),
(7,  1323.90, '2026-04-29', 'bank_transfer', 'TXN-007-2026', 'Full settlement.',                1),
(8,   412.50, '2026-05-10', 'credit_card',   'CC-20260510',  'Partial — balance outstanding.',  2),
(9,  1980.00, '2026-05-28', 'bank_transfer', 'TXN-009-2026', 'Cleared in full.',                1);


-- ── EMAIL LOGS ───────────────────────────────────────────────
INSERT INTO email_logs
    (invoice_id, sent_by, recipient_email, recipient_name, subject, status, sent_at) VALUES
(1,  1, 'james@acmecorp.com',      'James Carter',   'Invoice INV-202501-0001 from InvoiceFlow', 'sent',   '2026-01-05 09:00:00'),
(2,  2, 'sarah@globexind.com',     'Sarah Mitchell', 'Invoice INV-202501-0002 from InvoiceFlow', 'sent',   '2026-01-12 10:15:00'),
(3,  1, 'robert@initech.io',       'Robert Nguyen',  'Invoice INV-202502-0001 from InvoiceFlow', 'sent',   '2026-02-01 08:30:00'),
(4,  2, 'linda@umbrellagroup.com', 'Linda Zhao',     'Invoice INV-202502-0002 from InvoiceFlow', 'sent',   '2026-02-14 09:00:00'),
(5,  1, 'david@starkventures.com', 'David Okafor',   'Invoice INV-202503-0001 from InvoiceFlow', 'sent',   '2026-03-03 08:00:00'),
(6,  3, 'james@acmecorp.com',      'James Carter',   'Invoice INV-202503-0002 from InvoiceFlow', 'sent',   '2026-03-20 11:00:00'),
(7,  1, 'sarah@globexind.com',     'Sarah Mitchell', 'Invoice INV-202504-0001 from InvoiceFlow', 'sent',   '2026-04-01 09:00:00'),
(8,  2, 'robert@initech.io',       'Robert Nguyen',  'Invoice INV-202504-0002 from InvoiceFlow', 'sent',   '2026-04-15 10:00:00'),
(9,  1, 'linda@umbrellagroup.com', 'Linda Zhao',     'Invoice INV-202505-0001 from InvoiceFlow', 'sent',   '2026-05-01 08:45:00'),
(10, 3, 'david@starkventures.com', 'David Okafor',   'Invoice INV-202505-0002 from InvoiceFlow', 'opened', '2026-05-10 09:30:00'),
(11, 1, 'james@acmecorp.com',      'James Carter',   'Invoice INV-202506-0001 from InvoiceFlow', 'sent',   '2026-06-01 08:00:00'),
(12, 2, 'sarah@globexind.com',     'Sarah Mitchell', 'Invoice INV-202506-0002 from InvoiceFlow', 'bounced','2026-06-02 09:00:00');


-- ── SETTINGS ─────────────────────────────────────────────────
-- Keys match what config/settings_helper.php, settings/index.php,
-- and the pay/ self-service payment pages read via getSetting().
INSERT INTO settings (`key`, `value`) VALUES
('business_name',    'InvoiceFlow'),
('business_email',   'admin@invoiceflow.com'),
('business_phone',   ''),
('business_address', ''),
('business_city',    ''),
('business_state',   ''),
('business_zip',     ''),
('business_country', ''),
('business_website', ''),
('business_logo',    ''),
('invoice_prefix',   'INV'),
('default_tax_rate', '10'),
('default_due_days', '30'),
('default_currency', 'USD'),
('invoice_notes',    'Thank you for your business!'),
('invoice_footer',   '');