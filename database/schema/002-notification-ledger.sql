-- Additive sandbox schema. Apply after 001 in a new isolated test database.
-- No historical backfill and no executable triggers.
CREATE TABLE tm_business_events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    event_type ENUM('order_paid','order_shipped') NOT NULL,
    generation CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY uq_order_event (order_id,event_type),
    UNIQUE KEY uq_event_generation (id,generation),
    CONSTRAINT fk_event_order FOREIGN KEY (order_id) REFERENCES tm_orders(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE tm_notification_intents (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    event_id BIGINT UNSIGNED NOT NULL,
    generation CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    notification_type ENUM('staff_new_order','customer_confirmation','customer_shipped') NOT NULL,
    recipient_key VARBINARY(191) NOT NULL,
    status ENUM('pending','sending','sent','ambiguous','quarantined','suppressed') NOT NULL DEFAULT 'pending',
    attempt_count INT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    sent_at DATETIME(6) NULL,
    UNIQUE KEY uq_notification (event_id,notification_type,recipient_key),
    KEY ix_notification_dispatch (generation,status,id),
    CONSTRAINT fk_notification_event FOREIGN KEY (event_id,generation) REFERENCES tm_business_events(id,generation),
    CONSTRAINT ck_notification_recipient CHECK (OCTET_LENGTH(recipient_key)>0),
    CONSTRAINT ck_notification_sent CHECK ((status='sent' AND sent_at IS NOT NULL) OR (status<>'sent' AND sent_at IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
