-- roundcube_mcp schema (MySQL/MariaDB)
--
-- Structure established by roadmap R03. Tables for grants/tokens (R04),
-- credentials/policy (R05) and activity (R06) are added by their owning
-- issues. Table names are rewritten with the Roundcube prefix by
-- rcube_db::exec_script().
--
-- Every statement must be idempotent: this file runs on each request until
-- the schema exists.

CREATE TABLE IF NOT EXISTS `roundcube_mcp_schema` (
    `version` int NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `roundcube_mcp_credentials` (
    `user_id` varchar(128) NOT NULL,
    `backend_user` varchar(255) NOT NULL,
    `secret` blob NOT NULL,
    `nonce` varbinary(24) NOT NULL,
    `key_version` int NOT NULL DEFAULT 1,
    `created_at` datetime NOT NULL,
    `updated_at` datetime NOT NULL,
    PRIMARY KEY (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `roundcube_mcp_credentials` (
    `user_id` varchar(128) NOT NULL,
    `backend_user` varchar(255) NOT NULL,
    `secret` blob NOT NULL,
    `nonce` varbinary(24) NOT NULL,
    `key_version` int NOT NULL DEFAULT 1,
    `created_at` datetime NOT NULL,
    `updated_at` datetime NOT NULL,
    PRIMARY KEY (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
