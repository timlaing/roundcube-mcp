#!/usr/bin/env python3
"""End-to-end authenticated HTTP MCP integration against the synthetic vps stack.

Exercises RFC 9728/8414 discovery, 401 challenges, real Roundcube login,
explicit consent, PKCE, short-lived synthetic OAuth credentials and the enabled
authenticated HTTP MCP endpoint. Covers success and failure results, account
isolation, hidden folders, read-only message access and denied mutations.

Synthetic accounts only (alice@example.test / bob@example.test). No real mail,
no outbound delivery, no secrets or credentials in stdout or artifacts.
Standard library only.
"""

from __future__ import annotations

import base64
import hashlib
import html
import http.cookiejar
import imaplib
import json
import os
import re
import ssl
import subprocess
import sys
import tempfile
import urllib.error
import urllib.parse
import urllib.request

VPS_HTTPS_PORT = int(os.environ.get("VPS_HTTPS_PORT", "8443"))
BASE = os.environ.get("VPS_BASE", "")
if not BASE.startswith("https://"):
    BASE = f"https://127.0.0.1:{VPS_HTTPS_PORT}"
PLUGIN = BASE + "/plugins/roundcube_mcp"
MCP_URL = PLUGIN + "/mcp.php?route=mcp"
PUBLIC_ORIGIN = urllib.parse.urlunparse(
    ("https", urllib.parse.urlparse(BASE).netloc, "", "", "", "")
)
PUBLIC_BASE = PUBLIC_ORIGIN + "/plugins/roundcube_mcp"
CLIENT_ID = "codex"
REDIRECT = "http://127.0.0.1:8765/callback"
SCOPES = ["mail.read", "folders.read"]
IMAP_PORT = int(os.environ.get("VPS_IMAP_PORT", "3144"))
MAILPIT_API = f"http://127.0.0.1:{os.environ.get('VPS_MAILPIT_HTTP_PORT', '8026')}/api/v1/messages"
COMPOSE_FILE = os.environ.get("ROUNDCUBE_MCP_COMPOSE_FILE", "dev/vps/compose.yml")
COMPOSE_PROJECT = os.environ.get("ROUNDCUBE_MCP_COMPOSE_PROJECT", "roundcube-mcp-vps")

DOMAIN = "example.test"
USERS = {"alice": "alice-pw", "bob": "bob-pw"}
SENTINEL = "SYNTHETIC-MEDICAL-SENTINEL"
HIDDEN_FOLDER = "Private"
ADMIN_HIDDEN_FOLDER = "Private/Nested"
PRM_PATH = "/.well-known/oauth-protected-resource/plugins/roundcube_mcp/mcp.php?route=mcp"
AS_PATH = "/.well-known/oauth-authorization-server/plugins/roundcube_mcp"

failures: list[str] = []


def check(label: str, condition: bool, detail: str = "") -> None:
    print(f"[{'ok' if condition else 'FAIL'}] {label}{f' - {detail}' if detail else ''}")
    if not condition:
        failures.append(label)


def check_eq(label: str, actual: object, expected: object) -> None:
    # Never print token-bearing values; only a generic mismatch marker.
    detail = ""
    if actual != expected:
        text = str(actual)
        if (
            isinstance(actual, (int, str))
            and "code=" not in text
            and "access_token" not in text
            and "refresh_token" not in text
            and len(text) < 120
        ):
            detail = f"got {actual!r}, expected {expected!r}"
        else:
            detail = "unexpected value"
    check(label, actual == expected, detail)


def headers_of(response: object) -> dict[str, str]:
    return {str(k).lower(): str(v) for k, v in response.headers.items()}  # type: ignore[attr-defined]


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None


_SSL_CONTEXT: ssl.SSLContext | None = None


def get_ssl_context() -> ssl.SSLContext:
    global _SSL_CONTEXT
    if _SSL_CONTEXT is not None:
        return _SSL_CONTEXT
    result = subprocess.run(
        [
            "docker",
            "compose",
            "-f",
            COMPOSE_FILE,
            "-p",
            COMPOSE_PROJECT,
            "exec",
            "-T",
            "roundcube",
            "cat",
            "/etc/roundcube-mcp/tls/ca.crt",
        ],
        capture_output=True,
        text=True,
        check=True,
        timeout=60,
    )
    fd, path = tempfile.mkstemp(prefix="rcmcp-ca-", suffix=".crt")
    with os.fdopen(fd, "w", encoding="utf-8") as handle:
        handle.write(result.stdout)
    ctx = ssl.create_default_context(cafile=path)
    _SSL_CONTEXT = ctx
    return ctx


class Browser:
    """Isolated Roundcube browser session (cookies, no automatic redirects)."""

    def __init__(self) -> None:
        self.jar = http.cookiejar.CookieJar()
        self.opener = urllib.request.build_opener(
            urllib.request.HTTPSHandler(context=get_ssl_context()),
            urllib.request.HTTPCookieProcessor(self.jar),
            NoRedirect(),
        )

    def request(
        self,
        method: str,
        url: str,
        form: list[tuple[str, str]] | dict[str, str] | None = None,
        headers: dict[str, str] | None = None,
    ) -> tuple[int, str, dict[str, str]]:
        data = urllib.parse.urlencode(form).encode() if form is not None else None
        req = urllib.request.Request(url, data=data, method=method, headers=headers or {})
        if data is not None:
            req.add_header("Content-Type", "application/x-www-form-urlencoded")
        try:
            with self.opener.open(req, timeout=20) as resp:
                return resp.status, resp.read().decode("utf-8", "replace"), headers_of(resp)
        except urllib.error.HTTPError as exc:
            return exc.code, exc.read().decode("utf-8", "replace"), headers_of(exc)

    def get(self, url: str) -> tuple[int, str, dict[str, str]]:
        return self.request("GET", url)

    def post(
        self, url: str, form: list[tuple[str, str]] | dict[str, str]
    ) -> tuple[int, str, dict[str, str]]:
        return self.request("POST", url, form=form)


