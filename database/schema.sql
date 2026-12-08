PRAGMA foreign_keys = ON;

CREATE TABLE IF NOT EXISTS "user" (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    display_name TEXT NOT NULL,
    email TEXT NOT NULL UNIQUE,
    password_hash TEXT NOT NULL,
    role TEXT NOT NULL DEFAULT 'utilisateur'
        CHECK (role IN ('visiteur', 'utilisateur', 'gestionnaire', 'administrateur')),
    is_active INTEGER NOT NULL DEFAULT 1
        CHECK (typeof(is_active) = 'integer' AND is_active IN (0, 1)),
    must_change_password INTEGER NOT NULL DEFAULT 0
        CHECK (typeof(must_change_password) = 'integer' AND must_change_password IN (0, 1)),
    session_version INTEGER NOT NULL DEFAULT 0
        CHECK (typeof(session_version) = 'integer' AND session_version >= 0),
    locale TEXT NOT NULL DEFAULT 'fr'
        CHECK (locale IN ('fr', 'en')),
    pending_email TEXT,
    email_change_token_hash TEXT UNIQUE,
    email_change_expires_at TEXT,
    password_reset_token_hash TEXT UNIQUE,
    password_reset_expires_at TEXT,
    created_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now'))
);

CREATE TABLE IF NOT EXISTS auth_login_attempt (
    bucket_key TEXT PRIMARY KEY,
    failed_attempts INTEGER NOT NULL CHECK (failed_attempts >= 0),
    window_started_at INTEGER NOT NULL,
    blocked_until INTEGER
);

CREATE TABLE IF NOT EXISTS password_reset_request (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL UNIQUE REFERENCES "user" (id) ON DELETE CASCADE,
    requested_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
    status TEXT NOT NULL DEFAULT 'pending'
        CHECK (status IN ('pending', 'processing'))
);

CREATE TABLE IF NOT EXISTS customer (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    email TEXT,
    phone TEXT,
    address TEXT,
    created_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
    user_id INTEGER REFERENCES "user" (id) ON DELETE SET NULL,
    supprime_le TEXT
);

CREATE TABLE IF NOT EXISTS category (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL UNIQUE,
    description TEXT,
    created_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now'))
);

CREATE TABLE IF NOT EXISTS product (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    category_id INTEGER NOT NULL,
    sku TEXT NOT NULL UNIQUE,
    name TEXT NOT NULL,
    description TEXT,
    price_cents INTEGER NOT NULL
        CHECK (typeof(price_cents) = 'integer' AND price_cents >= 0),
    is_active INTEGER NOT NULL DEFAULT 1
        CHECK (typeof(is_active) = 'integer' AND is_active IN (0, 1)),
    created_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
    supprime_le TEXT,
    FOREIGN KEY (category_id) REFERENCES category (id) ON DELETE RESTRICT
);

CREATE TABLE IF NOT EXISTS "order" (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    reference TEXT NOT NULL UNIQUE,
    customer_id INTEGER NOT NULL,
    status TEXT NOT NULL DEFAULT 'pending'
        CHECK (status IN ('pending', 'confirmed', 'processing', 'shipped', 'delivered', 'cancelled')),
    ordered_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
    total_cents INTEGER NOT NULL DEFAULT 0
        CHECK (typeof(total_cents) = 'integer' AND total_cents >= 0),
    supprime_le TEXT,
    created_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
    updated_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
    FOREIGN KEY (customer_id) REFERENCES customer (id) ON DELETE RESTRICT
);

