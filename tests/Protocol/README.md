# Protocol tests

MCP protocol conformance and contract checks for the authenticated HTTP
endpoint (issue #66).

## Scope

- MCPJam `@mcpjam/cli@7.5.0` protocol suite against the synthetic
  authenticated endpoint, using an ephemeral read-only bearer token and the
  harmless `roundcube_mcp_ping` fixture only.
- `mcp-testbench` 0.4.0 schema lint and breaking-change checks against the
  same endpoint.
- A reviewed 37-tool baseline (36 application tools plus `roundcube_mcp_ping`)
  in `mcp-snapshot.json` and `baseline.json`.

No production-only fixture tools are invoked.

## Commands

```sh
# Full protocol validation (boots the synthetic stack, tears it down on exit)
scripts/test-protocol.sh

# Individual tools (stack must already be running with VPS_*_PORT set)
uvx --from mcp-testbench==0.4.0 mcp-testbench lint \
  --url "$MCP_URL" --header "Authorization: Bearer $TOKEN"
uvx --from mcp-testbench==0.4.0 mcp-testbench check tests/Protocol/baseline.json \
  --url "$MCP_URL" --header "Authorization: Bearer $TOKEN"
```

## Baseline update procedure

1. Boot the synthetic authenticated stack (`scripts/test-mcp.sh` or
   `scripts/test-protocol.sh`).
2. Obtain a token via `tests/Protocol/get-token.py`.
3. Regenerate baselines:
   - `mcp-snapshot.json`: from real authenticated `tools/list`.
   - `baseline.json`: `uvx --from mcp-testbench==0.4.0 mcp-testbench snapshot -o tests/Protocol/baseline.json --url "$MCP_URL" --header "Authorization: Bearer $TOKEN"`.
4. Review the diff (tool additions/removals are breaking) and commit both
   files in a dedicated change.

## Limitations

MCPJam reports one unexplained failure on the current SDK (an unrecognized
method returns JSON-RPC error code `-32600` instead of `-32601`). It is
recorded in the emitted JUnit XML and is not a regression in this repository.
mcp-testbench warnings (missing `outputSchema`) are non-blocking initially.
