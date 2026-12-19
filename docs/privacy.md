# Privacy

!!! warning "Scaffold"
Controls described here are planned (roadmap R04-R06); nothing is
implemented in the scaffold.

## What the plugin is designed to do

- Store only what it needs: OAuth client/grant/token records, an encrypted
  backend credential, user settings and metadata-only activity.
- Never store message bodies, full MIME, attachments or an independent mail
  index in the database. Drafts live in the IMAP Drafts mailbox.
- Keep activity records metadata-only (no body, subject, addresses,
  attachments or tokens), with configurable retention (default 90 days).

## Folder controls (core, not optional)

You choose exactly which folders an AI app may see. Hidden/excluded folders
take precedence, and the filtering is enforced server-side before search or
retrieval - not by asking the model to ignore messages. Excluded folders leak
no names, counts, matches or existence through errors, cursors or threads.

## Honest limits

- A permitted folder can still contain sensitive mail: the project does no
  medical or private-content classification. There is no claim of PHI
  detection, HIPAA, UK GDPR or medical-safety compliance.
- Returned content goes to your chosen AI client; leaving the mailbox on your
  server does not mean the model never receives the data.
- Prompt injection from mail is a real risk: tool output is untrusted, and a
  client should review write/send actions.
- Shared/global folders, other users' contact stores and enterprise
  directories are not exposed by default.

## Controls you will have

Per-app consent with explicit scopes/folders, read-only mode, separate send
cap (default 10/hour), revoke one/all apps, disable access, and hidden folder
selection.
