-- roundcube_mcp schema (PostgreSQL)
--
-- Structure established by roadmap R03. Tables for grants/tokens (R04),
-- credentials/policy (R05) and activity (R06) are added by their owning
-- issues. Table names are rewritten with the Roundcube prefix by
-- rcube_db::exec_script().
--
-- Every statement must be idempotent: this file runs on each request until
-- the schema exists.

CREATE TABLE IF NOT EXISTS roundcube_mcp_schema (
    version integer NOT NULL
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

CREATE TABLE IF NOT EXISTS roundcube_mcp_credentials (
    user_id varchar(128) NOT NULL PRIMARY KEY,
    backend_user varchar(255) NOT NULL,
    secret bytea NOT NULL,
    nonce bytea NOT NULL,
    key_version integer NOT NULL DEFAULT 1,
    created_at timestamp NOT NULL,
    updated_at timestamp NOT NULL
);
