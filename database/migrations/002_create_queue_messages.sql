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
