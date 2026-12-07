-- PayTrack Migration 003: VAT Catalogue, Business VAT Profiles, and Append-Only Audit Logs

CREATE TABLE IF NOT EXISTS vat_rates (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    code VARCHAR(32) NOT NULL,
    jurisdiction CHAR(2) NOT NULL DEFAULT 'NL',
    name VARCHAR(100) NOT NULL,
    rate DECIMAL(7, 4) NOT NULL,
    treatment_type ENUM('standard', 'reduced', 'zero', 'exempt', 'kor', 'reverse_charge') NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_vat_rates_code (code),
    KEY idx_vat_rates_jurisdiction_active (jurisdiction, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO vat_rates (code, jurisdiction, name, rate, treatment_type, is_active)
VALUES
    ('NL_STANDARD_21', 'NL', 'Dutch Standard VAT (21%)', 21.0000, 'standard', 1),
    ('NL_REDUCED_9', 'NL', 'Dutch Reduced VAT (9%)', 9.0000, 'reduced', 1),
    ('NL_ZERO_0', 'NL', 'Dutch Zero-Rated VAT (0%)', 0.0000, 'zero', 1),
    ('NL_EXEMPT', 'NL', 'VAT Exempt (General Exemption)', 0.0000, 'exempt', 1),
    ('NL_KOR_EXEMPT', 'NL', 'Small Business Scheme (KOR) Exempt', 0.0000, 'kor', 1),
    ('NL_REVERSE_CHARGE', 'NL', 'VAT Reverse Charge (Verlegd)', 0.0000, 'reverse_charge', 1)
ON DUPLICATE KEY UPDATE
    name = VALUES(name),
    rate = VALUES(rate),
    treatment_type = VALUES(treatment_type),
    is_active = VALUES(is_active);

CREATE TABLE IF NOT EXISTS business_vat_profiles (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    business_id BIGINT UNSIGNED NOT NULL,
    profile_type ENUM('standard', 'kor', 'exempt') NOT NULL,
    vat_number VARCHAR(32) NULL DEFAULT NULL,
    effective_from DATE NOT NULL,
    effective_to DATE NULL DEFAULT NULL,
    kor_confirmed TINYINT(1) NOT NULL DEFAULT 0,
    kor_confirmed_at DATETIME NULL DEFAULT NULL,
    kor_confirmation_version VARCHAR(32) NULL DEFAULT NULL,
    exempt_statement TEXT NULL DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_vat_profiles_business_dates (business_id, effective_from, effective_to),
    CONSTRAINT fk_vat_profiles_business
        FOREIGN KEY (business_id) REFERENCES businesses (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Append-only audit logs
CREATE TABLE IF NOT EXISTS audit_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    business_id BIGINT UNSIGNED NULL DEFAULT NULL,
    actor_user_id BIGINT UNSIGNED NULL DEFAULT NULL,
    actor_role VARCHAR(32) NULL DEFAULT NULL,
    action VARCHAR(64) NOT NULL,
    entity_type VARCHAR(64) NOT NULL,
    entity_id BIGINT UNSIGNED NULL DEFAULT NULL,
    before_values JSON NULL DEFAULT NULL,
    after_values JSON NULL DEFAULT NULL,
    ip_address VARCHAR(45) NULL DEFAULT NULL,
    user_agent VARCHAR(512) NULL DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_audit_logs_business_created (business_id, created_at),
    KEY idx_audit_logs_entity (entity_type, entity_id),
    KEY idx_audit_logs_actor (actor_user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
