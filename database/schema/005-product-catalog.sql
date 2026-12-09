-- Additive candidate sandbox schema. No automatic publication or data backfill.
CREATE TABLE tm_products (
    sku VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    slug VARCHAR(120) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    name VARCHAR(200) NOT NULL,
    description TEXT NOT NULL,
    scent_notes VARCHAR(500) NOT NULL,
    size_ml SMALLINT UNSIGNED NOT NULL,
    price_minor INT UNSIGNED NOT NULL,
    collection_slug VARCHAR(120) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    featured TINYINT UNSIGNED NOT NULL DEFAULT 0,
    status ENUM('draft','active','hidden','archived') NOT NULL DEFAULT 'draft',
    version INT UNSIGNED NOT NULL DEFAULT 1,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    KEY ix_catalog_visible (status,collection_slug,sort_order,sku),
    CONSTRAINT fk_product_stock FOREIGN KEY (sku) REFERENCES tm_stock(sku),
    CONSTRAINT ck_product_price CHECK (price_minor BETWEEN 1 AND 1000000),
    CONSTRAINT ck_product_size CHECK (size_ml BETWEEN 1 AND 5000),
    CONSTRAINT ck_product_featured CHECK (featured IN (0,1)),
    CONSTRAINT ck_product_version CHECK (version>=1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE tm_catalog_audit (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    sku VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    actor_key VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    action ENUM('created','edited','published','hidden','archived','restored','stock_adjusted','duplicated') NOT NULL,
    old_version INT UNSIGNED NULL,
    new_version INT UNSIGNED NOT NULL,
    old_status ENUM('draft','active','hidden','archived') NULL,
    new_status ENUM('draft','active','hidden','archived') NOT NULL,
    old_on_hand INT UNSIGNED NULL,
    new_on_hand INT UNSIGNED NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    KEY ix_catalog_audit_sku (sku,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
