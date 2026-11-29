#!/usr/bin/env python3
"""Actual Git inventories, deterministic ZIP bytes and packaging safety failures."""
import importlib.util
from pathlib import Path
import subprocess
import tempfile
import unittest
import zipfile

spec = importlib.util.spec_from_file_location("release_builder", Path(__file__).resolve().parents[1] / "tools/build-release.py")
builder = importlib.util.module_from_spec(spec)
spec.loader.exec_module(builder)


class ReleasePackaging(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory(prefix="10t-packaging-")
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name)
        self.source = self.root / "source"
        self.source.mkdir()
        subprocess.run(["git", "init", "-q", self.source], check=True)
        (self.source / "includes").mkdir()
        for name in builder.ROOT_FILES | {"includes/class-plugin.php", "tests/private.php", "tools/private.py"}:
            path = self.source / name
            path.parent.mkdir(exist_ok=True)
            path.write_text("fixture " + name)
        subprocess.run(["git", "-C", self.source, "add", "."], check=True)
        (self.source / "ROADMAP.md").write_text("LOCAL_SECRET")
        (self.source / "AGENTS.md").write_text("LOCAL_SECRET")
        self.out = self.root / "wordpress-github-updater.zip"

    def build(self):
        return builder.build(self.source, self.out, allow_dirty=True)

    def test_inventory_bytes_and_reproducibility(self):
        result = self.build()
        with zipfile.ZipFile(self.out) as archive:
            expected = {builder.SLUG + "/" + name for name in builder.ROOT_FILES | {"includes/class-plugin.php"}}
            self.assertEqual(set(archive.namelist()), expected)
            self.assertIsNone(archive.testzip())
            for name in expected:
                self.assertEqual(archive.read(name), (self.source / name.split("/", 1)[1]).read_bytes())
        first = self.out.read_bytes()
        self.out.unlink()
        for path in self.source.rglob("*.php"):
            path.touch()
        self.assertEqual(self.build()["sha256"], result["sha256"])
        self.assertEqual(first, self.out.read_bytes())
        with self.assertRaises(FileExistsError):
            self.build()
        self.assertEqual(first, self.out.read_bytes())

    def test_dirty_source_requires_explicit_override(self):
        with self.assertRaisesRegex(ValueError, "dirty"):
            builder.build(self.source, self.out)
        self.assertFalse(self.out.exists())

    def test_tracked_planning_files_always_rejected(self):
        subprocess.run(["git", "-C", self.source, "add", "ROADMAP.md"], check=True)
        with self.assertRaisesRegex(ValueError, "planning"):
            self.build()
        self.assertFalse(self.out.exists())

    def test_untracked_or_missing_runtime_rejected(self):
        extra = self.source / "includes/new.php"
        extra.write_text("NEW_RUNTIME")
        with self.assertRaisesRegex(ValueError, "inventory"):
            self.build()
        extra.unlink()
        (self.source / "includes/class-plugin.php").unlink()
        with self.assertRaisesRegex(ValueError, "inventory"):
            self.build()
        self.assertFalse(self.out.exists())

    def test_symlink_and_hardlink_rejected(self):
        path = self.source / "includes/class-plugin.php"
        path.unlink()
        path.symlink_to(self.source / "README.md")
        with self.assertRaisesRegex(ValueError, "symlink"):
            self.build()
        path.unlink()
        path.hardlink_to(self.source / "README.md")
        with self.assertRaisesRegex(ValueError, "links"):
            self.build()
        self.assertFalse(self.out.exists())

    def test_output_inside_checkout_or_wrong_asset_rejected(self):
        with self.assertRaisesRegex(ValueError, "Output"):
            builder.build(self.source, self.source / self.out.name, allow_dirty=True)
        with self.assertRaisesRegex(ValueError, "Output"):
            builder.build(self.source, self.root / "source-archive.zip", allow_dirty=True)


if __name__ == "__main__":
    unittest.main()
