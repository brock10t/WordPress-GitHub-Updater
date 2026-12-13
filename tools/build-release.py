#!/usr/bin/env python3
"""Build a deterministic uploaded release asset from this Git checkout (development only)."""
import argparse
import hashlib
import os
from pathlib import Path
import re
import stat
import subprocess
import sys
import zipfile

SLUG = "wordpress-github-updater"
DOCS = {"PUBLISHING.md", "USER-GUIDE.md", "README.md", "ARCHITECTURE.md", "DEVELOPMENT.md", "DESIGN.md"}
ROOT_FILES = DOCS | {SLUG + ".php"}
OPTIONAL_FILES = {"LICENSE", "LICENSE.md", "LICENSE.txt"}


def git(source, *args):
    return subprocess.check_output(["git", "-C", str(source), *args], stderr=subprocess.PIPE)


def regular_bytes(source, name):
    path = source / name
    if path.resolve() != path or not stat.S_ISREG(path.lstat().st_mode):
        raise ValueError("Release inputs must be regular files without symlinks: " + name)
    descriptor = os.open(path, os.O_RDONLY | os.O_NOFOLLOW)
    with os.fdopen(descriptor, "rb") as stream:
        info = os.fstat(stream.fileno())
        if not stat.S_ISREG(info.st_mode) or info.st_nlink != 1 or info.st_size > 20 * 1024 * 1024:
            raise ValueError("Unsupported release input type, links or size: " + name)
        data = stream.read(20 * 1024 * 1024 + 1)
        if len(data) != info.st_size:
            raise ValueError("Release input changed while reading: " + name)
        return data


def build(source, output, allow_dirty=False):
    source = Path(source).resolve(strict=True)
    output = Path(output).absolute()
    if Path(git(source, "rev-parse", "--show-toplevel").decode().strip()).resolve() != source:
        raise ValueError("Source must be the Git checkout root.")
    tracked = set(git(source, "ls-files", "-z").decode().rstrip("\0").split("\0"))
    if {"ROADMAP.md", "AGENTS.md"} & tracked:
        raise ValueError("Local planning files are tracked; stop and correct repository policy first.")
    dirty = bool(git(source, "status", "--porcelain", "--untracked-files=normal"))
    if dirty and not allow_dirty:
        raise ValueError("Checkout is dirty. Commit/review it first, or use --allow-dirty for a development artifact.")
    selected = ROOT_FILES | (OPTIONAL_FILES & tracked) | {
        name for name in tracked if name.startswith("includes/") and name.endswith(".php")
    }
    if not ROOT_FILES <= tracked or not any(name.startswith("includes/") for name in selected):
        raise ValueError("Required runtime files or public documentation are missing from Git.")
    # Never silently omit a newly created or ignored runtime component.
    actual_php = {path.relative_to(source).as_posix() for path in (source / "includes").rglob("*.php")}
    if actual_php != {name for name in selected if name.startswith("includes/")}:
        raise ValueError("Runtime PHP inventory differs from tracked inputs; review missing/untracked files first.")
    if output.name != SLUG + ".zip" or source == output or source in output.parents:
        raise ValueError("Output must be wordpress-github-updater.zip outside the checkout.")
    if not output.parent.is_dir():
        raise ValueError("Output directory must already exist.")
    payloads = {}
    total = 0
    for name in sorted(selected):
        archive_name = SLUG + "/" + name
        if len(archive_name) > 240 or len(archive_name.split("/")) > 20 or not all(
            re.fullmatch(r"[A-Za-z0-9_.-]+", part) and part not in {".", ".."}
            for part in archive_name.split("/")
        ):
            raise ValueError("Unsupported release path: " + name)
        payloads[archive_name] = regular_bytes(source, name)
        total += len(payloads[archive_name])
    # Stored ZIPs avoid compressor-version variability and the compressed-byte limit.
    if total > 45 * 1024 * 1024 or len(payloads) > 5000:
        raise ValueError("Release exceeds package limits.")
    # Exclusive creation: never overwrite an existing artifact, even with --allow-dirty.
    with output.open("xb") as stream:
        try:
            with zipfile.ZipFile(stream, "w", compression=zipfile.ZIP_STORED, allowZip64=False) as archive:
                for name, data in payloads.items():
                    entry = zipfile.ZipInfo(name, date_time=(1980, 1, 1, 0, 0, 0))
                    entry.create_system = 3
                    entry.external_attr = (stat.S_IFREG | 0o644) << 16
                    archive.writestr(entry, data)
        except BaseException:
            output.unlink()
            raise
    return {"asset": str(output), "files": len(payloads), "bytes": output.stat().st_size,
            "sha256": hashlib.sha256(output.read_bytes()).hexdigest(), "dirty_source": dirty}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--output", required=True, type=Path)
    parser.add_argument("--source", type=Path, default=Path(__file__).resolve().parent.parent)
    parser.add_argument("--allow-dirty", action="store_true", help="Build a review-only artifact from a dirty checkout.")
    args = parser.parse_args()
    try:
        result = build(args.source, args.output, args.allow_dirty)
    except (OSError, ValueError, subprocess.CalledProcessError) as error:
        print("Release build failed: " + str(error), file=sys.stderr)
        return 1
    import json
    print(json.dumps(result, sort_keys=True))
    return 0


if __name__ == "__main__":
    sys.exit(main())
