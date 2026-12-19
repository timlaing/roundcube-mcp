#!/usr/bin/env python3
"""Verify the GitHub roadmap for roundcube-mcp.

Checks:
  * exactly one issue per roadmap ID (R00-R15), matched by the "[RID]" title prefix,
  * every roadmap issue carries the `roadmap` label,
  * the canonical dependency graph references only known IDs and is acyclic.

Requires an authenticated ``gh`` CLI. Standard library only.
"""

from __future__ import annotations

import argparse
import json
import subprocess
import sys

# Canonical dependencies from the implementation plan (section 12).
DEPENDENCIES: dict[str, list[str]] = {
    "R00": [],
    "R01": ["R00"],
    "R02": ["R00"],
    "R03": ["R00", "R02"],
    "R04": ["R03", "R01"],
    "R05": ["R04", "R02"],
    "R06": ["R05"],
    "R07": ["R05"],
    "R08": ["R07"],
    "R09": ["R07", "R06"],
    "R10": ["R07"],
    "R11": ["R05"],
    "R12": ["R00", "R01"],
    "R13": ["R03", "R01"],
    "R14": ["R06", "R08", "R09", "R10", "R11", "R12", "R13"],
    "R15": ["R14", "R01"],
}


def default_repo() -> str:
    owner = subprocess.run(
        ["gh", "api", "user", "--jq", ".login"],
        capture_output=True,
        text=True,
        check=True,
    ).stdout.strip()
    return f"{owner}/roundcube-mcp"


def fetch_issues(repo: str) -> list[dict]:
    proc = subprocess.run(
        [
            "gh",
            "issue",
            "list",
            "--repo",
            repo,
            "--state",
            "all",
            "--limit",
            "200",
            "--json",
            "number,title,labels,state",
        ],
        capture_output=True,
        text=True,
        check=True,
    )
    return json.loads(proc.stdout)


def remaining_after_toposort(deps: dict[str, list[str]]) -> list[str]:
    """Return nodes left over after Kahn's algorithm (empty when acyclic)."""
    indegree = {node: len(edges) for node, edges in deps.items()}
    dependents: dict[str, list[str]] = {node: [] for node in deps}
    for node, edges in deps.items():
        for dep in edges:
            dependents.setdefault(dep, []).append(node)

    queue = sorted(node for node, degree in indegree.items() if degree == 0)
    visited = 0
    while queue:
        node = queue.pop(0)
        visited += 1
        for child in dependents.get(node, []):
            indegree[child] -= 1
            if indegree[child] == 0:
                queue.append(child)

    if visited == len(deps):
        return []
    return sorted(node for node, degree in indegree.items() if degree > 0)


def main() -> int:
    parser = argparse.ArgumentParser(description="Verify the GitHub roadmap issues.")
    parser.add_argument(
        "--repo",
        default=None,
        help="OWNER/NAME (default: authenticated gh owner + /roundcube-mcp)",
    )
    args = parser.parse_args()

    errors: list[str] = []

    for rid, deps in DEPENDENCIES.items():
        for dep in deps:
            if dep not in DEPENDENCIES:
                errors.append(f"{rid} depends on unknown roadmap ID {dep}")

    leftover = remaining_after_toposort(DEPENDENCIES)
    if leftover:
        errors.append(f"dependency cycle among: {', '.join(leftover)}")

    try:
        repo = args.repo or default_repo()
        issues = fetch_issues(repo)
    except (subprocess.CalledProcessError, FileNotFoundError) as exc:
        print(f"FAIL: cannot list issues via gh: {exc}", file=sys.stderr)
        return 1

    found: dict[str, list[dict]] = {rid: [] for rid in DEPENDENCIES}
    for issue in issues:
        for rid in DEPENDENCIES:
            if issue["title"].startswith(f"[{rid}]"):
                found[rid].append(issue)

    for rid in sorted(DEPENDENCIES):
        matches = found[rid]
        if len(matches) != 1:
            errors.append(f"{rid}: expected exactly one issue, found {len(matches)}")
            continue
        issue = matches[0]
        labels = {label["name"] for label in issue["labels"]}
        if "roadmap" not in labels:
            errors.append(f"{rid} (#{issue['number']}): missing roadmap label")
        print(f"{rid}: #{issue['number']} {issue['state']}")

    if errors:
        for error in errors:
            print(f"FAIL: {error}", file=sys.stderr)
        return 1

    print(f"OK: {len(DEPENDENCIES)} roadmap issues verified in {repo}")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
