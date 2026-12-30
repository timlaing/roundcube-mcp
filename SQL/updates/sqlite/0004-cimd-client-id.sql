-- SQLite text columns have no length limit, so client_id already holds URLs.
-- Add indexes for URL client_id lookups on grants and activity (issue #57).
CREATE INDEX IF NOT EXISTS idx_roundcube_mcp_grants_client
    ON roundcube_mcp_grants (client_id);
CREATE INDEX IF NOT EXISTS idx_roundcube_mcp_activity_client
    ON roundcube_mcp_activity (client_id);
