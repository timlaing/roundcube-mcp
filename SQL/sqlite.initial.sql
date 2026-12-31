-- roundcube_mcp schema (SQLite)
CREATE TABLE IF NOT EXISTS roundcube_mcp_schema (
    version integer NOT NULL
);

CREATE TABLE IF NOT EXISTS roundcube_mcp_clients (
    client_id text NOT NULL PRIMARY KEY,
    client_secret text,
    redirect_uri text NOT NULL,
    name text,
    is_confidential integer NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS roundcube_mcp_grants (
    id integer PRIMARY KEY AUTOINCREMENT,
    user_id text NOT NULL,
    client_id text NOT NULL,
    scopes text NOT NULL,
    allowed_folders text,
    hidden_folders text,
    enabled integer NOT NULL DEFAULT 1,
    created_at text NOT NULL,
    last_used_at text,
    UNIQUE (user_id, client_id)
);

CREATE TABLE IF NOT EXISTS roundcube_mcp_auth_codes (
    code_id text NOT NULL PRIMARY KEY,
    client_id text NOT NULL,
    user_id text NOT NULL,
    redirect_uri text NOT NULL,
    scopes text,
    expires_at text NOT NULL,
    code_challenge text,
    code_challenge_method text,
    revoked integer NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS roundcube_mcp_access_tokens (
    token_id text NOT NULL PRIMARY KEY,
    client_id text NOT NULL,
    user_id text,
    scopes text,
    expires_at text NOT NULL,
    revoked integer NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS roundcube_mcp_refresh_tokens (
    token_id text NOT NULL PRIMARY KEY,
    access_token_id text NOT NULL,
    client_id text NOT NULL,
    user_id text,
    expires_at text NOT NULL,
    revoked integer NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS roundcube_mcp_credentials (
    user_id text NOT NULL PRIMARY KEY,
    backend_user text NOT NULL,
    secret blob NOT NULL,
    nonce blob NOT NULL,
    key_version integer NOT NULL DEFAULT 1,
    created_at text NOT NULL,
    updated_at text NOT NULL
);

CREATE TABLE IF NOT EXISTS roundcube_mcp_client_backends (
    user_id text NOT NULL,
    client_id text NOT NULL,
    backend_user text NOT NULL,
    backend_host text DEFAULT NULL,
    secret blob NOT NULL,
    nonce blob NOT NULL,
    created_at text NOT NULL,
    updated_at text NOT NULL,
    PRIMARY KEY (user_id, client_id)
);

CREATE TABLE IF NOT EXISTS roundcube_mcp_activity (
    id integer PRIMARY KEY AUTOINCREMENT,
    user_id text NOT NULL,
    client_id text,
    action text NOT NULL,
    outcome text NOT NULL,
    created_at text NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_roundcube_mcp_activity_user_time
    ON roundcube_mcp_activity (user_id, created_at);
CREATE INDEX IF NOT EXISTS idx_roundcube_mcp_grants_client
    ON roundcube_mcp_grants (client_id);
CREATE INDEX IF NOT EXISTS idx_roundcube_mcp_activity_client
    ON roundcube_mcp_activity (client_id);
