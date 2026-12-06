-- Additive sandbox migration. Historical attempts deliberately have no generation.
-- Never backfill a current installation generation into existing attempts.
ALTER TABLE tm_payment_attempts
    ADD COLUMN generation CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    ADD KEY ix_attempt_order (order_id);
