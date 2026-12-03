-- Stage 8: notification attempt and retry metadata.
-- Back up the database, then run once in blaze_bakery.

ALTER TABLE notification_logs
    ADD COLUMN attempt_count INT NOT NULL DEFAULT 1 AFTER sent_at,
    ADD COLUMN last_attempt_at TIMESTAMP NULL DEFAULT NULL AFTER attempt_count;
