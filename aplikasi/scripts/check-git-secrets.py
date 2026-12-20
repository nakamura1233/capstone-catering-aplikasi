#!/usr/bin/env python3
"""Pemeriksaan lokal sebelum commit; hanya melaporkan nama file, bukan isinya."""

import os
import re
import subprocess
import sys
from pathlib import PurePosixPath


def git(*args):
    return subprocess.check_output(["git", *args])


def paths(payload):
    return {os.fsdecode(item.strip(b"\n")) for item in payload.split(b"\0") if item.strip(b"\n")}


def sensitive_path(path):
    name = PurePosixPath(path).name.lower()
    return (
        name in {".env", ".envrc", "auth.json", "id_rsa", "id_ed25519"}
        or (name.startswith((".env.", ".env-")) and name != ".env.example")
        or ".sqlite" in name
        or (path.startswith("aplikasi/") and name.endswith(".sql"))
        or name.endswith((".pem", ".key", ".p12", ".pfx", ".sql.gz", ".dump", ".log"))
    )


def main():
    if sys.argv[1:] not in ([], ["--only-app"]):
        sys.exit("Cara pakai: python3 aplikasi/scripts/check-git-secrets.py [--only-app]")
    os.chdir(os.fsdecode(git("rev-parse", "--show-toplevel")).rstrip("\n"))
    index = paths(git("ls-files", "--cached", "-z"))
    staged = paths(git("diff", "--cached", "--diff-filter=ACMR", "--name-only", "-z"))
    history = paths(git("log", "--all", "--format=", "--name-only", "-z"))
    errors = []
    for scope, names in (("index", index), ("riwayat lokal", history)):
        errors.extend((scope + ": path sensitif", p) for p in sorted(names) if sensitive_path(p))
    if sys.argv[1:]:
        errors.extend(("di luar daftar rilis aplikasi", p) for p in sorted(staged) if p != ".gitignore" and not p.startswith("aplikasi/"))
    pattern = re.compile(
        rb"(?m)^\s*(?:export\s+)?APP_KEY\s*=\s*['\"]?base64:[A-Za-z0-9+/]{40,}={0,2}\s*['\"]?\s*$"
        rb"|^\s*(?:export\s+)?(?:CATERING_(?:TEST_)?DB_(?:ROOT_)?PASSWORD|DB_PASSWORD)\s*=\s*['\"]?[0-9a-fA-F]{32,}['\"]?\s*$"
        rb"|\b(?:gh[pousr]_[A-Za-z0-9]{35,}|github_pat_[A-Za-z0-9_]{30,})\b"
        rb"|-----BEGIN (?:OPENSSH |RSA |EC |DSA |ENCRYPTED )?PRIVATE KEY-----"
    )
    for path in sorted(staged):
        blob = git("cat-file", "blob", ":" + path)
        if b"\0" not in blob and pattern.search(blob):
            errors.append(("pola rahasia pada isi staged", path))
    for reason, path in errors:
        print(f"BLOKIR [{reason}]: {path!r}", file=sys.stderr)
    if any(p.startswith(("artefak/", "SIA/", "DTA/")) for p in index | history):
        print("PERHATIAN: riwayat repo memuat artefak proyek; jangan jadikan repo ini publik tanpa audit dan izin.")
    if not errors:
        print(f"Lulus pemeriksaan terbatas: path index/riwayat lokal, pola rahasia pada {len(staged)} file staged.")
    return bool(errors)


if __name__ == "__main__":
    sys.exit(main())
