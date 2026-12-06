-- Additive sandbox migration. Old fulfillment work is not authorized for dispatch.
ALTER TABLE tm_fulfillment_outbox
    ADD COLUMN generation CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    ADD KEY ix_fulfillment_generation (generation,status);
