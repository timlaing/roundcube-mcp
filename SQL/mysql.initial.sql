-- roundcube_mcp schema (MySQL/MariaDB)
CREATE TABLE IF NOT EXISTS `roundcube_mcp_schema` (
    `version` int NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `roundcube_mcp_clients` (
    `client_id` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    `client_secret` varchar(255) DEFAULT NULL,
    `redirect_uri` text NOT NULL,
    `name` varchar(255) DEFAULT NULL,
    `is_confidential` tinyint(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (`client_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `roundcube_mcp_grants` (
    `id` int NOT NULL AUTO_INCREMENT,
    `user_id` varchar(128) NOT NULL,
    `client_id` varchar(512) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    `scopes` text NOT NULL,
    `allowed_folders` text,
    `hidden_folders` text,
    `enabled` tinyint(1) NOT NULL DEFAULT 1,
    `created_at` datetime NOT NULL,
    `last_used_at` datetime DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_user_client` (`user_id`,`client_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `roundcube_mcp_auth_codes` (
    `code_id` varchar(255) NOT NULL,
    `client_id` varchar(512) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    `user_id` varchar(128) NOT NULL,
    `redirect_uri` text NOT NULL,
    `scopes` text,
    `expires_at` datetime NOT NULL,
    `code_challenge` varchar(255) DEFAULT NULL,
    `code_challenge_method` varchar(10) DEFAULT NULL,
    `revoked` tinyint(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (`code_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `roundcube_mcp_access_tokens` (
    `token_id` varchar(255) NOT NULL,
    `client_id` varchar(512) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    `user_id` varchar(128) DEFAULT NULL,
    `scopes` text,
    `expires_at` datetime NOT NULL,
    `revoked` tinyint(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (`token_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `roundcube_mcp_refresh_tokens` (
    `token_id` varchar(255) NOT NULL,
    `access_token_id` varchar(255) NOT NULL,
    `client_id` varchar(512) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    `user_id` varchar(128) DEFAULT NULL,
    `expires_at` datetime NOT NULL,
    `revoked` tinyint(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (`token_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `roundcube_mcp_credentials` (
    `user_id` varchar(128) NOT NULL,
    `backend_user` varchar(255) NOT NULL,
    `secret` blob NOT NULL,
    `nonce` varbinary(64) NOT NULL,
    `key_version` int NOT NULL DEFAULT 1,
    `created_at` datetime NOT NULL,
    `updated_at` datetime NOT NULL,
    PRIMARY KEY (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

CREATE TABLE IF NOT EXISTS `roundcube_mcp_activity` (
    `id` int NOT NULL AUTO_INCREMENT,
    `user_id` varchar(128) NOT NULL,
    `client_id` varchar(512) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL,
    `action` varchar(64) NOT NULL,
    `outcome` varchar(32) NOT NULL,
    `created_at` datetime NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_user_time` (`user_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
