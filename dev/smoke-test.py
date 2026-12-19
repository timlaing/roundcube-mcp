#!/usr/bin/env python3
"""Smoke-test the R02 integration environment.

Verifies: Roundcube responds, both synthetic users can log in over IMAP, the
seeded fixtures are present, and the Mailpit SMTP sink receives mail. No real
mail or external network is used. Standard library only.
"""

from __future__ import annotations

import imaplib
import json
import os
import smtplib
import sys
import urllib.request
from email.message import EmailMessage

IMAP_HOST = "127.0.0.1"
IMAP_PORT = int(os.environ.get("GREENMAIL_IMAP_PORT", "3143"))
SMTP_HOST = "127.0.0.1"
SMTP_PORT = int(os.environ.get("MAILPIT_SMTP_PORT", "1025"))
MAILPIT_API = f"http://127.0.0.1:{os.environ.get('MAILPIT_HTTP_PORT', '8025')}/api/v1/messages"
ROUNDCUBE_URL = f"http://127.0.0.1:{os.environ.get('RC_HTTP_PORT', '8080')}/"
DOMAIN = "example.test"
USERS = {"alice": "alice-pw", "bob": "bob-pw"}

failures: list[str] = []


def check(name: str, condition: bool, detail: str = "") -> None:
    status = "ok" if condition else "FAIL"
    print(f"[{status}] {name}{f' - {detail}' if detail else ''}")
    if not condition:
        failures.append(name)


def main() -> int:
    with urllib.request.urlopen(ROUNDCUBE_URL, timeout=10) as response:
        body = response.read().decode("utf-8", "replace")
    check("Roundcube HTTP responds", response.status == 200)
    check("Roundcube login page rendered", 'name="_user"' in body or "login" in body.lower())

    for user, password in USERS.items():
        client = imaplib.IMAP4(IMAP_HOST, IMAP_PORT)
        try:
            client.login(f"{user}@{DOMAIN}", password)
            status, data = client.select("INBOX", readonly=True)
            count = int(data[0]) if status == "OK" and data and data[0] else 0
            check(f"{user} IMAP login + fixtures", count >= 5, f"INBOX has {count} messages")
        finally:
            client.logout()

    msg = EmailMessage()
    msg["Subject"] = "synthetic sink check"
    msg["From"] = f"alice@{DOMAIN}"
    msg["To"] = f"bob@{DOMAIN}"
    msg.set_content("Synthetic message for the local SMTP sink only.")
    with smtplib.SMTP(SMTP_HOST, SMTP_PORT, timeout=10) as smtp:
        smtp.send_message(msg)

    with urllib.request.urlopen(MAILPIT_API, timeout=10) as response:
        payload = json.load(response)
    check(
        "Mailpit sink received mail", payload.get("total", 0) >= 1, f"total={payload.get('total')}"
    )

    if failures:
        print(f"\n{len(failures)} check(s) failed: {', '.join(failures)}")
        return 1
    print("\nAll integration smoke checks passed.")
    return 0


if __name__ == "__main__":
    sys.exit(main())
