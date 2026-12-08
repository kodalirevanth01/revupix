#!/usr/bin/env python3
"""Guarded R03 update for an existing Lightsail installation. No database writes."""
import argparse
import datetime
import grp
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import sys
import tempfile

BASE = "f8ca16696d9975018962983cedce981c0977c860"
RUNTIME = (
    "app/account-allowance.php", "app/admin-api.php", "app/auto-wait.php",
    "app/brand-settings.php", "app/experience.php", "app/product.php",
    "app/r03-entitlements.php", "app/r03-owner.php",
    "bin/check-r03.php", "modules/brand/app/premium-api.php",
    "modules/brand/public/assets/premium.js", "modules/brand/public/index.php",
    "public/api.php", "public/app.php", "public/assets/admin.js",
    "public/assets/r03-owner.js", "public/assets/studio.js",
    "public/brand/assets/premium.js", "public/product-api.php",
)
TEST = "tests/r03-owner-unit.php"
DOC = "docs/R03_OWNER_RELEASE.md"
HELPER = "deployment/r03-update.py"
NEW = {"app/r03-entitlements.php", "app/r03-owner.php", "bin/check-r03.php",
       "public/assets/r03-owner.js"}
PREREQUISITES = (
    "app/r02-mail.php", "app/r02-mail-api.php", "app/r02-cleanup-care.php",
    "app/operations.php", "app/processing.php", "bin/migrate-r02-email.php",
    "modules/brand/app/r01-upload.php", "modules/brand/app/r02-brand-care.php",
    "modules/brand/app/studio-api.php", "modules/brand/app/studio-export.php",
    "modules/brand/app/engine.php", "public/assets/r02-email.js",
    "public/assets/r01-ui-contrast.css", "public/assets/saas-themes.css",
    "public/assets/saas-themes.js", "public/brand/assets/studio-v3.js",
    "modules/brand/public/assets/studio-v3.js",
)
BACKUPS = Path("/var/backups")

def digest(data):
    return hashlib.sha256(data).hexdigest()

def equal(a, b):
    return a is not None and b is not None and a.replace(b"\r\n", b"\n") == b.replace(b"\r\n", b"\n")

def index_normalize(data):
    if data is None:
        return None
    return re.sub(rb'assets/studio-v3(?:-httpfix-[0-9]+)?\.js(?:\?[^"\s]+)?',
                  b'assets/studio-v3.js', data.replace(b"\r\n", b"\n"))

def safe_path(root, rel):
    current = root
    for part in Path(rel).parts:
        if part in (".", "..", "/"):
            raise RuntimeError("Unsafe path: " + rel)
        current = current / part
        if current.is_symlink():
            raise RuntimeError("Refusing symlink: " + rel)
    return current

def file_bytes(path):
    if not path.exists():
        return None
    if not path.is_file():
        raise RuntimeError("Not a regular file: " + str(path))
    return path.read_bytes()

def git(repo, *args):
    return subprocess.check_output(
        ["git", "-c", "safe.directory=" + str(repo), "-C", str(repo), *args]
    )

def service_guard():
    if os.geteuid() != 0:
        raise RuntimeError("Use sudo for apply or rollback.")
    for service in ("apache2", "revupix-worker"):
        state = subprocess.check_output(
            ["systemctl", "show", "-p", "ActiveState", "--value", service],
            text=True).strip()
        if state not in ("inactive", "failed"):
            raise RuntimeError("Stop " + service + " after active jobs finish. State: " + state)

def write_atomic(path, data, mode, uid, gid):
    path.parent.mkdir(parents=True, exist_ok=True)
    fd, name = tempfile.mkstemp(prefix=".r03-", dir=path.parent)
    try:
        with os.fdopen(fd, "wb") as handle:
            handle.write(data)
            handle.flush()
            os.fsync(handle.fileno())
        os.chmod(name, mode)
        os.chown(name, uid, gid)
        os.replace(name, path)
    finally:
        if os.path.exists(name):
            os.unlink(name)

def restore(root, backup, manifest):
    # Refuse to overwrite intervening changes; restore only verified deployment files.
    for rel, item in manifest.items():
        if rel not in RUNTIME:
            raise RuntimeError("Unexpected backup path: " + rel)
        target = safe_path(root, rel)
        current = file_bytes(target)
        current_hash = None if current is None else digest(current)
        if current_hash not in (item["before"], item["after"]):
            raise RuntimeError("Rollback conflict: " + rel)
        if item["before"] is not None:
            old = file_bytes(safe_path(backup, rel))
            if old is None or digest(old) != item["before"]:
                raise RuntimeError("Invalid backup: " + rel)
    for rel, item in reversed(list(manifest.items())):
        target = safe_path(root, rel)
        if item["before"] is None:
            if target.exists():
                target.unlink()
        else:
            old = file_bytes(safe_path(backup, rel))
            write_atomic(target, old, item["mode"], item["uid"], item["gid"])
    print("R03 source rollback completed. Database and storage untouched.")

