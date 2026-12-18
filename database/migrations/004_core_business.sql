-- PayTrack Migration 004: Customers, Invoice Sequences, Invoices, Items, Tax Summaries, Payments

CREATE TABLE IF NOT EXISTS customers (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    business_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(160) NOT NULL,
    legal_name VARCHAR(200) NULL DEFAULT NULL,
    email VARCHAR(255) NULL DEFAULT NULL,
    phone VARCHAR(40) NULL DEFAULT NULL,
    vat_number VARCHAR(32) NULL DEFAULT NULL,
    address_line1 VARCHAR(200) NULL DEFAULT NULL,
    address_line2 VARCHAR(200) NULL DEFAULT NULL,
    postal_code VARCHAR(24) NULL DEFAULT NULL,
    city VARCHAR(100) NULL DEFAULT NULL,
    country_code CHAR(2) NOT NULL DEFAULT 'NL',
    notes TEXT NULL DEFAULT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_customers_business_name (business_id, name),
    CONSTRAINT fk_customers_business
        FOREIGN KEY (business_id) REFERENCES businesses (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS invoice_sequences (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    business_id BIGINT UNSIGNED NOT NULL,
    fiscal_year SMALLINT UNSIGNED NOT NULL,
    sequence_type ENUM('invoice', 'credit_note') NOT NULL DEFAULT 'invoice',
    last_number INT UNSIGNED NOT NULL DEFAULT 0,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_invoice_sequences_biz_year_type (business_id, fiscal_year, sequence_type),
    CONSTRAINT fk_invoice_sequences_business
        FOREIGN KEY (business_id) REFERENCES businesses (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS invoices (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    business_id BIGINT UNSIGNED NOT NULL,
    customer_id BIGINT UNSIGNED NOT NULL,
    invoice_number VARCHAR(64) NULL DEFAULT NULL,
    fiscal_year SMALLINT UNSIGNED NULL DEFAULT NULL,
    status ENUM('draft', 'sent', 'partially_paid', 'paid', 'cancelled') NOT NULL DEFAULT 'draft',
    supply_date DATE NOT NULL,
    issue_date DATE NULL DEFAULT NULL,
    due_date DATE NULL DEFAULT NULL,
    currency CHAR(3) NOT NULL DEFAULT 'EUR',
    subtotal DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
    discount_total DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
    taxable_total DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
    vat_total DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
    total DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
    paid_total DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
    balance_due DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
    vat_profile_type ENUM('standard', 'kor', 'exempt') NULL DEFAULT NULL,
    kor_confirmation_version VARCHAR(32) NULL DEFAULT NULL,
    printed_tax_statement TEXT NULL DEFAULT NULL,
    seller_snapshot_json JSON NULL DEFAULT NULL,
    customer_snapshot_json JSON NULL DEFAULT NULL,
    notes TEXT NULL DEFAULT NULL,
    footer_note TEXT NULL DEFAULT NULL,
    issued_at DATETIME NULL DEFAULT NULL,
    cancelled_at DATETIME NULL DEFAULT NULL,
    cancellation_reason VARCHAR(500) NULL DEFAULT NULL,
    pdf_path VARCHAR(255) NULL DEFAULT NULL,
    created_by_user_id BIGINT UNSIGNED NULL DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_invoices_business_number (business_id, invoice_number),
    KEY idx_invoices_business_status_due (business_id, status, due_date),
    KEY idx_invoices_business_customer (business_id, customer_id),
    CONSTRAINT fk_invoices_business
        FOREIGN KEY (business_id) REFERENCES businesses (id) ON DELETE RESTRICT,
    CONSTRAINT fk_invoices_customer
        FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE RESTRICT,
    CONSTRAINT fk_invoices_created_by
        FOREIGN KEY (created_by_user_id) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS invoice_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    business_id BIGINT UNSIGNED NOT NULL,
    invoice_id BIGINT UNSIGNED NOT NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 1,
    description VARCHAR(500) NOT NULL,
    quantity DECIMAL(12, 3) NOT NULL,
    unit_price DECIMAL(15, 4) NOT NULL,
    discount_type ENUM('percent', 'fixed') NULL DEFAULT NULL,
    discount_value DECIMAL(15, 4) NULL DEFAULT NULL,
    vat_code VARCHAR(32) NOT NULL,
    treatment_type ENUM('standard', 'reduced', 'zero', 'exempt', 'kor', 'reverse_charge') NOT NULL,
    vat_rate_percent DECIMAL(7, 4) NOT NULL,
    line_subtotal DECIMAL(15, 2) NOT NULL,
    line_discount DECIMAL(15, 2) NOT NULL,
    taxable_amount DECIMAL(15, 2) NOT NULL,
    line_vat DECIMAL(15, 2) NOT NULL,
    line_total DECIMAL(15, 2) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_invoice_items_business_invoice (business_id, invoice_id, sort_order),
    CONSTRAINT fk_invoice_items_business
        FOREIGN KEY (business_id) REFERENCES businesses (id) ON DELETE RESTRICT,
    CONSTRAINT fk_invoice_items_invoice
        FOREIGN KEY (invoice_id) REFERENCES invoices (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS invoice_tax_summaries (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    business_id BIGINT UNSIGNED NOT NULL,
    invoice_id BIGINT UNSIGNED NOT NULL,
    vat_code VARCHAR(32) NOT NULL,
    treatment_type ENUM('standard', 'reduced', 'zero', 'exempt', 'kor', 'reverse_charge') NOT NULL,
    rate_percent DECIMAL(7, 4) NOT NULL,
    taxable_amount DECIMAL(15, 2) NOT NULL,
    vat_amount DECIMAL(15, 2) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_invoice_tax_summaries_business_invoice (business_id, invoice_id),
    CONSTRAINT fk_tax_summaries_business
        FOREIGN KEY (business_id) REFERENCES businesses (id) ON DELETE RESTRICT,
    CONSTRAINT fk_tax_summaries_invoice
        FOREIGN KEY (invoice_id) REFERENCES invoices (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    business_id BIGINT UNSIGNED NOT NULL,
    invoice_id BIGINT UNSIGNED NOT NULL,
    amount DECIMAL(15, 2) NOT NULL,
    payment_date DATE NOT NULL,
    method VARCHAR(64) NOT NULL DEFAULT 'bank_transfer',
    transaction_ref VARCHAR(128) NULL DEFAULT NULL,
    notes TEXT NULL DEFAULT NULL,
    status ENUM('recorded', 'voided') NOT NULL DEFAULT 'recorded',
    voided_at DATETIME NULL DEFAULT NULL,
    void_reason VARCHAR(500) NULL DEFAULT NULL,
    recorded_by_user_id BIGINT UNSIGNED NULL DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_payments_business_invoice_status (business_id, invoice_id, status),
    KEY idx_payments_business_date (business_id, payment_date),
    CONSTRAINT fk_payments_business
        FOREIGN KEY (business_id) REFERENCES businesses (id) ON DELETE RESTRICT,
    CONSTRAINT fk_payments_invoice
        FOREIGN KEY (invoice_id) REFERENCES invoices (id) ON DELETE RESTRICT,
    CONSTRAINT fk_payments_recorded_by
        FOREIGN KEY (recorded_by_user_id) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