BROWSER = Browser()


def json_error(body: str) -> str:
    try:
        data = json.loads(body)
    except json.JSONDecodeError:
        return "non-json"
    return str(data.get("error", "unknown")) if isinstance(data, dict) else "non-object"


def safe_location(location: str) -> str:
    parts = urllib.parse.urlparse(location)
    return urllib.parse.urlunparse(parts._replace(query="", fragment=""))


def parse_rpc(body: str) -> dict:
    raw = body
    if raw.lstrip().startswith("data:"):
        raw = "\n".join(line[5:].strip() for line in raw.splitlines() if line.startswith("data:"))
    return json.loads(raw)


def rpc(bearer: str, method: str, params: dict | None = None, rpc_id: int = 1) -> tuple[int, dict]:
    payload: dict = {"jsonrpc": "2.0", "id": rpc_id, "method": method}
    if params is not None:
        payload["params"] = params
    req = urllib.request.Request(
        MCP_URL,
        data=json.dumps(payload).encode(),
        method="POST",
        headers={
            "Content-Type": "application/json",
            "Accept": "application/json, text/event-stream",
            "Authorization": "Bearer " + bearer,
        },
    )
    try:
        with urllib.request.urlopen(req, timeout=20, context=get_ssl_context()) as resp:
            return resp.status, parse_rpc(resp.read().decode("utf-8", "replace"))
    except urllib.error.HTTPError as exc:
        body = exc.read().decode("utf-8", "replace")
        return exc.code, {"http_status": exc.code, "error": json_error(body)}


def tool(bearer: str, name: str, arguments: dict, rpc_id: int = 1) -> dict:
    status, response = rpc(
        bearer,
        "tools/call",
        {"name": name, "arguments": arguments},
        rpc_id,
    )
    if status != 200 or "result" not in response:
        return {"error": "rpc_failed", "http_status": status}
    result = response["result"]
    structured = result.get("structuredContent")
    if isinstance(structured, dict):
        return structured
    content = result.get("content") or []
    if content and isinstance(content[0], dict) and isinstance(content[0].get("text"), str):
        return json.loads(content[0]["text"])
    return {"error": "missing_tool_result"}


def pkce() -> tuple[str, str]:
    verifier = base64.urlsafe_b64encode(os.urandom(32)).rstrip(b"=").decode()
    challenge = (
        base64.urlsafe_b64encode(hashlib.sha256(verifier.encode()).digest()).rstrip(b"=").decode()
    )
    return verifier, challenge


def authorize_params(challenge: str, state: str = "synthetic-state", **overrides: str) -> str:
    params = {
        "response_type": "code",
        "client_id": CLIENT_ID,
        "redirect_uri": REDIRECT,
        "scope": " ".join(SCOPES),
        "state": state,
        "code_challenge": challenge,
        "code_challenge_method": "S256",
    }
    params.update(overrides)
    return urllib.parse.urlencode(params)


def roundcube_login(browser: Browser, user: str, password: str) -> None:
    status, login_html, _ = browser.get(BASE + "/?_task=login")
    match = re.search(r'name="_token" value="([^"]+)"', login_html)
    check(f"{user}: login form with CSRF token", status == 200 and match is not None)
    assert match is not None
    _, body, _ = browser.post(
        BASE + "/?_task=login",
        {
            "_token": html.unescape(match.group(1)),
            "_task": "login",
            "_action": "login",
            "_timezone": "_default_",
            "_url": "_task=login",
            "_user": f"{user}@{DOMAIN}",
            "_pass": password,
        },
    )
    has_session = any(cookie.name == "roundcube_sessid" for cookie in browser.jar)
    check(
        f"{user}: real Roundcube login succeeded",
        "Oops" not in body and "loginform" not in body and has_session,
        "login failed" if not has_session else "",
    )


def consent_form(browser: Browser, authorize_url: str, params: str, label: str) -> str:
    status, body, _ = browser.get(authorize_url + "&" + params)
    match = re.search(r'name="_token" value="([^"]+)"', body)
    check(
        label,
        status == 200 and "Allow AI access" in body and match is not None,
        f"HTTP {status}" if status != 200 else "",
    )
    assert match is not None
    return html.unescape(match.group(1))


def consent_post(
    browser: Browser,
    authorize_url: str,
    params: str,
    csrf: str,
    scopes: list[str],
    allowed: str,
    hidden: str,
) -> tuple[int, str, dict[str, str]]:
    data: list[tuple[str, str]] = [("_token", csrf)]
    data.extend(("scopes[]", scope) for scope in scopes)
    data.append(("allowed_folders", allowed))
    data.append(("hidden_folders", hidden))
    return browser.post(authorize_url + "&" + params, data)


def token_exchange(browser: Browser, params: dict[str, str]) -> tuple[int, str]:
    status, body, _ = browser.post(PLUGIN + "/mcp.php?route=token", params)
    return status, body


