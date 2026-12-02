-- Campus Community Marketplace: SQLite schema.
-- The app runs this file every time it opens the database. Every statement uses
-- IF NOT EXISTS, so running it again never changes existing data.
-- docs/ER_DIAGRAM.md shows these tables as an ER diagram.

PRAGMA foreign_keys = ON;

CREATE TABLE IF NOT EXISTS users (
    id            TEXT PRIMARY KEY,                     -- usr_ + random hex
    name          TEXT NOT NULL CHECK (length(name) BETWEEN 1 AND 80),
    email         TEXT NOT NULL UNIQUE COLLATE NOCASE,  -- sign-ups require an @scu.edu address
    password_hash TEXT NOT NULL DEFAULT '',             -- empty for sample users, so nobody can sign in as them
    residence     TEXT NOT NULL DEFAULT '',
    bio           TEXT NOT NULL DEFAULT '',
    created_at    TEXT NOT NULL,
    updated_at    TEXT
);

CREATE TABLE IF NOT EXISTS listings (
    id              TEXT PRIMARY KEY,                   -- lst_ + random hex
    owner_id        TEXT NOT NULL REFERENCES users (id) ON DELETE CASCADE,
    name            TEXT NOT NULL,
    description     TEXT NOT NULL,
    price           REAL NOT NULL CHECK (price >= 0 AND price <= 100000),
    category        TEXT NOT NULL CHECK (category IN ('Furniture', 'Appliances', 'Electronics', 'Clothing', 'School supplies', 'Other')),
    category_detail TEXT NOT NULL DEFAULT '',           -- the seller's own category name when category is Other
    condition       TEXT NOT NULL CHECK (condition IN ('Like new', 'Good', 'Fair', 'Well loved')),
    location        TEXT NOT NULL,                      -- pickup location
    status          TEXT NOT NULL DEFAULT 'available' CHECK (status IN ('available', 'sold')),
    created_at      TEXT NOT NULL,
    updated_at      TEXT
);

