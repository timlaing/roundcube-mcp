# Tool reference

!!! warning "Pre-v1 preview - all 26 definitions registered"
All 26 tools below are registered with the MCP SDK and dispatched through the
central scope/folder policy layer to native Roundcube adapters (R07-R11).
This is a pre-v1 preview: end-to-end client verification, full platform matrix
and the mandatory release review gate are tracked in R14/R15. Returned mail is
untrusted content.

| Tool                      | Key input                                                  | Operation                                           | Permission                      |
| ------------------------- | ---------------------------------------------------------- | --------------------------------------------------- | ------------------------------- |
| `list_folders`            | cursor, limit                                              | Allowed folder IDs, names, special-use role         | `folders.read`                  |
| `get_folder_status`       | folder_id                                                  | Allowed folder counts/status                        | `folders.read`                  |
| `list_messages`           | folder_id, cursor, limit, unread                           | Paginated sanitized headers                         | `mail.read`                     |
| `search_messages`         | folders, from/to, subject, text, date range, flags, cursor | Bounded matching headers; no hidden folders         | `mail.read`                     |
| `get_message`             | message_id, body option                                    | Headers, normalized plain text, attachment metadata | `mail.read`                     |
| `get_thread`              | message_id, cursor                                         | Permitted related messages, best effort             | `mail.read`                     |
| `list_attachments`        | message_id                                                 | Part IDs, filename, MIME, size                      | `mail.read`                     |
| `extract_attachment_text` | message_id, part_id                                        | Bounded text for allowlisted types                  | `mail.read` + attachment enable |
| `download_attachment`     | message_id, part_id                                        | Authenticated protected download                    | `mail.read` + attachment enable |
| `list_identities`         | none                                                       | Available sender identities                         | `mail.read` or `mail.write`     |
| `create_draft`            | identity, to/cc/bcc, subject, text                         | Saved ordinary IMAP draft                           | `mail.write`                    |
| `reply_draft`             | message_id, reply_all, text, identity                      | Threaded draft                                      | `mail.write` + `mail.read`      |
| `forward_draft`           | message_id, to, text, identity                             | Forward draft                                       | `mail.write` + `mail.read`      |
| `update_draft`            | draft_id, permitted fields                                 | Updated draft or conflict error                     | `mail.write`                    |
| `send_draft`              | draft_id                                                   | Submission status; no retry when ambiguous          | `mail.send` + `mail.write`      |
| `set_message_flags`       | bounded message_ids, add/remove                            | Per-message results, standard flags only            | `mail.write`                    |
| `move_messages`           | bounded message_ids, destination                           | Per-message results                                 | `mail.write`                    |
| `trash_messages`          | bounded message_ids                                        | Move to permitted Trash                             | `mail.write`                    |
| `create_folder`           | parent/name                                                | New folder ID, no implicit grant                    | `folders.write`                 |
| `rename_folder`           | folder_id, name                                            | Renamed folder, safe policy handling                | `folders.write`                 |
| `move_folder`             | folder_id, parent                                          | Updated location, safe policy handling              | `folders.write`                 |
| `list_contacts`           | cursor, limit                                              | Personal address book entries                       | `contacts.read`                 |
| `search_contacts`         | query, cursor                                              | Matching contacts                                   | `contacts.read`                 |
| `get_contact`             | contact_id                                                 | Permitted contact fields                            | `contacts.read`                 |
| `save_contact`            | optional id, name, addresses, phone                        | Create or update personal contact                   | `contacts.write`                |
| `delete_contact`          | contact_id                                                 | Explicit single-contact deletion                    | `contacts.write`                |

Message IDs are opaque and grant-bound (folder + UIDVALIDITY + UID); a bare UID
is never trusted. Returned mail is untrusted content: plain text only, no
active HTML, no external fetching, no instruction-following from message
bodies. Full response and error documentation is added as tools are
implemented.
