PRAGMA foreign_keys = ON;

CREATE TABLE IF NOT EXISTS user_preference (
    user_id INTEGER PRIMARY KEY REFERENCES "user"(id) ON DELETE CASCADE,
    locale TEXT NOT NULL DEFAULT 'fr' CHECK (locale IN ('fr', 'en')),
    notifications_enabled INTEGER NOT NULL DEFAULT 1
        CHECK (typeof(notifications_enabled) = 'integer' AND notifications_enabled IN (0, 1))
);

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
    email_verified_at TEXT,
    email_verify_token_hash TEXT UNIQUE,
    email_verify_expires_at TEXT,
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
    name TEXT NOT NULL UNIQUE
        CHECK (name IN ('Citadine', 'Berline', 'SUV', '4x4', 'Minibus', 'Utilitaire')),
    description TEXT,
    created_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now'))
);

CREATE TABLE IF NOT EXISTS product (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    category_id INTEGER NOT NULL,
    brand TEXT NOT NULL,
    model TEXT NOT NULL,
    year INTEGER
        CHECK (year IS NULL OR (typeof(year) = 'integer' AND year >= 1886)),
    seats INTEGER
        CHECK (seats IS NULL OR (typeof(seats) = 'integer' AND seats > 0)),
    transmission TEXT
        CHECK (transmission IS NULL OR transmission IN ('manuelle', 'automatique')),
    fuel TEXT
        CHECK (fuel IS NULL OR fuel IN ('essence', 'diesel', 'hybride', 'électrique')),
    doors INTEGER
        CHECK (doors IS NULL OR (typeof(doors) = 'integer' AND doors > 0)),
    luggage INTEGER
        CHECK (luggage IS NULL OR (typeof(luggage) = 'integer' AND luggage >= 0)),
    air_conditioning INTEGER
        CHECK (air_conditioning IS NULL OR
            (typeof(air_conditioning) = 'integer' AND air_conditioning IN (0, 1))),
    price_per_day INTEGER NOT NULL
        CHECK (typeof(price_per_day) = 'integer' AND price_per_day >= 0),
    deposit_amount INTEGER NOT NULL DEFAULT 0
        CHECK (typeof(deposit_amount) = 'integer' AND deposit_amount >= 0),
    image_path TEXT,
    status TEXT NOT NULL DEFAULT 'disponible'
        CHECK (status IN ('disponible', 'maintenance', 'hors_service')),
    plate_number TEXT NOT NULL UNIQUE,
    description TEXT,
    created_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
    supprime_le TEXT,
    FOREIGN KEY (category_id) REFERENCES category (id) ON DELETE RESTRICT
);

INSERT OR IGNORE INTO category (name) VALUES
    ('Citadine'),
    ('Berline'),
    ('SUV'),
    ('4x4'),
    ('Minibus'),
    ('Utilitaire');

CREATE TABLE IF NOT EXISTS "order" (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    reference TEXT NOT NULL UNIQUE,
    idempotency_key TEXT UNIQUE,
    customer_id INTEGER NOT NULL,
    status TEXT NOT NULL DEFAULT 'en_attente'
        CHECK (status IN ('en_attente', 'confirmee', 'en_cours', 'terminee', 'annulee')),
    pickup_date TEXT NOT NULL,
    return_date TEXT NOT NULL,
    pickup_location TEXT NOT NULL,
    return_location TEXT NOT NULL,
    ordered_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
    total_ariary INTEGER NOT NULL DEFAULT 0
        CHECK (typeof(total_ariary) = 'integer' AND total_ariary >= 0),
    supprime_le TEXT,
    customer_hidden_at TEXT,
    created_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
    updated_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
    CHECK (
        date(pickup_date) IS NOT NULL
        AND date(return_date) IS NOT NULL
        AND date(return_date) > date(pickup_date)
    ),
    CHECK (length(trim(pickup_location)) > 0),
    CHECK (length(trim(return_location)) > 0),
    FOREIGN KEY (customer_id) REFERENCES customer (id) ON DELETE RESTRICT
);