CREATE TABLE IF NOT EXISTS user_avatars (
    user_id TEXT PRIMARY KEY REFERENCES users (id) ON DELETE CASCADE,
    image TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS email_verifications (
    user_id TEXT PRIMARY KEY REFERENCES users (id) ON DELETE CASCADE,
    token_hash TEXT UNIQUE,
    sent_at BIGINT NOT NULL,
    expires_at BIGINT NOT NULL,
    email_verified_at BIGINT,
    CHECK ((token_hash IS NULL) = (email_verified_at IS NOT NULL))
);

CREATE TABLE IF NOT EXISTS post_map_points (
    post_id TEXT NOT NULL,
    post_type TEXT NOT NULL CHECK (post_type IN ('listings', 'help')),
    pickup_lat REAL NOT NULL CHECK (pickup_lat BETWEEN -90 AND 90),
    pickup_lng REAL NOT NULL CHECK (pickup_lng BETWEEN -180 AND 180),
    dropoff_lat REAL CHECK (dropoff_lat BETWEEN -90 AND 90),
    dropoff_lng REAL CHECK (dropoff_lng BETWEEN -180 AND 180),
    PRIMARY KEY (post_id, post_type),
    CHECK ((dropoff_lat IS NULL) = (dropoff_lng IS NULL))
);

CREATE TABLE IF NOT EXISTS listing_photos (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    listing_id TEXT NOT NULL REFERENCES listings (id) ON DELETE CASCADE,
    position   INTEGER NOT NULL CHECK (position BETWEEN 0 AND 3),  -- display order, up to four photos
    photo      TEXT NOT NULL,                                       -- asset path or base64 data URL
    UNIQUE (listing_id, position)
);

CREATE TABLE IF NOT EXISTS help_posts (
    id            TEXT PRIMARY KEY,                     -- hlp_ + random hex
    owner_id      TEXT NOT NULL REFERENCES users (id) ON DELETE CASCADE,
    title         TEXT NOT NULL,
    type          TEXT NOT NULL CHECK (type IN ('Delivery', 'Moving & lifting', 'Hauling', 'Driving')),
    from_location TEXT NOT NULL,                        -- pickup location
    to_location   TEXT NOT NULL,                        -- drop-off location
    date          TEXT NOT NULL,                        -- YYYY-MM-DD
    time          TEXT NOT NULL,                        -- HH:MM
    offer         REAL NOT NULL CHECK (offer >= 1 AND offer <= 10000),
    details       TEXT NOT NULL,
    status        TEXT NOT NULL DEFAULT 'open' CHECK (status IN ('open', 'closed')),
    created_at    TEXT NOT NULL,
    updated_at    TEXT
);

CREATE TABLE IF NOT EXISTS help_post_photos (
    help_post_id TEXT PRIMARY KEY REFERENCES help_posts (id) ON DELETE CASCADE,
    photo TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS post_estimates (
    post_id TEXT NOT NULL,
    post_type TEXT NOT NULL CHECK (post_type IN ('listings', 'help')),
    weight_lb REAL CHECK (weight_lb > 0 AND weight_lb <= 10000),
    duration_minutes INTEGER CHECK (duration_minutes > 0 AND duration_minutes <= 10080),
    PRIMARY KEY (post_id, post_type)
);

-- A conversation is about exactly one listing or one help post. When that post is
-- removed, the link becomes NULL and post_title keeps the conversation readable.
CREATE TABLE IF NOT EXISTS conversations (
    id               TEXT PRIMARY KEY,                  -- cnv_ + random hex
    post_type        TEXT NOT NULL CHECK (post_type IN ('listing', 'help')),
    listing_id       TEXT REFERENCES listings (id) ON DELETE SET NULL,
    help_post_id     TEXT REFERENCES help_posts (id) ON DELETE SET NULL,
    post_title       TEXT NOT NULL,
    owner_id         TEXT NOT NULL REFERENCES users (id) ON DELETE CASCADE,  -- post owner
    responder_id     TEXT NOT NULL REFERENCES users (id) ON DELETE CASCADE,  -- buyer or mover
    pickup_location  TEXT NOT NULL DEFAULT '',
    dropoff_location TEXT NOT NULL DEFAULT '',
    created_at       TEXT NOT NULL,
    updated_at       TEXT NOT NULL,
    CHECK (listing_id IS NULL OR help_post_id IS NULL),
    CHECK (post_type = 'listing' OR listing_id IS NULL),
    CHECK (post_type = 'help' OR help_post_id IS NULL),
    CHECK (owner_id <> responder_id)
);

CREATE TABLE IF NOT EXISTS messages (
    id              TEXT PRIMARY KEY,                   -- msg_ + random hex
    conversation_id TEXT NOT NULL REFERENCES conversations (id) ON DELETE CASCADE,
    sender_id       TEXT NOT NULL REFERENCES users (id) ON DELETE CASCADE,
    body            TEXT NOT NULL CHECK (length(body) BETWEEN 1 AND 1000),
    created_at      TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS mover_ratings (
    conversation_id TEXT PRIMARY KEY REFERENCES conversations (id) ON DELETE CASCADE,
    customer_id TEXT NOT NULL REFERENCES users (id) ON DELETE CASCADE,
    mover_id TEXT NOT NULL REFERENCES users (id) ON DELETE CASCADE,
    stars INTEGER NOT NULL CHECK (stars BETWEEN 1 AND 5),
    created_at TEXT NOT NULL,
    CHECK (customer_id <> mover_id)
);

CREATE TABLE IF NOT EXISTS reservations (
    id TEXT PRIMARY KEY,
    listing_id TEXT REFERENCES listings (id) ON DELETE SET NULL,
    listing_name TEXT NOT NULL,
    seller_id TEXT NOT NULL REFERENCES users (id) ON DELETE CASCADE,
    buyer_id TEXT NOT NULL REFERENCES users (id) ON DELETE CASCADE,
    status TEXT NOT NULL CHECK (status IN ('active', 'cancelled', 'completed')),
    created_at TEXT NOT NULL,
    updated_at TEXT NOT NULL,
    CHECK (seller_id <> buyer_id)
);

CREATE UNIQUE INDEX IF NOT EXISTS idx_one_active_reservation ON reservations (listing_id) WHERE status = 'active';

CREATE TABLE IF NOT EXISTS seller_ratings (
    reservation_id TEXT PRIMARY KEY REFERENCES reservations (id) ON DELETE CASCADE,
    seller_id TEXT NOT NULL REFERENCES users (id) ON DELETE CASCADE,
    buyer_id TEXT NOT NULL REFERENCES users (id) ON DELETE CASCADE,
    stars INTEGER NOT NULL CHECK (stars BETWEEN 1 AND 5),
    created_at TEXT NOT NULL,
    CHECK (seller_id <> buyer_id)
);

CREATE INDEX IF NOT EXISTS idx_listings_owner ON listings (owner_id);
CREATE INDEX IF NOT EXISTS idx_help_posts_owner ON help_posts (owner_id);
CREATE INDEX IF NOT EXISTS idx_conversations_owner ON conversations (owner_id);
CREATE INDEX IF NOT EXISTS idx_conversations_responder ON conversations (responder_id);
CREATE INDEX IF NOT EXISTS idx_messages_conversation ON messages (conversation_id);
