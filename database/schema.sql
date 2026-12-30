CREATE TABLE orders (
    id BIGINT UNSIGNED NOT NULL,
    status VARCHAR(20) NOT NULL,
    PRIMARY KEY (id)
) ENGINE=InnoDB;

-- available_at is when a message may be taken. Taking it moves the time forward,
-- so a message held by a dead worker becomes available again by itself.
CREATE TABLE queue_messages (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_id BIGINT UNSIGNED NOT NULL,
    attempt TINYINT UNSIGNED NOT NULL,
    state ENUM('ready', 'dead') NOT NULL,
    available_at DATETIME(6) NOT NULL,
    PRIMARY KEY (id),
    KEY next_message (state, available_at)
) ENGINE=InnoDB;

-- The primary key finds a repeated message, and ON DUPLICATE KEY UPDATE counts it instead of failing.
-- duplicate_count only sees repetitions after the first save, not a notification sent twice before it.
CREATE TABLE notifications (
    order_id BIGINT UNSIGNED NOT NULL,
    attempts TINYINT UNSIGNED NOT NULL,
    duplicate_count INT UNSIGNED NOT NULL DEFAULT 0,
    sent_at DATETIME(6) NOT NULL,
    PRIMARY KEY (order_id)
) ENGINE=InnoDB;
