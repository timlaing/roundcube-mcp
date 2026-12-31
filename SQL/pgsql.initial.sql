-- roundcube_mcp schema (PostgreSQL)
CREATE TABLE IF NOT EXISTS roundcube_mcp_schema (
    version integer NOT NULL
);

CREATE TABLE IF NOT EXISTS roundcube_mcp_clients (
    client_id varchar(100) NOT NULL PRIMARY KEY,
    client_secret varchar(255),
    redirect_uri text NOT NULL,
    name varchar(255),
    is_confidential smallint NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS roundcube_mcp_grants (
    id serial PRIMARY KEY,
    user_id varchar(128) NOT NULL,
    client_id varchar(512) NOT NULL,
    scopes text NOT NULL,
    allowed_folders text,
    hidden_folders text,
    enabled smallint NOT NULL DEFAULT 1,
    created_at timestamp NOT NULL,
    last_used_at timestamp,
    UNIQUE (user_id, client_id)
);

CREATE TABLE IF NOT EXISTS roundcube_mcp_auth_codes (
    code_id varchar(255) NOT NULL PRIMARY KEY,
    client_id varchar(512) NOT NULL,
    user_id varchar(128) NOT NULL,
    redirect_uri text NOT NULL,
    scopes text,
    expires_at timestamp NOT NULL,
    code_challenge varchar(255),
    code_challenge_method varchar(10),
    revoked smallint NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS roundcube_mcp_access_tokens (
    token_id varchar(255) NOT NULL PRIMARY KEY,
    client_id varchar(512) NOT NULL,
    user_id varchar(128),
    scopes text,
    expires_at timestamp NOT NULL,
    revoked smallint NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS roundcube_mcp_refresh_tokens (
    token_id varchar(255) NOT NULL PRIMARY KEY,
    access_token_id varchar(255) NOT NULL,
    client_id varchar(512) NOT NULL,
    user_id varchar(128),
    expires_at timestamp NOT NULL,
    revoked smallint NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS roundcube_mcp_credentials (
    user_id varchar(128) NOT NULL PRIMARY KEY,
    backend_user varchar(255) NOT NULL,
    secret bytea NOT NULL,
    nonce bytea NOT NULL,
    key_version integer NOT NULL DEFAULT 1,
    created_at timestamp NOT NULL,
    updated_at timestamp NOT NULL
);

CREATE TABLE IF NOT EXISTS roundcube_mcp_client_backends (
    user_id varchar(128) NOT NULL,
    client_id varchar(512) NOT NULL,
    backend_user varchar(255) NOT NULL,
    backend_host varchar(255) DEFAULT NULL,
    secret bytea NOT NULL,
    nonce bytea NOT NULL,
    created_at timestamp NOT NULL,
    updated_at timestamp NOT NULL,
    PRIMARY KEY (user_id, client_id)
);

CREATE TABLE IF NOT EXISTS roundcube_mcp_activity (
    id serial PRIMARY KEY,
    user_id varchar(128) NOT NULL,
    client_id varchar(512),
    action varchar(64) NOT NULL,
    outcome varchar(32) NOT NULL,
    created_at timestamp NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_roundcube_mcp_activity_user_time
    ON roundcube_mcp_activity (user_id, created_at);
