#!/usr/bin/env python3
"""End-to-end OAuth + consent + MCP flow against the Ubuntu 26.04.1 / RC 1.6.11 replica.

Synthetic fixture user only; no real mail. Standard library only.
"""

from __future__ import annotations

import base64
import hashlib
import html
import http.cookiejar
import json
import os
import re
import urllib.error
import urllib.parse
import urllib.request

BASE = os.environ.get("VPS_BASE", "http://127.0.0.1:8180")
PLUGIN = BASE + "/plugins/roundcube_mcp"
PUBLIC_ORIGIN = "https://" + urllib.parse.urlparse(BASE).netloc
PUBLIC_BASE = PUBLIC_ORIGIN + "/plugins/roundcube_mcp"
CLIENT_ID = "codex"
REDIRECT = "http://127.0.0.1:8765/callback"
SCOPES = "mail.read folders.read"


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None


jar = http.cookiejar.CookieJar()
opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar), NoRedirect())


def post_form(url: str, data: dict[str, str]) -> tuple[str, str]:
    body = urllib.parse.urlencode(data).encode()
    req = urllib.request.Request(url, data=body, method="POST")
    req.add_header("Content-Type", "application/x-www-form-urlencoded")
    try:
        with opener.open(req, timeout=15) as r:
            return r.geturl(), r.read().decode("utf-8", "replace")
    except urllib.error.HTTPError as e:
        return "", e.read().decode("utf-8", "replace")


def get(url: str) -> tuple[int, str, dict[str, str]]:
    try:
        with opener.open(url, timeout=15) as r:
            return r.status, r.read().decode("utf-8", "replace"), dict(r.headers)
    except urllib.error.HTTPError as e:
        return e.code, e.read().decode("utf-8", "replace"), dict(e.headers)


