# Integration tests

Real Roundcube/IMAP/SMTP/DB tests run against the synthetic fixture
environment only (roadmap R02). Nothing here connects to a real mailbox.

Run the environment and its smoke test:

```sh
scripts/test-integration.sh
```

The stack is defined in `dev/compose.yml` (Roundcube 1.6/1.7, GreenMail
IMAP/SMTP, Mailpit sink). `scripts/test-integration.sh` also executes this
PHPUnit suite (`--testsuite integration`) when tests exist here.

Test files arrive with R04-R11. Use synthetic accounts A/B only.
