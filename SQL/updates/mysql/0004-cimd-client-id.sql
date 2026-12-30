-- Widen client_id to hold HTTPS Client ID Metadata Document URLs (issue #57).
-- Binary collation keeps case-variant URL client_ids distinct in consent checks.
ALTER TABLE `roundcube_mcp_clients` MODIFY `client_id` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL;
ALTER TABLE `roundcube_mcp_grants` MODIFY `client_id` varchar(512) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL;
ALTER TABLE `roundcube_mcp_auth_codes` MODIFY `client_id` varchar(512) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL;
ALTER TABLE `roundcube_mcp_access_tokens` MODIFY `client_id` varchar(512) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL;
ALTER TABLE `roundcube_mcp_refresh_tokens` MODIFY `client_id` varchar(512) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL;
ALTER TABLE `roundcube_mcp_activity` MODIFY `client_id` varchar(512) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL;
