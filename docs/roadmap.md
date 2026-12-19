# Roadmap

The roadmap is 16 slices, R00-R15, tracked as GitHub issues carrying the
`roadmap` label, grouped into milestones:

| Milestone                    | Meaning                                                                       |
| ---------------------------- | ----------------------------------------------------------------------------- |
| `0.1 – Read-only preview`    | Native plugin, MCP/OAuth, restricted read-only mailbox preview (R00-R07, R12) |
| `0.2 – Full feature preview` | All reference capability groups implemented and installable (R08-R11, R13)    |
| `1.0 – Stable parity`        | Parity verified, security reviewed, release ready (R14, R15)                  |

Milestone names are development stages. Actual releases use CalVer
`YYYY.MM.N`.

| ID  | Slice                                                           | Depends on                        |
| --- | --------------------------------------------------------------- | --------------------------------- |
| R00 | Bootstrap full scaffold and verify repository settings          | -                                 |
| R01 | Establish developer tooling, CI and GitHub quality integrations | R00                               |
| R02 | Build synthetic Roundcube integration test environment          | R00                               |
| R03 | Validate plugin architecture, configuration and compatibility   | R00, R02                          |
| R04 | Implement MCP transport, OAuth and grant persistence            | R03, R01                          |
| R05 | Implement account credentials, scope and folder authorization   | R04, R02                          |
| R06 | Implement native settings, consent, revocation and activity     | R05                               |
| R07 | Implement read-only mailbox tools and Codex integration         | R05                               |
| R08 | Implement attachment access                                     | R07                               |
| R09 | Implement drafts, replies, forwarding and controlled send       | R07, R06                          |
| R10 | Implement message and folder management                         | R07                               |
| R11 | Implement personal contacts tools                               | R05                               |
| R12 | Implement documentation and GitHub Pages                        | R00, R01                          |
| R13 | Implement package, release and install verification             | R03, R01                          |
| R14 | Verify complete parity, security and compatibility              | R06, R08, R09, R10, R11, R12, R13 |
| R15 | Complete v1.0 readiness and mandatory review integrations       | R14, R01                          |

Live issue list: <https://github.com/timlaing/roundcube-mcp/issues?q=label%3Aroadmap>

`scripts/check-roadmap.py` verifies one issue per ID, the `roadmap` label and
a cycle-free dependency graph.
