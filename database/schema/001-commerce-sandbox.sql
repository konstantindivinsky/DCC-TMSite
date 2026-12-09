-- Candidate baseline for a NEW isolated sandbox database only.
-- Not an upgrade script. No DROP, global configuration, grants, or live data.
CREATE TABLE tm_orders (
    id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    guest_token_hash BINARY(32) NOT NULL UNIQUE,
    currency CHAR(3) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    subtotal_minor INT UNSIGNED NOT NULL,
    shipping_minor INT UNSIGNED NOT NULL,
    tax_minor INT UNSIGNED NOT NULL,
    total_minor INT UNSIGNED NOT NULL,
    status ENUM('awaiting_payment','reconciliation_required','paid','cancelled') NOT NULL DEFAULT 'awaiting_payment',
    fulfillment_status ENUM('blocked','queued','fulfilled') NOT NULL DEFAULT 'blocked',
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY uq_order_amount (id,currency,total_minor),
    CONSTRAINT ck_order_currency CHECK (currency = 'USD'),
    CONSTRAINT ck_order_amount CHECK (subtotal_minor > 0 AND total_minor <= 10000000 AND total_minor = subtotal_minor + shipping_minor + tax_minor),
    CONSTRAINT ck_order_fulfillment CHECK (fulfillment_status = 'blocked' OR status = 'paid')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE tm_order_lines (
    order_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    sku VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    product_name VARCHAR(200) NOT NULL,
    unit_minor INT UNSIGNED NOT NULL,
    quantity TINYINT UNSIGNED NOT NULL,
    line_minor INT UNSIGNED NOT NULL,
    PRIMARY KEY (order_id,sku),
    CONSTRAINT fk_line_order FOREIGN KEY (order_id) REFERENCES tm_orders(id),
    CONSTRAINT ck_line_amount CHECK (quantity BETWEEN 1 AND 10 AND unit_minor BETWEEN 1 AND 1000000 AND line_minor = quantity * unit_minor)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE tm_stock (
    sku VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    on_hand INT UNSIGNED NOT NULL DEFAULT 0,
    reserved INT UNSIGNED NOT NULL DEFAULT 0,
    CONSTRAINT ck_stock_quantity CHECK (reserved <= on_hand)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE tm_reservations (
    order_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    sku VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    quantity TINYINT UNSIGNED NOT NULL,
    expires_at DATETIME(6) NOT NULL,
    status ENUM('reserved','released','consumed') NOT NULL DEFAULT 'reserved',
    PRIMARY KEY (order_id,sku),
    KEY ix_reservation_expiry (status,expires_at),
    CONSTRAINT fk_reservation_line FOREIGN KEY (order_id,sku) REFERENCES tm_order_lines(order_id,sku),
    CONSTRAINT fk_reservation_stock FOREIGN KEY (sku) REFERENCES tm_stock(sku),
    CONSTRAINT ck_reservation_quantity CHECK (quantity BETWEEN 1 AND 10)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE tm_payment_attempts (
    id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    order_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    provider VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    environment VARCHAR(8) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    merchant_id VARBINARY(191) NOT NULL,
    currency CHAR(3) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    amount_minor INT UNSIGNED NOT NULL,
    provider_order_id VARBINARY(191) NULL,
    capture_id VARBINARY(191) NULL,
    create_key CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    capture_key CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    status ENUM('creating','awaiting_approval','reconciliation_required','captured') NOT NULL DEFAULT 'creating',
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    UNIQUE KEY uq_provider_order (provider,environment,provider_order_id),
    UNIQUE KEY uq_provider_capture (provider,environment,capture_id),
    UNIQUE KEY uq_attempt_provider (id,provider,environment,currency),
    CONSTRAINT fk_attempt_amount FOREIGN KEY (order_id,currency,amount_minor) REFERENCES tm_orders(id,currency,total_minor),
    CONSTRAINT ck_attempt_sandbox CHECK (environment = 'sandbox'),
    CONSTRAINT ck_attempt_provider CHECK (provider <> '' AND OCTET_LENGTH(merchant_id) > 0),
    CONSTRAINT ck_attempt_order CHECK (provider_order_id IS NULL OR OCTET_LENGTH(provider_order_id) > 0),
    CONSTRAINT ck_attempt_approval CHECK (status NOT IN ('awaiting_approval','captured') OR provider_order_id IS NOT NULL),
    CONSTRAINT ck_attempt_capture CHECK ((status = 'captured' AND capture_id IS NOT NULL AND OCTET_LENGTH(capture_id) > 0) OR (status <> 'captured' AND capture_id IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE tm_payment_events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    provider VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    environment VARCHAR(8) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    event_id VARBINARY(191) NOT NULL,
    event_type VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    verified_at DATETIME(6) NOT NULL,
    status ENUM('received','processed','quarantined') NOT NULL DEFAULT 'received',
    UNIQUE KEY uq_provider_event (provider,environment,event_id),
    CONSTRAINT ck_event_sandbox CHECK (environment = 'sandbox'),
    CONSTRAINT ck_event_id CHECK (OCTET_LENGTH(event_id) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE tm_refunds (
    id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    attempt_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    provider VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    environment VARCHAR(8) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    currency CHAR(3) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    amount_minor INT UNSIGNED NOT NULL,
    provider_refund_id VARBINARY(191) NULL,
    request_key CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    status ENUM('requested','reconciliation_required','completed','failed') NOT NULL DEFAULT 'requested',
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY uq_provider_refund (provider,environment,provider_refund_id),
    CONSTRAINT fk_refund_attempt FOREIGN KEY (attempt_id,provider,environment,currency) REFERENCES tm_payment_attempts(id,provider,environment,currency),
    CONSTRAINT ck_refund_amount CHECK (amount_minor BETWEEN 1 AND 10000000),
    CONSTRAINT ck_refund_id CHECK (status <> 'completed' OR (provider_refund_id IS NOT NULL AND OCTET_LENGTH(provider_refund_id) > 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE tm_fulfillment_outbox (
    order_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    status ENUM('pending','processed','quarantined') NOT NULL DEFAULT 'pending',
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    CONSTRAINT fk_outbox_order FOREIGN KEY (order_id) REFERENCES tm_orders(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
