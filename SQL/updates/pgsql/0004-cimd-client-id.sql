-- Widen client_id to hold HTTPS Client ID Metadata Document URLs (issue #57).
ALTER TABLE roundcube_mcp_grants ALTER COLUMN client_id TYPE varchar(512);
ALTER TABLE roundcube_mcp_auth_codes ALTER COLUMN client_id TYPE varchar(512);
ALTER TABLE roundcube_mcp_access_tokens ALTER COLUMN client_id TYPE varchar(512);
ALTER TABLE roundcube_mcp_refresh_tokens ALTER COLUMN client_id TYPE varchar(512);
ALTER TABLE roundcube_mcp_activity ALTER COLUMN client_id TYPE varchar(512);
