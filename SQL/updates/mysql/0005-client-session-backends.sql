-- Per-(user, client) backend credentials derived from OAuth consent session.
CREATE TABLE IF NOT EXISTS `roundcube_mcp_client_backends` (
    `user_id` varchar(128) NOT NULL,
    `client_id` varchar(512) COLLATE utf8mb4_bin NOT NULL,
    `backend_user` varchar(255) NOT NULL,
    `backend_host` varchar(255) DEFAULT NULL,
    `secret` blob NOT NULL,
    `nonce` varbinary(64) NOT NULL,
    `created_at` datetime NOT NULL,
    `updated_at` datetime NOT NULL,
    PRIMARY KEY (`user_id`,`client_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