CREATE TABLE IF NOT EXISTS order_line (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    order_id INTEGER NOT NULL,
    product_id INTEGER NOT NULL,
    product_name_snapshot TEXT NOT NULL,
    quantity INTEGER NOT NULL
        CHECK (typeof(quantity) = 'integer' AND quantity > 0),
    unit_price_ariary INTEGER NOT NULL
        CHECK (typeof(unit_price_ariary) = 'integer' AND unit_price_ariary >= 0),
    released_at TEXT,
    created_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
    UNIQUE (order_id, product_id),
    FOREIGN KEY (order_id) REFERENCES "order" (id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES product (id) ON DELETE RESTRICT
);

CREATE TABLE IF NOT EXISTS rental_option (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL UNIQUE
        CHECK (name IN ('GPS', 'Conducteur supplémentaire', 'Chauffeur')),
    price_ariary INTEGER NOT NULL
        CHECK (typeof(price_ariary) = 'integer' AND price_ariary >= 0),
    billing_mode TEXT NOT NULL
        CHECK (billing_mode IN ('per_day', 'fixed'))
);

INSERT OR IGNORE INTO rental_option (name, price_ariary, billing_mode) VALUES
    ('GPS', 20000, 'per_day'),
    ('Conducteur supplémentaire', 40000, 'fixed'),
    ('Chauffeur', 100000, 'per_day');

CREATE TABLE IF NOT EXISTS order_line_rental_option (
    order_line_id INTEGER NOT NULL REFERENCES order_line (id) ON DELETE CASCADE,
    rental_option_id INTEGER NOT NULL REFERENCES rental_option (id) ON DELETE RESTRICT,
    PRIMARY KEY (order_line_id, rental_option_id)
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

CREATE TABLE IF NOT EXISTS order_status_history (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    order_id INTEGER NOT NULL REFERENCES "order" (id) ON DELETE CASCADE,
    old_status TEXT NOT NULL
        CHECK (old_status IN ('en_attente', 'confirmee', 'en_cours', 'terminee', 'annulee')),
    new_status TEXT NOT NULL
        CHECK (new_status IN ('en_attente', 'confirmee', 'en_cours', 'terminee', 'annulee')),
    changed_by_user_id INTEGER REFERENCES "user" (id) ON DELETE SET NULL,
    changed_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now'))
);

CREATE INDEX IF NOT EXISTS idx_order_status_history_order
    ON order_status_history (order_id, changed_at, id);

CREATE INDEX IF NOT EXISTS idx_product_category_status
    ON product (category_id, status, brand, model);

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

CREATE INDEX IF NOT EXISTS idx_order_line_rental_option
    ON order_line_rental_option (rental_option_id, order_line_id);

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
CREATE INDEX IF NOT EXISTS idx_order_live_date_id
    ON "order" (ordered_at DESC, id DESC) WHERE supprime_le IS NULL;
CREATE INDEX IF NOT EXISTS idx_audit_log_created ON audit_log (created_at DESC);

CREATE TRIGGER IF NOT EXISTS order_line_total_insert
AFTER INSERT ON order_line
BEGIN
    UPDATE "order"
    SET total_ariary = (SELECT total_ariary FROM order_totals WHERE order_id = NEW.order_id)
    WHERE id = NEW.order_id;
END;

CREATE TRIGGER IF NOT EXISTS order_line_total_update
AFTER UPDATE ON order_line
BEGIN
    UPDATE "order"
    SET total_ariary = (SELECT total_ariary FROM order_totals WHERE order_id = NEW.order_id)
    WHERE id = NEW.order_id;
    UPDATE "order"
    SET total_ariary = (SELECT total_ariary FROM order_totals WHERE order_id = OLD.order_id)
    WHERE id = OLD.order_id AND OLD.order_id <> NEW.order_id;
END;

CREATE TRIGGER IF NOT EXISTS order_line_total_delete
AFTER DELETE ON order_line
BEGIN
    UPDATE "order"
    SET total_ariary = (SELECT total_ariary FROM order_totals WHERE order_id = OLD.order_id)
    WHERE id = OLD.order_id;
END;

CREATE TRIGGER IF NOT EXISTS order_line_option_total_insert
AFTER INSERT ON order_line_rental_option
BEGIN
    UPDATE "order"
    SET total_ariary = (
        SELECT totals.total_ariary
        FROM order_totals AS totals
        JOIN order_line AS line ON line.order_id = totals.order_id
        WHERE line.id = NEW.order_line_id
    )
    WHERE id = (
        SELECT order_id FROM order_line WHERE id = NEW.order_line_id
    );
END;

CREATE TRIGGER IF NOT EXISTS order_line_option_total_update
AFTER UPDATE ON order_line_rental_option
BEGIN
    UPDATE "order"
    SET total_ariary = (
        SELECT total_ariary
        FROM order_totals
        WHERE order_id = (
            SELECT order_id FROM order_line WHERE id = OLD.order_line_id
        )
    )
    WHERE id = (
        SELECT order_id FROM order_line WHERE id = OLD.order_line_id
    );
    UPDATE "order"
    SET total_ariary = (
        SELECT totals.total_ariary
        FROM order_totals AS totals
        JOIN order_line AS line ON line.order_id = totals.order_id
        WHERE line.id = NEW.order_line_id
    )
    WHERE id = (
        SELECT order_id FROM order_line WHERE id = NEW.order_line_id
    );
END;

CREATE TRIGGER IF NOT EXISTS order_line_option_total_delete
AFTER DELETE ON order_line_rental_option
BEGIN
    UPDATE "order"
    SET total_ariary = (
        SELECT totals.total_ariary
        FROM order_totals AS totals
        JOIN order_line AS line ON line.order_id = totals.order_id
        WHERE line.id = OLD.order_line_id
    )
    WHERE id = (
        SELECT order_id FROM order_line WHERE id = OLD.order_line_id
    );
END;

CREATE TRIGGER IF NOT EXISTS order_dates_total_update
AFTER UPDATE OF pickup_date, return_date ON "order"
BEGIN
    UPDATE "order"
    SET total_ariary = (
        SELECT total_ariary FROM order_totals WHERE order_id = NEW.id
    )
    WHERE id = NEW.id;
END;

CREATE TRIGGER IF NOT EXISTS rental_option_total_update
AFTER UPDATE OF price_ariary, billing_mode ON rental_option
BEGIN
    UPDATE "order"
    SET total_ariary = (
        SELECT totals.total_ariary FROM order_totals AS totals WHERE totals.order_id = "order".id
    )
    WHERE id IN (
        SELECT line.order_id
        FROM order_line_rental_option AS selected
        JOIN order_line AS line ON line.id = selected.order_line_id
        WHERE selected.rental_option_id = NEW.id
    );
END;

CREATE VIEW IF NOT EXISTS order_totals AS
SELECT
    o.id AS order_id,
    COALESCE(SUM(
        COALESCE(
            ol.quantity * ol.unit_price_ariary
                * CAST(julianday(o.return_date) - julianday(o.pickup_date) AS INTEGER),
            0
        )
        + COALESCE(
            ol.quantity * (
                SELECT COALESCE(SUM(
                    CASE rental.billing_mode
                        WHEN 'per_day' THEN rental.price_ariary
                            * CAST(julianday(o.return_date) - julianday(o.pickup_date) AS INTEGER)
                        ELSE rental.price_ariary
                    END
                ), 0)
                FROM order_line_rental_option AS selected
                JOIN rental_option AS rental ON rental.id = selected.rental_option_id
                WHERE selected.order_line_id = ol.id
            ),
            0
        )
    ), 0) AS total_ariary
FROM "order" AS o
LEFT JOIN order_line AS ol ON ol.order_id = o.id
GROUP BY o.id;
