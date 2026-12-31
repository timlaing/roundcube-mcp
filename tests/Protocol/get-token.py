#!/usr/bin/env python3
"""Print a short-lived synthetic bearer token for protocol validation.

Imports the existing OAuth PKCE flow from dev/vps/flow-test.py. Emits only
the token on stdout; all progress output goes to stderr.
"""

from __future__ import annotations

import contextlib
import importlib.util
import io
import json
import os
import sys
import urllib.request

REPO_ROOT = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
SPEC = importlib.util.spec_from_file_location(
    "flowtest", os.path.join(REPO_ROOT, "dev", "vps", "flow-test.py")
)
# The flow-test module has a main guard, so importing is safe.
flowtest = importlib.util.module_from_spec(SPEC)
assert SPEC.loader is not None
SPEC.loader.exec_module(flowtest)

BASE = os.environ.get("VPS_BASE", "http://127.0.0.1:8180")
PLUGIN = BASE + "/plugins/roundcube_mcp"
flowtest.BASE = BASE
flowtest.PLUGIN = PLUGIN
flowtest.MCP_URL = PLUGIN + "/mcp.php?route=mcp"
parsed = __import__("urllib.parse", fromlist=["urlparse"]).urlparse(BASE)
flowtest.PUBLIC_ORIGIN = "https://" + parsed.netloc
flowtest.PUBLIC_BASE = flowtest.PUBLIC_ORIGIN + "/plugins/roundcube_mcp"

SCOPES = ["folders.read", "mail.read", "mail.write", "mail.send", "contacts.read", "contacts.write"]

with contextlib.redirect_stdout(io.StringIO()):
    asm_url = BASE + "/.well-known/oauth-authorization-server/plugins/roundcube_mcp"
    with urllib.request.urlopen(asm_url, timeout=20) as response:
        asm = json.load(response)
    authorize_url = asm["authorization_endpoint"].replace(flowtest.PUBLIC_BASE, PLUGIN)
    token_url = asm["token_endpoint"].replace(flowtest.PUBLIC_BASE, PLUGIN)
    token, _browser = flowtest.obtain_token(
        "alice", SCOPES, "INBOX Work Private", "Private", authorize_url, token_url
    )

sys.stdout.write(token + "\n")
