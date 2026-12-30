-- The primary key finds a repeated message, and ON DUPLICATE KEY UPDATE counts it instead of failing.
-- duplicate_count only sees repetitions after the first save, not a notification sent twice before it.
CREATE TABLE notifications (
    order_id BIGINT UNSIGNED NOT NULL,
    attempts TINYINT UNSIGNED NOT NULL,
    duplicate_count INT UNSIGNED NOT NULL DEFAULT 0,
    sent_at DATETIME(6) NOT NULL,
    PRIMARY KEY (order_id)
) ENGINE=InnoDB;