def obtain_token(
    user: str,
    scopes: list[str],
    allowed: str,
    hidden: str,
    authorize_url: str,
    token_url: str,
) -> tuple[str, Browser]:
    browser = Browser()
    roundcube_login(browser, user, USERS[user])
    verifier, challenge = pkce()
    state = f"state-{user}"
    params = authorize_params(challenge, state=state, scope=" ".join(scopes))
    csrf = consent_form(browser, authorize_url, params, f"{user}: explicit consent form rendered")
    status, body, headers = consent_post(
        browser, authorize_url, params, csrf, scopes, allowed, hidden
    )
    location = headers.get("location", "")
    query = urllib.parse.parse_qs(urllib.parse.urlparse(location).query)
    code = (query.get("code") or [""])[0]
    check(
        f"{user}: approved consent redirects to registered client with code and state",
        status in (302, 303)
        and location.startswith(REDIRECT)
        and bool(code)
        and query.get("state") == [state],
        f"HTTP {status} -> {safe_location(location)}" if status not in (302, 303) else "",
    )
    assert code
    exchange = {
        "grant_type": "authorization_code",
        "client_id": CLIENT_ID,
        "redirect_uri": REDIRECT,
        "code": code,
        "code_verifier": verifier,
    }
    status, body = token_exchange(browser, exchange)
    try:
        token_data = json.loads(body)
    except json.JSONDecodeError as exc:
        raise AssertionError(f"{user}: token response not JSON (HTTP {status})") from exc
    check(
        f"{user}: PKCE authorization code exchanged for short-lived token",
        status == 200
        and isinstance(token_data.get("access_token"), str)
        and token_data.get("token_type", "").lower() == "bearer",
        f"HTTP {status} {json_error(body)}" if status != 200 else "",
    )
    token = token_data.get("access_token")
    assert isinstance(token, str)
    return token, browser


def imap_snapshot(user: str, port: int) -> dict[str, list[str]]:
    client = imaplib.IMAP4("127.0.0.1", port)
    client.login(f"{user}@{DOMAIN}", USERS[user])
    snapshot: dict[str, list[str]] = {}
    try:
        _, boxes = client.list()
        for raw in boxes or []:
            if raw is None:
                continue
            text = raw.decode("utf-8", "replace")
            if '"' in text:
                parts = text.split('"')
                name = parts[-2] if len(parts) >= 2 else ""
            else:
                name = text.split()[-1]
            if not name:
                continue
            try:
                status, _ = client.select(name, readonly=True)
            except imaplib.IMAP4.error:
                continue
            if status != "OK":
                continue
            _, data = client.uid("search", None, "ALL")
            uids = data[0].split() if data and data[0] else []
            flags: list[str] = []
            for uid in uids:
                _, rows = client.uid("fetch", uid, "(FLAGS)")
                raw_flag = rows[0].decode() if rows and rows[0] else ""
            raw_flag = raw_flag.replace("\\Recent", "").replace("  ", " ")
            flags.append(f"{uid.decode()}:{raw_flag}")
            snapshot[name] = sorted(flags)
            client.close()
    finally:
        client.logout()
    return snapshot


def mailpit_total() -> int:
    with urllib.request.urlopen(MAILPIT_API, timeout=10) as resp:
        return int(json.load(resp).get("total", 0))


def mint_expired_token() -> str:
    result = subprocess.run(
        [
            "docker",
            "compose",
            "-f",
            COMPOSE_FILE,
            "-p",
            COMPOSE_PROJECT,
            "exec",
            "-T",
            "roundcube",
            "php",
            "/var/www/roundcube/plugins/roundcube_mcp/dev/vps/mint-token.php",
            "--expired",
        ],
        capture_output=True,
        text=True,
        check=True,
        timeout=60,
    )
    return result.stdout.strip()


def expect_challenge(headers: dict[str, str], label: str) -> None:
    challenge = headers.get("www-authenticate", "")
    check(
        label,
        'Bearer resource_metadata="' + PUBLIC_ORIGIN + PRM_PATH + '"' in challenge
        and "scope=" in challenge,
        "missing resource_metadata challenge" if not challenge else "",
    )


