# Other clients

Any standard MCP client supporting remote Streamable HTTP and OAuth should
work without client-specific server code. Claude is the planned second smoke
test if a compatible version is available.

!!! warning "Not connectable yet"
There is no MCP endpoint in the scaffold. Verified client versions and
limitations are documented as they are tested (roadmap R07 and later).

Notes:

- A server on a private network is only reachable by clients on that network;
  cloud clients need a reachable HTTPS endpoint. No tunnel is provided by the
  plugin.
- ChatGPT remote connector support depends on your product plan, workspace and
  configuration; no inbox indexing is promised.
- stdio-only clients cannot connect directly to a remote HTTP endpoint.
