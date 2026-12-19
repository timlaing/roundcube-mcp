# Third-party notices

This project is licensed under MIT for its own code. It runs inside and links
against Roundcube and other third-party components that keep their own
licences.

| Component                                                        | Licence                                                         | Notes                                                      |
| ---------------------------------------------------------------- | --------------------------------------------------------------- | ---------------------------------------------------------- |
| [Roundcube](https://roundcube.net/)                              | GPL-3.0 (with exceptions as published by the Roundcube project) | Host application; not bundled or relicensed by this plugin |
| MCP PHP SDK                                                      | to be verified (R03)                                            | Dependency chosen and recorded in R03                      |
| OAuth authorization server library                               | to be verified (R03)                                            | Dependency chosen and recorded in R03                      |
| Dev/test tooling (PHPUnit, PHPStan, PHPCS, MkDocs Material, ...) | respective upstream licences                                    | Dev-only, not shipped                                      |

Every bundled runtime dependency's licence text will be included in the
distribution archive once dependencies are chosen (R03/R13). No GPL code from
Roundcube is copied into MIT-licensed files.

This list is maintained by roadmap R13 (packaging) and R14 (verification).