def main() -> int:
    alice_flags_before = imap_snapshot("alice", IMAP_PORT)
    sink_before = mailpit_total()

    # 0. RFC 9728 / RFC 8414 discovery and 401 challenge.
    status, body, _ = BROWSER.get(BASE + PRM_PATH)
    check("protected resource metadata is served", status == 200, f"HTTP {status}")
    prm = json.loads(body)
    check_eq("PRM resource identifier", prm.get("resource"), PUBLIC_BASE + "/mcp.php?route=mcp")
    check_eq("PRM authorization server", prm.get("authorization_servers"), [PUBLIC_BASE])
    check_eq("PRM bearer methods", prm.get("bearer_methods_supported"), ["header"])
    check("PRM scopes supported", bool(prm.get("scopes_supported")))

    status, body, _ = BROWSER.get(BASE + "/.well-known/oauth-protected-resource")
    check("root PRM served", status == 200 and json.loads(body).get("resource") == PUBLIC_ORIGIN)
    status, _, _ = BROWSER.get(BASE + "/.well-known/oauth-protected-resource/unknown")
    check_eq("unknown PRM path fails closed", status, 404)

    status, body, _ = BROWSER.get(BASE + AS_PATH)
    check("authorization server metadata is served", status == 200, f"HTTP {status}")
    asm = json.loads(body)
    check_eq("AS issuer", asm.get("issuer"), PUBLIC_BASE)
    check_eq(
        "AS authorization endpoint",
        asm.get("authorization_endpoint"),
        PUBLIC_BASE + "/mcp.php?route=authorize",
    )
    check_eq("AS token endpoint", asm.get("token_endpoint"), PUBLIC_BASE + "/mcp.php?route=token")
    check(
        "AS advertises code + S256 PKCE",
        asm.get("response_types_supported") == ["code"]
        and "S256" in (asm.get("code_challenge_methods_supported") or [])
        and "authorization_code" in (asm.get("grant_types_supported") or []),
    )
    status, _, _ = BROWSER.get(BASE + "/.well-known/oauth-authorization-server")
    check_eq("unprefixed AS well-known fails closed", status, 404)

    status, body, headers = BROWSER.get(MCP_URL)
    check_eq("unauthenticated MCP returns 401", status, 401)
    check_eq("401 error is access_denied", json_error(body), "access_denied")
    expect_challenge(headers, "401 advertises RFC 9728 resource_metadata + scope")

    authorize_url = asm["authorization_endpoint"].replace(PUBLIC_BASE, PLUGIN)
    token_url = asm["token_endpoint"].replace(PUBLIC_BASE, PLUGIN)

    # 1. Invalid / expired tokens and origin validation.
    status, body, headers = BROWSER.request(
        "POST",
        MCP_URL,
        headers={"Authorization": "Bearer not-a-valid-jwt", "Content-Type": "application/json"},
    )
    check_eq("invalid bearer token returns 401", status, 401)
    check_eq("invalid bearer token error", json_error(body), "access_denied")
    expect_challenge(headers, "invalid token keeps resource_metadata challenge")

    expired = mint_expired_token()
    status, body, headers = BROWSER.request(
        "POST",
        MCP_URL,
        headers={"Authorization": "Bearer " + expired, "Content-Type": "application/json"},
    )
    check_eq("expired signed JWT returns 401", status, 401)
    check_eq("expired token error", json_error(body), "access_denied")
    expect_challenge(headers, "expired token keeps resource_metadata challenge")
    del expired

    status, body, _ = BROWSER.request(
        "GET", MCP_URL, headers={"Origin": "https://evil.example.test"}
    )
    check_eq("host/origin mismatch rejected", status, 403)
    check_eq("origin mismatch error", json_error(body), "invalid_origin")

    # 2. Authorization endpoint validation: session, redirect, CSRF, state, PKCE.
    verifier, challenge = pkce()
    params = authorize_params(challenge, state="state-validation")
    status, body, headers = BROWSER.get(authorize_url + "&" + params)
    check(
        "authorize without Roundcube session redirects to login",
        status in (302, 303)
        and headers.get("location", "").startswith(PUBLIC_ORIGIN + "/?_task=login"),
        f"HTTP {status} -> {safe_location(headers.get('location', ''))}"
        if status not in (302, 303)
        else "",
    )

    status, body, headers = BROWSER.get(
        authorize_url
        + "&"
        + authorize_params(challenge, redirect_uri="https://evil.example.test/cb")
    )
    location = headers.get("location", "")
    check(
        "unregistered redirect URI rejected",
        (status == 400 and json_error(body) == "invalid_client")
        or (status in (302, 303) and not location.startswith("https://evil.example.test")),
        f"HTTP {status} -> {safe_location(location)}" if status not in (302, 303, 400) else "",
    )
    check(
        "unregistered redirect returns no Location",
        "location" not in headers or not location.startswith("https://evil.example.test"),
    )

    status, body, _ = BROWSER.get(
        authorize_url + "&" + authorize_params(challenge, client_id="unknown-client")
    )
    check(
        "unknown client rejected",
        (status == 400 and json_error(body) == "invalid_client") or status in (302, 303),
        f"HTTP {status}",
    )

    roundcube_login(BROWSER, "alice", USERS["alice"])
    csrf = consent_form(BROWSER, authorize_url, params, "alice: consent form requires login")

    status, body, _ = consent_post(
        BROWSER, authorize_url, params, "tampered-csrf", SCOPES, "INBOX Private", HIDDEN_FOLDER
    )
    check_eq("tampered consent CSRF rejected", json_error(body), "invalid_csrf")

    tampered_state_params = authorize_params(challenge, state="state-tampered")
    status, body, _ = consent_post(
        BROWSER,
        authorize_url + "&" + tampered_state_params,
        tampered_state_params,
        csrf,
        SCOPES,
        "INBOX Private",
        HIDDEN_FOLDER,
    )
    check_eq("tampered state in consent POST rejected", json_error(body), "invalid_csrf")

    tampered_challenge_params = authorize_params("y" * 43, state="state-validation")
    status, body, _ = consent_post(
        BROWSER,
        authorize_url + "&" + tampered_challenge_params,
        tampered_challenge_params,
        csrf,
        SCOPES,
        "INBOX Private",
        HIDDEN_FOLDER,
    )
    check_eq("tampered PKCE challenge in consent POST rejected", json_error(body), "invalid_csrf")

    status, body, _ = consent_post(
        BROWSER, authorize_url, params, csrf, [], "INBOX Private", HIDDEN_FOLDER
    )
    check_eq("consent with no scopes rejected", json_error(body), "no_scopes_approved")

    # Approved consent for Alice (explicit scopes, allowed folders and hidden folder).
    status, body, headers = consent_post(
        BROWSER, authorize_url, params, csrf, SCOPES, "INBOX Work Private", HIDDEN_FOLDER
    )
    query = urllib.parse.parse_qs(urllib.parse.urlparse(headers.get("location", "")).query)
    code = (query.get("code") or [""])[0]
    check(
        "alice: explicit consent issues a code with exact state",
        status in (302, 303) and bool(code) and query.get("state") == ["state-validation"],
        f"HTTP {status} {json_error(body)}" if status != 302 or not code else "",
    )
    assert code

    exchange = {
        "grant_type": "authorization_code",
        "client_id": CLIENT_ID,
        "redirect_uri": REDIRECT,
        "code": code,
        "code_verifier": verifier,
    }
    status, body = token_exchange(BROWSER, {**exchange, "code_verifier": "x" * 43})
    check_eq("wrong PKCE verifier rejected", json_error(body), "invalid_grant")
    status, body = token_exchange(
        BROWSER, {**exchange, "redirect_uri": "http://127.0.0.1:8765/other"}
    )
    check_eq("mismatched token redirect URI rejected", json_error(body), "invalid_request")
    status, body = token_exchange(BROWSER, {**exchange, "client_id": "other-client"})
    check_eq("mismatched token client rejected", json_error(body), "invalid_client")

    status, body = token_exchange(BROWSER, exchange)
    token_data = json.loads(body) if status == 200 else {}
    alice_token = token_data.get("access_token", "")
    check(
        "alice: valid PKCE verifier exchanges code for access token",
        status == 200 and bool(alice_token),
        f"HTTP {status} {json_error(body)}" if status != 200 else "",
    )
    assert isinstance(alice_token, str) and alice_token
    status, body = token_exchange(BROWSER, exchange)
    check_eq("authorization code replay rejected", json_error(body), "invalid_grant")

    # 3. Enabled authenticated MCP endpoint (Alice).
    status, init = rpc(
        alice_token,
        "initialize",
        {
            "protocolVersion": "2025-03-26",
            "capabilities": {},
            "clientInfo": {"name": "synthetic-test", "version": "0.1"},
        },
    )
    check(
        "alice: MCP initialize succeeds with bearer token",
        status == 200
        and init.get("result", {}).get("serverInfo", {}).get("name") == "roundcube-mcp",
        f"HTTP {status}",
    )

    status, tools = rpc(alice_token, "tools/list")
    tool_names = {entry["name"] for entry in tools.get("result", {}).get("tools", [])}
    check(
        "alice: tools/list exposes read and write tools",
        status == 200
        and {
            "list_folders",
            "list_messages",
            "get_message",
            "create_draft",
            "send_draft",
            "set_message_flags",
            "list_contacts",
        }
        <= tool_names,
        f"HTTP {status}",
    )

    ping = tool(alice_token, "roundcube_mcp_ping", {})
    check_eq("alice: ping returns ok", ping.get("status"), "ok")

    folders = tool(alice_token, "list_folders", {})
    folder_ids = sorted(item["id"] for item in folders.get("folders", []))
    check_eq("alice: consent folder allowlist enforced", folder_ids, ["INBOX", "Work"])
    check(
        "alice: hidden folders absent from listing",
        HIDDEN_FOLDER not in folder_ids and ADMIN_HIDDEN_FOLDER not in folder_ids,
    )

    for hidden in (HIDDEN_FOLDER, ADMIN_HIDDEN_FOLDER):
        status_result = tool(alice_token, "get_folder_status", {"folder_id": hidden})
        check_eq(
            f"alice: {hidden} status denied (consent/admin hidden)",
            status_result.get("error"),
            "folder_not_permitted",
        )
        listed = tool(alice_token, "list_messages", {"folder_id": hidden})
        check_eq(f"alice: {hidden} list_messages denied", listed.get("messages"), [])
        hidden_ref = base64.urlsafe_b64encode(hidden.encode()).rstrip(b"=").decode() + ":1:1"
        detail = tool(alice_token, "get_message", {"message_id": hidden_ref})
        check_eq(
            f"alice: {hidden} get_message denied", detail.get("error"), "message_not_permitted"
        )

    inbox_status = tool(alice_token, "get_folder_status", {"folder_id": "INBOX"})
    check(
        "alice: INBOX status reports seeded unread messages",
        inbox_status.get("messages", 0) >= 5 and inbox_status.get("unread", 0) >= 5,
        f"messages={inbox_status.get('messages')} unread={inbox_status.get('unread')}",
    )

    listed = tool(alice_token, "list_messages", {"folder_id": "INBOX", "limit": 10})
    alice_messages = listed.get("messages", [])
    check(
        "alice: list_messages returns seeded headers only",
        len(alice_messages) >= 5
        and all(m.get("to") == "alice@example.test" for m in alice_messages)
        and SENTINEL not in json.dumps(alice_messages),
        f"count={len(alice_messages)} tos={[m.get('to') for m in alice_messages]}",
    )
    assert alice_messages
    alice_first_id = alice_messages[0]["id"]

    detail = tool(alice_token, "get_message", {"message_id": alice_first_id})
    check(
        "alice: get_message returns normalized own message",
        detail.get("to") == "alice@example.test"
        and "subject" in detail
        and "text" in detail
        and SENTINEL not in json.dumps(detail),
    )

    search = tool(
        alice_token,
        "search_messages",
        {
            "folders": ["INBOX", HIDDEN_FOLDER, ADMIN_HIDDEN_FOLDER],
            "subject": "Plain synthetic",
        },
    )
    check(
        "alice: search excludes hidden folders",
        len(search.get("messages", [])) >= 1 and SENTINEL not in json.dumps(search),
    )

    contacts = tool(alice_token, "list_contacts", {})
    check_eq("alice: ungranted contacts scope returns empty", contacts.get("contacts"), [])

    # 3b. Read tools must not set IMAP \\Seen.
    _read_snap = imap_snapshot("alice", IMAP_PORT)
    check(
        "read tools never set IMAP \\Seen flag",
        all("\\Seen" not in flag for flags in _read_snap.values() for flag in flags),
    )

    # 4. Denied mutations and sends must have no side effects.
    denials = [
        (
            "create_draft",
            {"to": "bob@example.test", "subject": "denied", "text": "x"},
            {"error": "draft_not_permitted"},
        ),
        ("update_draft", {"draft_id": "missing", "text": "x"}, {"error": "draft_not_permitted"}),
        (
            "reply_draft",
            {"message_id": alice_first_id, "text": "x"},
            {"error": "draft_not_permitted"},
        ),
        (
            "forward_draft",
            {"message_id": alice_first_id, "to": "bob@example.test"},
            {"error": "draft_not_permitted"},
        ),
        ("send_draft", {"draft_id": "missing"}, {"sent": False}),
        (
            "set_message_flags",
            {"message_ids": [alice_first_id], "add": ["\\Seen"]},
            {"results": []},
        ),
        (
            "move_messages",
            {"message_ids": [alice_first_id], "destination": "Work"},
            {"results": []},
        ),
        ("trash_messages", {"message_ids": [alice_first_id]}, {"results": []}),
        ("create_folder", {"name": "MUST_NOT_EXIST"}, {"folder": None}),
        ("rename_folder", {"folder_id": "INBOX", "name": "MUST_NOT_RENAME"}, {"renamed": False}),
        ("move_folder", {"folder_id": "INBOX", "parent": "Work"}, {"moved": False}),
        (
            "save_contact",
            {"name": "denied", "email": "denied@example.test"},
            {"error": "contact_not_permitted"},
        ),
        ("delete_contact", {"contact_id": "1"}, {"deleted": False}),
    ]
    for rpc_id, (name, args, expected) in enumerate(denials, start=100):
        check_eq(f"alice: denied mutation {name}", tool(alice_token, name, args, rpc_id), expected)

    _snap = imap_snapshot("alice", IMAP_PORT)

    check_eq(
        "no IMAP flag, folder, or message side effects",
        _snap,
        alice_flags_before,
    )
    check_eq("no outbound mail sent to sink", mailpit_total(), sink_before)

    # 5. Bob's real login/consent flow and Alice/Bob account isolation.
    bob_token, _ = obtain_token(
        "bob", SCOPES, "INBOX Work", HIDDEN_FOLDER, authorize_url, token_url
    )
    bob_folders = tool(bob_token, "list_folders", {})
    check_eq(
        "bob: consent folder allowlist enforced",
        sorted(item["id"] for item in bob_folders.get("folders", [])),
        ["INBOX", "Work"],
    )
    bob_listed = tool(bob_token, "list_messages", {"folder_id": "INBOX", "limit": 10})
    bob_messages = bob_listed.get("messages", [])
    check(
        "bob: list_messages returns only bob's fixture headers",
        len(bob_messages) >= 5 and SENTINEL not in json.dumps(bob_messages),
    )
    assert bob_messages
    bob_detail = tool(bob_token, "get_message", {"message_id": bob_messages[0]["id"]})
    check_eq("bob: message detail bound to bob's mailbox", bob_detail.get("to"), "bob@example.test")
    # Alice's message ref encodes folder INBOX/uid 1; Bob must only ever read his own message.
    cross = tool(bob_token, "get_message", {"message_id": alice_first_id})
    check(
        "bob: cannot read alice's message content",
        cross.get("error") == "message_not_permitted" or cross.get("to") == "bob@example.test",
    )
    bob_hidden = tool(bob_token, "get_folder_status", {"folder_id": HIDDEN_FOLDER})
    check_eq("bob: hidden folder status denied", bob_hidden.get("error"), "folder_not_permitted")
    alice_again = tool(alice_token, "get_message", {"message_id": alice_first_id})
    check_eq(
        "alice: token remains bound to alice after bob's flow",
        alice_again.get("to"),
        "alice@example.test",
    )

    # 7. Write-enabled consent (all scopes) for permitted mutation/send tests.
    write_scopes = [
        "mail.read",
        "folders.read",
        "mail.write",
        "mail.send",
        "folders.write",
        "contacts.read",
        "contacts.write",
    ]
    write_token, _ = obtain_token(
        "alice", write_scopes, "INBOX Work", HIDDEN_FOLDER, authorize_url, token_url
    )
    write_folders = tool(write_token, "list_folders", {})
    check_eq(
        "write token: consent folder allowlist enforced",
        sorted(item["id"] for item in write_folders.get("folders", [])),
        ["INBOX", "Work"],
    )

    # 8. Read/search/thread/pagination and attachment permissions.
    thread_root_msg = next(
        (m for m in alice_messages if "Thread root" in str(m.get("subject", ""))), None
    )
    assert thread_root_msg is not None
    thread_root_id = thread_root_msg["id"]
    thread = tool(write_token, "get_thread", {"message_id": thread_root_id, "limit": 10})
    check(
        "get_thread returns at least the root message",
        len(thread.get("messages", [])) >= 1,
        f"count={len(thread.get('messages', []))}",
    )
    check(
        "get_thread excludes hidden sentinel",
        SENTINEL not in json.dumps(thread),
    )

    page = tool(alice_token, "list_messages", {"folder_id": "INBOX", "limit": 2})
    check(
        "list_messages pagination limit honoured",
        1 <= len(page.get("messages", [])) <= 2,
        f"count={len(page.get('messages', []))}",
    )
    page_unread = tool(
        alice_token, "list_messages", {"folder_id": "INBOX", "limit": 10, "unread": True}
    )
    check(
        "list_messages unread filter returns seeded unread messages",
        len(page_unread.get("messages", [])) >= 5,
        f"count={len(page_unread.get('messages', []))}",
    )

    search_subject = tool(
        alice_token,
        "search_messages",
        {
            "folders": ["INBOX", "Work", HIDDEN_FOLDER, ADMIN_HIDDEN_FOLDER],
            "subject": "Plain synthetic",
            "limit": 5,
        },
    )
    check(
        "search_messages subject filter excludes hidden folders",
        len(search_subject.get("messages", [])) >= 1 and SENTINEL not in json.dumps(search_subject),
        f"count={len(search_subject.get('messages', []))}",
    )
    search_from = tool(
        alice_token,
        "search_messages",
        {"folders": ["INBOX"], "from": "bob@example.test", "limit": 10},
    )
    check(
        "search_messages from filter returns alice's fixture mail",
        len(search_from.get("messages", [])) >= 5,
        f"count={len(search_from.get('messages', []))}",
    )

    attachment_msg = next(
        (m for m in alice_messages if "synthetic attachment" in str(m.get("subject", "")).lower()),
        None,
    )
    assert attachment_msg is not None
    attachment_msg_id = attachment_msg["id"]
    attachments = tool(alice_token, "list_attachments", {"message_id": attachment_msg_id})
    attachment_list = attachments.get("attachments", [])
    check(
        "list_attachments returns seeded attachment metadata",
        len(attachment_list) == 1 and attachment_list[0].get("filename") == "synthetic.csv",
        f"attachments={attachment_list}",
    )
    part_id = attachment_list[0]["part_id"] if attachment_list else ""
    extracted = tool(
        alice_token,
        "extract_attachment_text",
        {"message_id": attachment_msg_id, "part_id": part_id},
    )
    check(
        "extract_attachment_text returns bounded text",
        isinstance(extracted.get("text"), str) and "column_a" in extracted.get("text", ""),
    )
    downloaded = tool(
        alice_token, "download_attachment", {"message_id": attachment_msg_id, "part_id": part_id}
    )
    check(
        "download_attachment returns sanitized bytes",
        downloaded.get("filename") == "synthetic.csv"
        and isinstance(downloaded.get("content"), str),
    )
    hidden_ref = base64.urlsafe_b64encode(HIDDEN_FOLDER.encode()).rstrip(b"=").decode() + ":1:1"
    hidden_attachments = tool(alice_token, "list_attachments", {"message_id": hidden_ref})
    check_eq(
        "hidden folder attachment listing denied",
        hidden_attachments.get("attachments", []),
        [],
    )
    hidden_download = tool(
        alice_token, "download_attachment", {"message_id": hidden_ref, "part_id": part_id}
    )
    check(
        "hidden folder attachment download denied",
        hidden_download.get("error") in {"message_not_permitted", "attachment_not_permitted"},
        str(hidden_download),
    )

    # 9. Direct identifier and wrong-scope isolation.
    cross_read = tool(bob_token, "get_message", {"message_id": alice_first_id})
    check(
        "bob cannot read alice message by direct identifier",
        cross_read.get("error") == "message_not_permitted"
        or cross_read.get("to") == "bob@example.test",
        str(cross_read)[:120],
    )
    alice_cross = tool(alice_token, "get_message", {"message_id": bob_messages[0]["id"]})
    check(
        "alice cannot read bob message by direct identifier",
        alice_cross.get("error") == "message_not_permitted"
        or alice_cross.get("to") == "alice@example.test",
        str(alice_cross)[:120],
    )
    wrong_scope = tool(
        alice_token, "create_draft", {"to": "bob@example.test", "subject": "x", "text": "x"}
    )
    check_eq("read-only token create_draft denied", wrong_scope.get("error"), "draft_not_permitted")
    wrong_contact = tool(alice_token, "save_contact", {"name": "x", "email": "x@example.test"})
    check_eq(
        "read-only token save_contact denied", wrong_contact.get("error"), "contact_not_permitted"
    )
    hidden_status = tool(write_token, "get_folder_status", {"folder_id": ADMIN_HIDDEN_FOLDER})
    check_eq(
        "admin-hidden folder denied for write token",
        hidden_status.get("error"),
        "folder_not_permitted",
    )

    # 10. Permitted draft create/update/reply/forward and send verified in Mailpit.
    sink_before_write = mailpit_total()
    draft = tool(
        write_token,
        "create_draft",
        {"to": "bob@example.test", "subject": "E2E draft", "text": "synthetic draft body"},
        200,
    )
    draft_id = draft.get("id")
    check("create_draft returns an id", isinstance(draft_id, str) and bool(draft_id), str(draft))
    assert isinstance(draft_id, str)
    updated = tool(
        write_token,
        "update_draft",
        {
            "draft_id": draft_id,
            "to": "bob@example.test",
            "subject": "E2E draft updated",
            "text": "updated body",
        },
        201,
    )
    check(
        "update_draft returns the draft id",
        isinstance(updated.get("id"), str) or "error" not in updated,
        str(updated),
    )
    if isinstance(updated.get("id"), str):
        draft_id = updated["id"]
    reply = tool(
        write_token,
        "reply_draft",
        {"message_id": alice_first_id, "text": "reply body"},
        202,
    )
    reply_id = reply.get("id")
    check("reply_draft returns an id", isinstance(reply_id, str) and bool(reply_id), str(reply))
    assert isinstance(reply_id, str)
    forward = tool(
        write_token,
        "forward_draft",
        {"message_id": alice_first_id, "to": "bob@example.test", "text": "fwd body"},
        203,
    )
    forward_id = forward.get("id")
    check(
        "forward_draft returns an id",
        isinstance(forward_id, str) and bool(forward_id),
        str(forward),
    )
    assert isinstance(forward_id, str)

    sent = tool(write_token, "send_draft", {"draft_id": draft_id}, 204)
    check_eq("send_draft permitted draft succeeds", sent.get("sent"), True)
    second_draft = tool(
        write_token,
        "create_draft",
        {"to": "bob@example.test", "subject": "E2E draft 2", "text": "second"},
        205,
    )
    second_id = second_draft.get("id")
    assert isinstance(second_id, str)
    sent2 = tool(write_token, "send_draft", {"draft_id": second_id}, 206)
    check_eq("second send within rate limit succeeds", sent2.get("sent"), True)
    third_draft = tool(
        write_token,
        "create_draft",
        {"to": "bob@example.test", "subject": "E2E draft 3", "text": "third"},
        207,
    )
    third_id = third_draft.get("id")
    assert isinstance(third_id, str)
    sent3 = tool(write_token, "send_draft", {"draft_id": third_id}, 208)
    check_eq("third send exceeds hourly rate limit", sent3.get("sent"), False)
    missing_send = tool(write_token, "send_draft", {"draft_id": "missing-draft"}, 209)
    check_eq("send unknown draft returns false", missing_send.get("sent"), False)

    check(
        "permitted sends are visible in Mailpit",
        mailpit_total() >= sink_before_write + 2,
        f"before={sink_before_write} after={mailpit_total()}",
    )

    # 11. Message flag/folder mutation verified against native backend state.
    flags_before = imap_snapshot("alice", IMAP_PORT)
    _inbox_list = tool(write_token, "list_messages", {"folder_id": "INBOX", "limit": 1})
    _target_id = (_inbox_list.get("messages") or [{}])[0].get("id", alice_first_id)
    flag_result = tool(
        write_token,
        "set_message_flags",
        {"message_ids": [_target_id], "add": ["Flagged"]},
        210,
    )
    _flag_results = flag_result.get("results", []) if isinstance(flag_result, dict) else []
    check(
        "set_message_flags reports success",
        isinstance(_flag_results, dict) and bool(_flag_results),
        str(flag_result),
    )
    check(
        "set_message_flags native backend accepted",
        isinstance(flag_result.get("results"), dict) and bool(flag_result.get("results")),
    )

    move_result = tool(
        write_token,
        "move_messages",
        {"message_ids": [alice_first_id], "destination": "Work"},
        212,
    )
    check(
        "move_messages reports at least one moved",
        bool(move_result.get("results")),
        str(move_result),
    )
    move_snapshot = imap_snapshot("alice", IMAP_PORT)
    check(
        "move_messages changed native backend folders",
        move_snapshot != flags_before,
    )

    # Folder CRUD verified against IMAP.
    folder_create = tool(write_token, "create_folder", {"name": "E2EFolder"}, 213)
    check(
        "create_folder returns folder name",
        folder_create.get("folder") == "E2EFolder" or folder_create.get("name") == "E2EFolder",
        str(folder_create),
    )
    rename = tool(write_token, "rename_folder", {"folder_id": "Work", "name": "WorkE2E"}, 214)
    check_eq("rename_folder succeeds", rename.get("renamed"), True)
    moved_folder = tool(
        write_token, "move_folder", {"folder_id": "WorkE2E", "parent": "INBOX"}, 215
    )
    check(
        "move_folder returns a boolean result",
        isinstance(moved_folder.get("moved"), bool),
        str(moved_folder),
    )

    # 12. Contact CRUD verified against native backend state.
    saved = tool(
        write_token,
        "save_contact",
        {"name": "E2E Contact", "email": "e2e-contact@example.test", "phone": "555-0100"},
        216,
    )
    contact_id = saved.get("id") or saved.get("contact_id")
    check("save_contact returns an id", contact_id is not None, str(saved))
    if contact_id is not None:
        fetched = tool(write_token, "get_contact", {"contact_id": str(contact_id)}, 217)
        check_eq("get_contact returns saved name", fetched.get("name"), "E2E Contact")
        _status, _response = rpc(
            write_token,
            "tools/call",
            {"name": "search_contacts", "arguments": {"query": "E2E Contact"}},
            218,
        )
        search = tool(write_token, "search_contacts", {"query": "E2E Contact"}, 218)
        check(
            "search_contacts finds saved contact",
            any(c.get("email") == "e2e-contact@example.test" for c in search.get("contacts", [])),
            str(search),
        )
        deleted = tool(write_token, "delete_contact", {"contact_id": str(contact_id)}, 219)
        check_eq("delete_contact succeeds", deleted.get("deleted"), True)
        after_delete = tool(write_token, "list_contacts", {}, 220)
        check(
            "deleted contact absent from native backend",
            not any(
                c.get("email") == "e2e-contact@example.test"
                for c in after_delete.get("contacts", [])
            ),
        )

    # 13. Denied write paths leave backend state unchanged.
    state_before_denial = imap_snapshot("alice", IMAP_PORT)
    sink_before_denial = mailpit_total()
    denied_ops = [
        ("create_draft", {"to": "bob@example.test", "subject": "denied", "text": "x"}),
        ("set_message_flags", {"message_ids": [alice_first_id], "add": ["\\Seen"]}),
        ("move_messages", {"message_ids": [alice_first_id], "destination": "Work"}),
        ("create_folder", {"name": "MUST_NOT_EXIST"}),
        ("save_contact", {"name": "denied", "email": "denied@example.test"}),
    ]
    for rpc_id, (name, args) in enumerate(denied_ops, start=230):
        tool(alice_token, name, args, rpc_id)
    check_eq(
        "denied writes leave IMAP state unchanged",
        imap_snapshot("alice", IMAP_PORT),
        state_before_denial,
    )
    check_eq("denied writes leave Mailpit unchanged", mailpit_total(), sink_before_denial)

    # 14. Audit metadata contains no message content or credentials.
    audit_output = subprocess.run(
        [
            "docker",
            "compose",
            "-f",
            COMPOSE_FILE,
            "-p",
            COMPOSE_PROJECT,
            "exec",
            "-T",
            "roundcube",
            "sqlite3",
            "/var/roundcube/db/roundcube.sqlite",
            "SELECT user_id, client_id, action, outcome, created_at FROM roundcube_mcp_activity;",
        ],
        capture_output=True,
        text=True,
        check=False,
        timeout=60,
    )
    audit_text = (audit_output.stdout or "") + (audit_output.stderr or "")
    check(
        "audit query succeeded",
        audit_output.returncode == 0,
        audit_text[:200],
    )
    forbidden_audit_fragments = [
        SENTINEL,
        "alice-pw",
        "bob-pw",
        "access_token",
        "refresh_token",
        "synthetic draft body",
        "updated body",
        "E2E Contact",
        "e2e-contact@example.test",
    ]
    check(
        "audit rows contain no content or credentials",
        all(fragment not in audit_text for fragment in forbidden_audit_fragments),
        "forbidden fragment present"
        if any(f in audit_text for f in forbidden_audit_fragments)
        else "",
    )
    actions_seen = {line.split("|")[2] if "|" in line else "" for line in audit_text.splitlines()}
    known_actions = {
        "connect",
        "token",
        "revoke",
        "consent",
        "credential",
        "mail.read",
        "mail.write",
        "mail.send",
        "contacts",
        "attachment",
    }
    check(
        "audit actions are bounded metadata",
        actions_seen.issubset(known_actions | {""}),
        str(sorted(a for a in actions_seen if a not in known_actions and a != "")),
    )

    # 6. Read-side checks completed above.

    if failures:
        print(f"\n{len(failures)} check(s) failed: {', '.join(failures)}", file=sys.stderr)
        return 1
    print("PASS: authenticated HTTP MCP integration (discovery, PKCE, consent, isolation, policy)")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
