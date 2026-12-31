-- Per-(user, client) backend credentials derived from OAuth consent session.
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
