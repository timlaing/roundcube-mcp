# Testing

!!! warning "Scaffold"
Only the scaffold smoke test exists. The synthetic environment arrives in
roadmap R02; full matrices in R14.

## Local commands

```sh
composer install
composer lint          # PHPCS (PSR-12)
composer analyse       # PHPStan, level 8
composer test          # PHPUnit, no coverage
composer test:coverage # PHPUnit with coverage (needs pcov/xdebug)
composer check         # lint + analyse + test
uv run --locked --no-build mkdocs build --strict  # documentation
scripts/check.sh       # PHP syntax, manifest, roadmap issues, available tooling
```

## CI checks

`CI / gate` is the single required check on `main`; it aggregates:

| Job             | What it proves                                                                                                   |
| --------------- | ---------------------------------------------------------------------------------------------------------------- |
| `php-syntax`    | `php -l` on every authored file, JSON manifest validity                                                          |
| `composer`      | `composer validate --strict`, install, `composer audit`                                                          |
| `quality`       | PHPCS and PHPStan level 8 on the minimum PHP 8.2                                                                 |
| `phpunit`       | Unit tests with pcov coverage output                                                                             |
| `config-checks` | yamllint, markdownlint-cli2, actionlint, shellcheck                                                              |
| `integration`   | `scripts/test-integration.sh`: synthetic Roundcube + IMAP + SMTP sink stack boots, seeds and passes smoke checks |

Separate workflows: `Security` (gitleaks secret scan) and `Dependency review`
on PRs. SonarCloud Automatic Analysis is active through the GitHub app
(project `timlaing_roundcube-mcp`), so its quality gate also reports on PRs.
Not yet authorized (owner action): Codecov upload, token-based Sonar scan,
CodeRabbit/Copilot reviews - these are recorded placeholders, never fake
passes.

## Planned layers

| Layer       | Tool                                           | Scope                                             |
| ----------- | ---------------------------------------------- | ------------------------------------------------- |
| Unit        | PHPUnit                                        | policy, schemas, errors, services                 |
| Integration | Docker Compose + real Roundcube/IMAP/SMTP sink | auth, mail, contacts, settings, migrations        |
| Protocol    | MCP conformance suite where maintained         | initialize, tools/list, tools/call, errors        |
| Coverage    | Clover -> Codecov/Sonar                        | >= 80% line overall, strong auth/privacy branches |

Fixtures are synthetic only (accounts A/B, sentinel text, no real personal
data). Never run against a real mailbox or send outbound mail.
