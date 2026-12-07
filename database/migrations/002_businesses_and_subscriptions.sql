-- PayTrack Migration 002: Businesses, Members, Plans, Subscriptions, Renewal Requests, Settings

CREATE TABLE IF NOT EXISTS businesses (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(160) NOT NULL,
    legal_name VARCHAR(200) NULL DEFAULT NULL,
    kvk_number VARCHAR(32) NULL DEFAULT NULL,
    vat_number VARCHAR(32) NULL DEFAULT NULL,
    email VARCHAR(255) NULL DEFAULT NULL,
    phone VARCHAR(40) NULL DEFAULT NULL,
    address_line1 VARCHAR(200) NULL DEFAULT NULL,
    address_line2 VARCHAR(200) NULL DEFAULT NULL,
    postal_code VARCHAR(24) NULL DEFAULT NULL,
    city VARCHAR(100) NULL DEFAULT NULL,
    country_code CHAR(2) NOT NULL DEFAULT 'NL',
    timezone VARCHAR(64) NOT NULL DEFAULT 'Europe/Amsterdam',
    currency CHAR(3) NOT NULL DEFAULT 'EUR',
    iban VARCHAR(34) NULL DEFAULT NULL,
    account_status ENUM('active', 'suspended') NOT NULL DEFAULT 'active',
    suspended_at DATETIME NULL DEFAULT NULL,
    suspension_reason VARCHAR(500) NULL DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_businesses_account_status (account_status),
    KEY idx_businesses_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS business_members (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    business_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    role ENUM('owner', 'member') NOT NULL DEFAULT 'owner',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_business_members_business_user (business_id, user_id),
    KEY idx_business_members_user (user_id, is_active),
    CONSTRAINT fk_business_members_business
        FOREIGN KEY (business_id) REFERENCES businesses (id) ON DELETE RESTRICT,
    CONSTRAINT fk_business_members_user
        FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS plans (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    code VARCHAR(32) NOT NULL,
    name VARCHAR(64) NOT NULL,
    price_monthly_eur DECIMAL(15, 2) NOT NULL,
    active_invoice_limit INT UNSIGNED NULL DEFAULT NULL,
    features_json JSON NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_plans_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO plans (code, name, price_monthly_eur, active_invoice_limit, features_json, is_active)
VALUES
    ('starter', 'Starter', 5.00, 10, JSON_ARRAY('invoices.create', 'invoices.issue', 'invoices.pdf', 'reminders.manual', 'payments.record'), 1),
    ('professional', 'Professional', 12.00, NULL, JSON_ARRAY('invoices.create', 'invoices.issue', 'invoices.pdf', 'reminders.manual', 'reminders.scheduled', 'pdf.branding', 'uploads.manage', 'reports.view', 'payments.record'), 1),
    ('business', 'Business', 25.00, NULL, JSON_ARRAY('invoices.create', 'invoices.issue', 'invoices.pdf', 'reminders.manual', 'reminders.scheduled', 'reminders.advanced', 'pdf.branding', 'uploads.manage', 'reports.view', 'reports.advanced', 'team.manage', 'payments.record'), 1)
ON DUPLICATE KEY UPDATE
    name = VALUES(name),
    price_monthly_eur = VALUES(price_monthly_eur),
    active_invoice_limit = VALUES(active_invoice_limit),
    features_json = VALUES(features_json),
    is_active = VALUES(is_active);

CREATE TABLE IF NOT EXISTS subscriptions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    business_id BIGINT UNSIGNED NOT NULL,
    plan_id BIGINT UNSIGNED NOT NULL,
    status ENUM('pending', 'active', 'active_cancelling', 'expired', 'suspended') NOT NULL DEFAULT 'pending',
    starts_at DATETIME NOT NULL,
    ends_at DATETIME NOT NULL,
    cancelled_at DATETIME NULL DEFAULT NULL,
    suspended_at DATETIME NULL DEFAULT NULL,
    suspension_reason VARCHAR(500) NULL DEFAULT NULL,
    external_provider VARCHAR(32) NULL DEFAULT NULL,
    external_subscription_id VARCHAR(128) NULL DEFAULT NULL,
    assigned_by_user_id BIGINT UNSIGNED NULL DEFAULT NULL,
    notes TEXT NULL DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_subscriptions_business_dates (business_id, starts_at, ends_at),
    KEY idx_subscriptions_status_ends (status, ends_at),
    CONSTRAINT fk_subscriptions_business
        FOREIGN KEY (business_id) REFERENCES businesses (id) ON DELETE RESTRICT,
    CONSTRAINT fk_subscriptions_plan
        FOREIGN KEY (plan_id) REFERENCES plans (id) ON DELETE RESTRICT,
    CONSTRAINT fk_subscriptions_assigned_by
        FOREIGN KEY (assigned_by_user_id) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Append-only subscription history
CREATE TABLE IF NOT EXISTS subscription_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    business_id BIGINT UNSIGNED NOT NULL,
    subscription_id BIGINT UNSIGNED NOT NULL,
    plan_id BIGINT UNSIGNED NOT NULL,
    action VARCHAR(64) NOT NULL,
    previous_status VARCHAR(32) NULL DEFAULT NULL,
    new_status VARCHAR(32) NOT NULL,
    starts_at DATETIME NOT NULL,
    ends_at DATETIME NOT NULL,
    actor_user_id BIGINT UNSIGNED NULL DEFAULT NULL,
    actor_role VARCHAR(32) NULL DEFAULT NULL,
    notes TEXT NULL DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_sub_history_business (business_id, created_at),
    KEY idx_sub_history_subscription (subscription_id),
    CONSTRAINT fk_sub_history_business
        FOREIGN KEY (business_id) REFERENCES businesses (id) ON DELETE RESTRICT,
    CONSTRAINT fk_sub_history_subscription
        FOREIGN KEY (subscription_id) REFERENCES subscriptions (id) ON DELETE RESTRICT,
    CONSTRAINT fk_sub_history_plan
        FOREIGN KEY (plan_id) REFERENCES plans (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS renewal_requests (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    business_id BIGINT UNSIGNED NOT NULL,
    requested_by_user_id BIGINT UNSIGNED NOT NULL,
    current_plan_id BIGINT UNSIGNED NULL DEFAULT NULL,
    requested_plan_id BIGINT UNSIGNED NOT NULL,
    status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
    message TEXT NULL DEFAULT NULL,
    reviewed_by_user_id BIGINT UNSIGNED NULL DEFAULT NULL,
    reviewed_at DATETIME NULL DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_renewal_requests_business_status (business_id, status),
    CONSTRAINT fk_renewal_business
        FOREIGN KEY (business_id) REFERENCES businesses (id) ON DELETE RESTRICT,
    CONSTRAINT fk_renewal_requested_by
        FOREIGN KEY (requested_by_user_id) REFERENCES users (id) ON DELETE RESTRICT,
    CONSTRAINT fk_renewal_current_plan
        FOREIGN KEY (current_plan_id) REFERENCES plans (id) ON DELETE RESTRICT,
    CONSTRAINT fk_renewal_requested_plan
        FOREIGN KEY (requested_plan_id) REFERENCES plans (id) ON DELETE RESTRICT,
    CONSTRAINT fk_renewal_reviewed_by
        FOREIGN KEY (reviewed_by_user_id) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS business_settings (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    business_id BIGINT UNSIGNED NOT NULL,
    invoice_prefix VARCHAR(16) NOT NULL DEFAULT 'INV',
    default_payment_terms_days INT UNSIGNED NOT NULL DEFAULT 14,
    default_footer_note TEXT NULL DEFAULT NULL,
    logo_path VARCHAR(255) NULL DEFAULT NULL,
    brand_color CHAR(7) NULL DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_business_settings_business (business_id),
    CONSTRAINT fk_business_settings_business
        FOREIGN KEY (business_id) REFERENCES businesses (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
