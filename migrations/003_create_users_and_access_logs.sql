CREATE TABLE IF NOT EXISTS dashboard_users (
    id BIGSERIAL PRIMARY KEY,
    username VARCHAR(100) NOT NULL UNIQUE,
    password_hash TEXT NOT NULL,
    is_active BOOLEAN NOT NULL DEFAULT true,
    last_login_at TIMESTAMP,
    created_at TIMESTAMP NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMP NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS user_access_logs (
    id BIGSERIAL PRIMARY KEY,
    user_id BIGINT REFERENCES dashboard_users(id) ON DELETE SET NULL,
    username VARCHAR(100),
    event VARCHAR(60) NOT NULL,
    method VARCHAR(10),
    path TEXT,
    ip_address VARCHAR(64),
    user_agent TEXT,
    metadata JSONB,
    created_at TIMESTAMP NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS user_access_logs_user_id_idx
    ON user_access_logs (user_id);

CREATE INDEX IF NOT EXISTS user_access_logs_event_created_idx
    ON user_access_logs (event, created_at DESC);
