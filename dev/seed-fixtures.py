#!/usr/bin/env python3
"""Seed synthetic fixtures into the R02 integration environment.

Never uses real mail, addresses, attachments or personal data. Standard
library only. Requires the Compose stack to be up (see scripts/test-integration.sh).
"""

from __future__ import annotations

import imaplib
import os
import sys
import time
from email.message import EmailMessage
from email.utils import formatdate, make_msgid

IMAP_HOST = os.environ.get("IMAP_HOST", "127.0.0.1")
IMAP_PORT = int(os.environ.get("GREENMAIL_IMAP_PORT", "3143"))
SMTP_HOST = os.environ.get("SMTP_HOST", "127.0.0.1")
SMTP_PORT = int(os.environ.get("GREENMAIL_SMTP_PORT", "3025"))

USERS = {
    "alice": "alice-pw",
    "bob": "bob-pw",
}
DOMAIN = "example.test"

# Deliberate fictional sentinel - must never contain real health data.
MEDICAL_SENTINEL = (
    "SYNTHETIC-MEDICAL-SENTINEL: fictional placeholder text used to test "
    "folder isolation. Not real health information."
)

FOLDERS = ["INBOX", "Work", "Private", "Private/Nested", "Drafts", "Trash"]


def message(subject: str, sender: str, recipient: str, body: str, **headers: str) -> bytes:
    msg = EmailMessage()
    msg["Subject"] = subject
    msg["From"] = sender
    msg["To"] = recipient
    msg["Date"] = formatdate(time.time(), usegmt=True)
    if "Message_ID" not in headers:
        msg["Message-ID"] = make_msgid(domain=DOMAIN)
    for key, value in headers.items():
        msg[key.replace("_", "-")] = value
    msg.set_content(body)
    return msg.as_bytes()


def with_attachment(subject: str, sender: str, recipient: str) -> bytes:
    msg = EmailMessage()
    msg["Subject"] = subject
    msg["From"] = sender
    msg["To"] = recipient
    msg["Date"] = formatdate(time.time(), usegmt=True)
    msg["Message-ID"] = make_msgid(domain=DOMAIN)
    msg.set_content("Synthetic message with a small text attachment.")
    msg.add_attachment(
        b"column_a,column_b\n1,2\n",
        maintype="text",
        subtype="csv",
        filename="synthetic.csv",
    )
    return msg.as_bytes()


def login(user: str) -> imaplib.IMAP4:
    client = imaplib.IMAP4(IMAP_HOST, IMAP_PORT)
    client.login(f"{user}@{DOMAIN}", USERS[user])
    return client


def seed_user(user: str) -> int:
    other = "bob" if user == "alice" else "alice"
    sender = f"{other}@{DOMAIN}"
    recipient = f"{user}@{DOMAIN}"

    client = login(user)
    appended = 0
    try:
        for folder in FOLDERS:
            if folder != "INBOX":
                client.create(folder)
        thread_root = make_msgid(domain=DOMAIN)
        fixtures = {
            "INBOX": [
                message("Plain synthetic message", sender, recipient, "Hello from a fixture."),
                message(
                    "Non-ASCII subject: héllo wörld ✓",
                    sender,
                    recipient,
                    "Unicode body: Grüße, 日本語.",
                ),
                message(
                    f"Thread root {thread_root}",
                    sender,
                    recipient,
                    "First message of a synthetic thread.",
                    Message_ID=thread_root,
                ),
                message(
                    "Thread reply",
                    sender,
                    recipient,
                    "Reply in the synthetic thread.",
                    In_Reply_To=thread_root,
                    References=thread_root,
                ),
                with_attachment("Message with synthetic attachment", sender, recipient),
            ],
            "Work": [message("Work fixture", sender, recipient, "Work folder fixture.")],
            "Private": [
                message("Private fixture", sender, recipient, MEDICAL_SENTINEL),
            ],
            "Private/Nested": [
                message("Nested private fixture", sender, recipient, MEDICAL_SENTINEL),
            ],
        }
        for folder, raw_messages in fixtures.items():
            for raw in raw_messages:
                client.append(folder, None, None, raw)
                appended += 1
    finally:
        client.logout()
    return appended


def main() -> int:
    total = 0
    for user in USERS:
        count = seed_user(user)
        total += count
        print(f"seeded {user}: {count} messages")
    print(f"total: {total} synthetic messages")
    return 0


if __name__ == "__main__":
    sys.exit(main())