def main() -> int:
    # 0. Standard RFC 9728 / RFC 8414 discovery and 401 challenge.
    prm_path = "/.well-known/oauth-protected-resource/plugins/roundcube_mcp/mcp.php?route=mcp"
    status, body, _ = get(BASE + prm_path)
    assert status == 200, f"protected resource metadata failed: {status} {body[:200]}"
    prm = json.loads(body)
    assert prm["resource"] == PUBLIC_BASE + "/mcp.php?route=mcp", prm
    assert prm["authorization_servers"] == [PUBLIC_BASE], prm
    assert prm["bearer_methods_supported"] == ["header"], prm
    assert prm["scopes_supported"], prm

    status, body, _ = get(BASE + "/.well-known/oauth-protected-resource")
    assert status == 200, status
    assert json.loads(body)["resource"] == PUBLIC_ORIGIN
    status, body, _ = get(BASE + "/.well-known/oauth-protected-resource/unknown")
    assert status == 404, status

    as_path = "/.well-known/oauth-authorization-server/plugins/roundcube_mcp"
    status, body, _ = get(BASE + as_path)
    assert status == 200, f"authorization server metadata failed: {status} {body[:200]}"
    asm = json.loads(body)
    assert asm["issuer"] == PUBLIC_BASE, asm
    assert asm["authorization_endpoint"] == PUBLIC_BASE + "/mcp.php?route=authorize", asm
    assert asm["token_endpoint"] == PUBLIC_BASE + "/mcp.php?route=token", asm
    status, body, _ = get(BASE + "/.well-known/oauth-authorization-server")
    assert status == 200 and json.loads(body)["issuer"] == PUBLIC_BASE

    status, _, headers = get(PLUGIN + "/mcp.php?route=mcp")
    assert status == 401, f"expected 401 challenge, got {status}"
    challenge = next((v for k, v in headers.items() if k.lower() == "www-authenticate"), "")
    assert 'resource_metadata="' + PUBLIC_ORIGIN + prm_path + '"' in challenge, challenge
    assert "scope=" in challenge, challenge

    authorize_url = asm["authorization_endpoint"].replace(PUBLIC_BASE, PLUGIN)
    token_url = asm["token_endpoint"].replace(PUBLIC_BASE, PLUGIN)

    # 1. Roundcube native login (browser session, CSRF-protected).
    status, login_html, _ = get(BASE + "/?_task=login")
    assert status == 200
    login_token = re.search(r'name="_token" value="([^"]+)"', login_html)
    assert login_token, "Roundcube login token missing"
    _, body = post_form(
        BASE + "/?_task=login",
        {
            "_token": html.unescape(login_token.group(1)),
            "_task": "login",
            "_action": "login",
            "_timezone": "_default_",
            "_url": "_task=login",
            "_user": "alice@example.test",
            "_pass": "alice-pw",
        },
    )
    assert "Oops" not in body and "loginform" not in body, "Roundcube login failed"

    verifier = base64.urlsafe_b64encode(os.urandom(32)).rstrip(b"=").decode()
    challenge = (
        base64.urlsafe_b64encode(hashlib.sha256(verifier.encode()).digest()).rstrip(b"=").decode()
    )

    params = urllib.parse.urlencode(
        {
            "response_type": "code",
            "client_id": CLIENT_ID,
            "redirect_uri": REDIRECT,
            "scope": SCOPES,
            "state": "synthetic-state",
            "code_challenge": challenge,
            "code_challenge_method": "S256",
        }
    )
    status, body, _ = get(authorize_url + "&" + params)
    assert status == 200, f"authorize GET failed: {status} {body[:200]}"
    assert "Allow AI access" in body, "consent form not shown"

    token = re.search(r'name="_token" value="([^"]+)"', body)
    assert token, "CSRF token missing"
    csrf = html.unescape(token.group(1))

    # 2. Explicit consent POST.
    data = [
        ("_token", csrf),
        ("scopes[]", "mail.read"),
        ("scopes[]", "folders.read"),
        ("allowed_folders", "INBOX Private"),
        ("hidden_folders", "Private"),
    ]
    bodyencoded = urllib.parse.urlencode(data).encode()
    req = urllib.request.Request(
        authorize_url + "&" + params,
        data=bodyencoded,
        method="POST",
    )
    req.add_header("Content-Type", "application/x-www-form-urlencoded")
    try:
        with opener.open(req, timeout=15) as r:
            location = r.headers.get("Location", "")
    except urllib.error.HTTPError as e:
        location = e.headers.get("Location", "")
        if not location:
            raise AssertionError(f"consent POST failed: {e.code} {e.read().decode()[:300]}")
    parsed = urllib.parse.parse_qs(urllib.parse.urlparse(location).query)
    code = (parsed.get("code") or [""])[0]
    assert code, f"no authorization code: {location}"
    assert parsed.get("state") == ["synthetic-state"]

    # 3. Token exchange with PKCE S256.
    _, token_body = post_form(
        token_url,
        {
            "grant_type": "authorization_code",
            "client_id": CLIENT_ID,
            "redirect_uri": REDIRECT,
            "code": code,
            "code_verifier": verifier,
        },
    )
    try:
        token_data = json.loads(token_body)
    except json.JSONDecodeError as exc:
        raise AssertionError(f"token response invalid: {token_body[:400]}") from exc
    assert "access_token" in token_data, f"token exchange failed: {token_body[:300]}"
    bearer = token_data["access_token"]

    # 4. MCP initialize and tools/call with bearer token.
    def rpc(payload: dict) -> dict:
        req = urllib.request.Request(
            PLUGIN + "/mcp.php?route=mcp",
            data=json.dumps(payload).encode(),
            method="POST",
            headers={
                "Content-Type": "application/json",
                "Accept": "application/json, text/event-stream",
                "Authorization": "Bearer " + bearer,
            },
        )
        try:
            with opener.open(req, timeout=20) as r:
                raw = r.read().decode()
        except urllib.error.HTTPError as e:
            raise AssertionError(
                f"MCP {payload.get('method')} failed: {e.code} {e.read().decode()[:400]}"
            )
        if raw.lstrip().startswith("data:"):
            raw = "\n".join(
                line[5:].strip() for line in raw.splitlines() if line.startswith("data:")
            )
        return json.loads(raw)

    init = rpc(
        {
            "jsonrpc": "2.0",
            "id": 1,
            "method": "initialize",
            "params": {
                "protocolVersion": "2025-03-26",
                "capabilities": {},
                "clientInfo": {"name": "synthetic-test", "version": "0.1"},
            },
        }
    )
    assert "result" in init, f"initialize failed: {init}"

    call = rpc(
        {
            "jsonrpc": "2.0",
            "id": 2,
            "method": "tools/call",
            "params": {
                "name": "list_folders",
                "arguments": {},
            },
        }
    )
    assert "result" in call, f"tools/call failed: {call}"
    text = json.dumps(call)
    assert "INBOX" in text, f"INBOX missing: {text[:500]}"
    assert "Private" not in text, f"hidden folder leaked: {text[:500]}"

    msgs = rpc(
        {
            "jsonrpc": "2.0",
            "id": 3,
            "method": "tools/call",
            "params": {"name": "list_messages", "arguments": {"folder_id": "INBOX", "limit": 5}},
        }
    )
    assert "result" in msgs, f"list_messages failed: {msgs}"
    payload = json.loads(msgs["result"]["content"][0]["text"])
    assert payload["messages"], f"no messages returned: {payload}"
    first_id = payload["messages"][0]["id"]

    detail = rpc(
        {
            "jsonrpc": "2.0",
            "id": 4,
            "method": "tools/call",
            "params": {"name": "get_message", "arguments": {"message_id": first_id}},
        }
    )
    assert "result" in detail, f"get_message failed: {detail}"
    body = json.loads(detail["result"]["content"][0]["text"])
    assert "subject" in body and "text" in body, f"unexpected message detail: {body}"

    contacts = rpc(
        {
            "jsonrpc": "2.0",
            "id": 5,
            "method": "tools/call",
            "params": {"name": "list_contacts", "arguments": {}},
        }
    )
    assert "result" in contacts, f"list_contacts failed: {contacts}"
    cbody = json.loads(contacts["result"]["content"][0]["text"])
    assert cbody == {"contacts": []}, f"ungranted contacts scope leaked: {cbody}"

    print(
        "PASS: OAuth PKCE + consent + token + MCP initialize + list_folders "
        "(hidden excluded) + list_messages + get_message + contacts scope denial"
    )
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
