# Integration tests

Real Roundcube/IMAP/SMTP/DB tests run against the synthetic fixture
environment only (roadmap R02). Nothing here connects to a real mailbox.

Until R02 lands, `scripts/test-integration.sh` fails closed with a
not-implemented message.
