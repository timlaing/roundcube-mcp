# Testing

!!! warning "Scaffold"
Only the scaffold smoke test exists. The synthetic environment arrives in
roadmap R02; full matrices in R14.

## Current

```sh
composer install
composer test          # PHPUnit: tests/Unit/ScaffoldTest.php
scripts/check.sh       # PHP syntax + manifest + whatever tooling is installed
```

## Planned layers

| Layer       | Tool                                           | Scope                                             |
| ----------- | ---------------------------------------------- | ------------------------------------------------- |
| Unit        | PHPUnit                                        | policy, schemas, errors, services                 |
| Integration | Docker Compose + real Roundcube/IMAP/SMTP sink | auth, mail, contacts, settings, migrations        |
| Protocol    | MCP conformance suite where maintained         | initialize, tools/list, tools/call, errors        |
| Static      | PHPStan + PHPCS (PSR-12)                       | src and entrypoint                                |
| Coverage    | Clover -> Codecov/Sonar                        | >= 80% line overall, strong auth/privacy branches |

Fixtures are synthetic only (accounts A/B, sentinel text, no real personal
data). Never run against a real mailbox or send outbound mail.
