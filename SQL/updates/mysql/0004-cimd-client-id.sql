-- Widen client_id to hold HTTPS Client ID Metadata Document URLs (issue #57).
ALTER TABLE `roundcube_mcp_grants` MODIFY `client_id` varchar(512) NOT NULL;
ALTER TABLE `roundcube_mcp_auth_codes` MODIFY `client_id` varchar(512) NOT NULL;
ALTER TABLE `roundcube_mcp_access_tokens` MODIFY `client_id` varchar(512) NOT NULL;
ALTER TABLE `roundcube_mcp_refresh_tokens` MODIFY `client_id` varchar(512) NOT NULL;
ALTER TABLE `roundcube_mcp_activity` MODIFY `client_id` varchar(512) DEFAULT NULL;
