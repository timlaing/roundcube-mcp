-- Per-(user, client) backend credentials derived from OAuth consent session.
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