def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--repo", default="/home/ubuntu/revupix-source")
    parser.add_argument("--root", default="/srv/revupix")
    parser.add_argument("--ref", default="refs/remotes/origin/development/r03-owner-directory")
    action = parser.add_mutually_exclusive_group(required=True)
    action.add_argument("--check", action="store_true")
    action.add_argument("--apply", action="store_true")
    action.add_argument("--rollback")
    args = parser.parse_args()
    root = Path(args.root).resolve(strict=True)
    if not (root / "public/app.php").is_file() or not (root / "config/local.php").is_file():
        raise RuntimeError("Not the existing Revupix application root.")
    if args.apply or args.rollback:
        service_guard()
        if root != Path("/srv/revupix"):
            raise RuntimeError("Production apply/rollback is restricted to /srv/revupix.")
    if args.rollback:
        backup = Path(args.rollback).resolve(strict=True)
        if backup.parent != BACKUPS or not backup.name.startswith("revupix-r03-"):
            raise RuntimeError("Choose an R03 backup directory under /var/backups.")
        manifest = json.loads((backup / "manifest.json").read_text())
        if manifest["root"] != str(root):
            raise RuntimeError("Backup was created for another root.")
        restore(root, backup, manifest["files"])
        return

    repo = Path(args.repo).resolve(strict=True)
    revision = git(repo, "rev-parse", "--verify", args.ref + "^{commit}").decode().strip()
    subprocess.run(["git", "-c", "safe.directory=" + str(repo), "-C", str(repo),
                    "merge-base", "--is-ancestor", BASE, revision], check=True)
    changed = set(git(repo, "diff", "--name-only", "--no-renames", BASE, revision).decode().splitlines())
    expected = set(RUNTIME) | {TEST, DOC, HELPER}
    if changed != expected:
        raise RuntimeError("Unexpected release contents. Review differences: " +
                           ", ".join(sorted(changed ^ expected)))
    print("R03 revision:", revision)
    errors = []
    payload = {}
    for rel in PREREQUISITES:
        actual = file_bytes(safe_path(root, rel))
        wanted = git(repo, "show", revision + ":" + rel)
        if not equal(actual, wanted):
            errors.append("R02 prerequisite missing or different: " + rel)
    for rel in RUNTIME:
        path = safe_path(root, rel)
        actual = file_bytes(path)
        new = git(repo, "show", revision + ":" + rel)
        old = None if rel in NEW else git(repo, "show", BASE + ":" + rel)
        matches_old = actual is None if old is None else equal(actual, old)
        if rel == "modules/brand/public/index.php" and actual is not None:
            matches_old = matches_old or index_normalize(actual) == index_normalize(old)
        if equal(actual, new):
            print("CURRENT", rel)
        elif matches_old:
            payload[rel] = new
            print("UPDATE ", rel)
        else:
            errors.append("Different live version: " + rel)
    if errors:
        print("\n".join(errors), file=sys.stderr)
        raise RuntimeError("Preflight stopped. No source files were changed. Reconcile the live baseline first.")
    php = shutil.which("php8.3") or shutil.which("php")
    if not php:
        raise RuntimeError("PHP CLI not found.")
    with tempfile.TemporaryDirectory(prefix="revupix-r03-stage-") as tmp:
        stage = Path(tmp)
        for rel in (*RUNTIME, TEST):
            dest = stage / rel
            dest.parent.mkdir(parents=True, exist_ok=True)
            dest.write_bytes(git(repo, "show", revision + ":" + rel))
            if rel.endswith(".php"):
                subprocess.run([php, "-l", str(dest)], check=True)
            if rel.endswith(".js") and shutil.which("node"):
                subprocess.run(["node", "--check", str(dest)], check=True)
        subprocess.run([php, str(stage / TEST)], check=True)
    print("Preflight passed. R02 source prerequisites and R03 syntax/unit checks verified.")
    if args.check:
        print("No source or database files changed.")
        return
    if not payload:
        print("All R03 source files are already current.")
        return

    backup = BACKUPS / ("revupix-r03-" + datetime.datetime.now().strftime("%Y%m%d-%H%M%S-%f"))
    backup.mkdir(mode=0o700)
    manifest = {}
    for rel, new in payload.items():
        path = safe_path(root, rel)
        old = file_bytes(path)
        if old is not None:
            st = path.stat()
            dest = backup / rel
            dest.parent.mkdir(parents=True, exist_ok=True)
            shutil.copy2(path, dest)
            mode, uid, gid = st.st_mode & 0o777, st.st_uid, st.st_gid
        else:
            mode, uid, gid = 0o644, 0, grp.getgrnam("www-data").gr_gid
        manifest[rel] = {"before": None if old is None else digest(old), "after": digest(new),
                         "mode": mode, "uid": uid, "gid": gid}
    (backup / "manifest.json").write_text(json.dumps(
        {"root": str(root), "revision": revision, "files": manifest}, indent=2))
    try:
        for rel, new in payload.items():
            item = manifest[rel]
            write_atomic(safe_path(root, rel), new, item["mode"], item["uid"], item["gid"])
    except Exception:
        restore(root, backup, manifest)
        raise
    print("R03 source update applied. Backup:", backup)
    print("Run the read-only bin/check-r03.php as www-data before starting Apache and the worker.")

if __name__ == "__main__":
    try:
        main()
    except (RuntimeError, OSError, subprocess.CalledProcessError, ValueError) as exc:
        print("STOP:", exc, file=sys.stderr)
        sys.exit(1)
