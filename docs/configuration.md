# Configuration

All keys below are active and documented in `config.inc.php.dist` with safe defaults.

All plugin settings use the `roundcube_mcp_` prefix. Roundcube keeps ownership
of IMAP/SMTP hosts, TLS, database DSN, address books and login/MFA settings.

| Key                                        | Default                  | Meaning                                    |
| ------------------------------------------ | ------------------------ | ------------------------------------------ |
| `roundcube_mcp_enabled`                    | `false`                  | Admin kill switch; plugin inert until true |
| `roundcube_mcp_public_base_url`            | empty                    | Required HTTPS origin/path in production   |
| `roundcube_mcp_read_only`                  | `false`                  | Deny all writes/sends even with old grants |
| `roundcube_mcp_allow_send`                 | `true`                   | Independent sending control                |
| `roundcube_mcp_allow_attachments`          | `false`                  | Attachment extraction/download             |
| `roundcube_mcp_allow_contacts`             | `true`                   | Contacts tools (scoped separately)         |
| `roundcube_mcp_allow_calendar`             | `true`                   | Calendar tools (native plugin required)    |
| `roundcube_mcp_allow_contacts_directory`   | `true`                   | Additional address-book lookup             |
| `roundcube_mcp_allow_cimd`                 | `true`                   | Allow Client ID Metadata Document URLs     |
| `roundcube_mcp_cimd_cache_ttl`             | `300`                    | CIMD cache bound in seconds (0–3600)       |
| `roundcube_mcp_credential_key_file`        | empty                    | Protected key file outside web root        |
| `roundcube_mcp_oauth_key_dir`              | empty                    | Dedicated OAuth key material               |
| `roundcube_mcp_access_token_ttl`           | `900`                    | Seconds                                    |
| `roundcube_mcp_refresh_token_ttl`          | `2592000`                | 30 days, rotated                           |
| `roundcube_mcp_authorization_code_ttl`     | `120`                    | Single use, S256 PKCE                      |
| `roundcube_mcp_allowed_scopes`             | all scopes               | Admin ceiling, never auto-granted          |
| `roundcube_mcp_default_folders`            | empty                    | Blank permits all folders (minus hidden)   |
| `roundcube_mcp_hidden_folders`             | empty                    | Admin deny list, cannot be overridden      |
| `roundcube_mcp_hidden_calendars`           | empty                    | Admin deny list, cannot be overridden      |
| `roundcube_mcp_hidden_address_books`       | empty                    | Admin deny list, cannot be overridden      |
| `roundcube_mcp_send_limit_per_hour`        | `10`                     | Per-user across clients; zero denies       |
| `roundcube_mcp_page_size_default` / `_max` | `25` / `100`             | Response bounds                            |
| `roundcube_mcp_max_batch_messages`         | `25`                     | Mutation bound                             |
| `roundcube_mcp_max_body_bytes`             | `262144`                 | Visible truncation                         |
| `roundcube_mcp_max_attachment_bytes`       | `5242880`                | Conservative default                       |
| `roundcube_mcp_max_attachment_text_bytes`  | `131072`                 | Text extraction bound                      |
| `roundcube_mcp_text_attachment_types`      | `text/plain`, `text/csv` | Allowlist                                  |
| `roundcube_mcp_max_request_bytes`          | `1048576`                | Input cap                                  |
| `roundcube_mcp_request_timeout_seconds`    | `30`                     | Operation bound                            |
| `roundcube_mcp_audit_retention_days`       | `90`                     | Activity retention                         |
| `roundcube_mcp_trusted_proxies`            | empty                    | Explicit allowlist only                    |

`roundcube_mcp_public_base_url` must be a valid HTTPS origin with an optional
path. It determines the RFC 9728 protected-resource metadata URL, the RFC 8414
issuer and well-known authorization-server URL, and the `resource_metadata`
value in 401 `WWW-Authenticate` challenges. Invalid or missing values fail
closed. Secrets come from the environment or a permission-restricted file
outside the web root, never from the committed sample.
