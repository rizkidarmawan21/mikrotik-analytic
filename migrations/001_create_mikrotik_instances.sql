CREATE TABLE IF NOT EXISTS mikrotik_instances (
    id BIGSERIAL PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    host VARCHAR(255) NOT NULL,
    port INTEGER NOT NULL DEFAULT 8728 CHECK (port > 0 AND port <= 65535),
    username VARCHAR(100) NOT NULL,
    password TEXT NOT NULL,
    use_ssl BOOLEAN NOT NULL DEFAULT false,
    is_active BOOLEAN NOT NULL DEFAULT true,
    is_default BOOLEAN NOT NULL DEFAULT false,
    last_status VARCHAR(20),
    last_message TEXT,
    last_checked_at TIMESTAMP,
    created_at TIMESTAMP NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMP NOT NULL DEFAULT NOW()
);

CREATE UNIQUE INDEX IF NOT EXISTS mikrotik_instances_single_default
    ON mikrotik_instances (is_default)
    WHERE is_default = true;

CREATE INDEX IF NOT EXISTS mikrotik_instances_active_idx
    ON mikrotik_instances (is_active);