CREATE TABLE IF NOT EXISTS order_line (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    order_id INTEGER NOT NULL,
    product_id INTEGER NOT NULL,
    product_name_snapshot TEXT NOT NULL,
    quantity INTEGER NOT NULL
        CHECK (typeof(quantity) = 'integer' AND quantity > 0),
    unit_price_cents INTEGER NOT NULL
        CHECK (typeof(unit_price_cents) = 'integer' AND unit_price_cents >= 0),
    created_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
    UNIQUE (order_id, product_id),
    FOREIGN KEY (order_id) REFERENCES "order" (id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES product (id) ON DELETE RESTRICT
);

CREATE TABLE IF NOT EXISTS audit_log (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    actor_id INTEGER REFERENCES "user" (id) ON DELETE SET NULL,
    entity_type TEXT NOT NULL,
    entity_id INTEGER NOT NULL,
    action TEXT NOT NULL,
    details TEXT,
    created_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now'))
);

CREATE INDEX IF NOT EXISTS idx_product_category_active
    ON product (category_id, is_active, name);

CREATE INDEX IF NOT EXISTS idx_order_customer_date
    ON "order" (customer_id, ordered_at DESC, id DESC);

CREATE INDEX IF NOT EXISTS idx_order_status_date
    ON "order" (status, ordered_at DESC, id DESC);

CREATE INDEX IF NOT EXISTS idx_order_date
    ON "order" (ordered_at DESC, id DESC);

CREATE INDEX IF NOT EXISTS idx_order_line_order
    ON order_line (order_id, id);

CREATE INDEX IF NOT EXISTS idx_order_line_product
    ON order_line (product_id);

CREATE INDEX IF NOT EXISTS idx_customer_user ON customer (user_id);
CREATE UNIQUE INDEX IF NOT EXISTS idx_user_pending_email_unique
    ON "user" (pending_email) WHERE pending_email IS NOT NULL;
CREATE UNIQUE INDEX IF NOT EXISTS idx_user_password_reset_token_unique
    ON "user" (password_reset_token_hash) WHERE password_reset_token_hash IS NOT NULL;
CREATE INDEX IF NOT EXISTS idx_customer_deleted ON customer (supprime_le);
CREATE INDEX IF NOT EXISTS idx_customer_live_by_user
    ON customer (user_id, id) WHERE supprime_le IS NULL;
CREATE INDEX IF NOT EXISTS idx_product_deleted ON product (supprime_le);
CREATE INDEX IF NOT EXISTS idx_order_deleted ON "order" (supprime_le);
CREATE INDEX IF NOT EXISTS idx_order_active_date
    ON "order" (ordered_at DESC, customer_id) WHERE supprime_le IS NULL;
CREATE INDEX IF NOT EXISTS idx_audit_log_created ON audit_log (created_at DESC);

CREATE TRIGGER IF NOT EXISTS order_line_total_insert
AFTER INSERT ON order_line
BEGIN
    UPDATE "order" SET total_cents = (
        SELECT COALESCE(SUM(quantity * unit_price_cents), 0)
        FROM order_line WHERE order_id = NEW.order_id
    ) WHERE id = NEW.order_id;
END;

CREATE TRIGGER IF NOT EXISTS order_line_total_update
AFTER UPDATE ON order_line
BEGIN
    UPDATE "order" SET total_cents = (
        SELECT COALESCE(SUM(quantity * unit_price_cents), 0)
        FROM order_line WHERE order_id = NEW.order_id
    ) WHERE id = NEW.order_id;
    UPDATE "order" SET total_cents = (
        SELECT COALESCE(SUM(quantity * unit_price_cents), 0)
        FROM order_line WHERE order_id = OLD.order_id
    ) WHERE id = OLD.order_id AND OLD.order_id <> NEW.order_id;
END;

CREATE TRIGGER IF NOT EXISTS order_line_total_delete
AFTER DELETE ON order_line
BEGIN
    UPDATE "order" SET total_cents = (
        SELECT COALESCE(SUM(quantity * unit_price_cents), 0)
        FROM order_line WHERE order_id = OLD.order_id
    ) WHERE id = OLD.order_id;
END;

CREATE VIEW IF NOT EXISTS order_totals AS
SELECT
    o.id AS order_id,
    COALESCE(SUM(ol.quantity * ol.unit_price_cents), 0) AS total_cents
FROM "order" AS o
LEFT JOIN order_line AS ol ON ol.order_id = o.id
GROUP BY o.id;
