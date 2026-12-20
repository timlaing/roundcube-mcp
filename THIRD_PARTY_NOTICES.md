# Third-party notices

This project is licensed under MIT for its own code. It runs inside and links
against Roundcube and other third-party components that keep their own
licences.

| Component                                                                         | Licence                                                         | Notes                                                      |
| --------------------------------------------------------------------------------- | --------------------------------------------------------------- | ---------------------------------------------------------- |
| [Roundcube](https://roundcube.net/)                                               | GPL-3.0 (with exceptions as published by the Roundcube project) | Host application; not bundled or relicensed by this plugin |
| [MCP PHP SDK](https://github.com/modelcontextprotocol/php-sdk) (`mcp/sdk`)        | Apache-2.0                                                      | Runtime dependency (R03)                                   |
| [League OAuth2 Server](https://oauth2.thephpleague.com/) (`league/oauth2-server`) | MIT                                                             | Runtime dependency (R03)                                   |
| Dev/test tooling (PHPUnit, PHPStan, PHPCS, MkDocs Material, ...)                  | respective upstream licences                                    | Dev-only, not shipped                                      |

Every bundled runtime dependency's licence text will be included in the
distribution archive once packaging exists (R13). No GPL code from Roundcube
is copied into MIT-licensed files. Transitive dependency licences are reviewed
when the lock file changes (R01/R14).
