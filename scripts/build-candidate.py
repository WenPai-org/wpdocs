#!/usr/bin/env python3
"""Build or smoke-check a deterministic wpdocs ZIP from the committed Git tree."""

from __future__ import annotations

import argparse
import hashlib
import io
import os
import re
import subprocess
import time
import zipfile
from pathlib import Path

PLUGIN_SLUG = "wpdocs"
MAIN_FILE = "wpdocs.php"
EXPECTED_UPDATE_URI = "https://updates.wenpai.net"
RUNTIME_ROOTS = (
	"assets/",
	"languages/",
	"src/",
	"lib/wenpai-admin-ui/",
	"lib/git-it-write/",
	"vendor/",
)
RUNTIME_FILES = {
	"wpdocs.php",
	"bisheng.json",
	"uninstall.php",
	"readme.txt",
	"LICENSE",
}
SKIP_FILES = {
	"lib/wenpai-admin-ui/phpcs.xml.dist",
	"lib/wenpai-admin-ui/VENDOR_MANIFEST.sha256",
	"vendor/bin/yaml-lint",
	"vendor/erusev/parsedown-extra/.travis.yml",
	"vendor/erusev/parsedown-extra/phpunit.xml.dist",
}
FORBIDDEN_PREFIXES = (
	"lib/plugin-update-checker/",
	"lib/updatepulse-updater/",
	"lib/wenpai-admin-ui/scripts/",
	"lib/wenpai-admin-ui/prototypes/",
	"lib/wenpai-admin-ui/docs/",
	"lib/wenpai-admin-ui/tokens/",
	"lib/wenpai-admin-ui/tools/",
	"vendor/erusev/parsedown-extra/test/",
	"tests/",
	"docs/",
	"scripts/",
	"prototypes/",
	".forgejo/",
	".tushuo/",
	".github/",
	"node_modules/",
	".tmp-giw/",
)
FORBIDDEN_EXACT = {
	"composer.json",
	"composer.lock",
}
REQUIRED_RUNTIME_PATHS = (
	"wpdocs.php",
	"bisheng.json",
	"uninstall.php",
	"readme.txt",
	"LICENSE",
	"vendor/autoload.php",
	"lib/git-it-write/includes/publisher.php",
	"lib/wenpai-admin-ui/php/load.php",
	"languages/wpdocs.pot",
)


def git(repo: Path, *args: str) -> bytes:
	return subprocess.check_output(("git", "-C", str(repo), *args))


def is_runtime_path(name: str) -> bool:
	if name in SKIP_FILES or name in FORBIDDEN_EXACT or name.startswith(FORBIDDEN_PREFIXES):
		return False
	parts = name.split("/")
	if any(part.startswith(".") for part in parts):
		return False
	if "__pycache__" in parts or parts[-1].endswith((".pyc", ".bak")):
		return False
	if name in RUNTIME_FILES:
		return True
	return any(name.startswith(p) for p in RUNTIME_ROOTS)


def tracked_runtime_files(repo: Path) -> list[tuple[str, str]]:
	entries: list[tuple[str, str]] = []
	for raw in git(repo, "ls-tree", "-rz", "--full-tree", "HEAD").split(b"\0"):
		if not raw:
			continue
		metadata, raw_name = raw.split(b"\t", 1)
		mode, object_type, _oid = metadata.decode("ascii").split()
		name = raw_name.decode("utf-8")
		if object_type != "blob":
			continue
		if is_runtime_path(name):
			entries.append((mode, name))

	tracked_names = {n for _m, n in entries}
	vendor_dir = repo / "vendor"
	if vendor_dir.is_dir():
		for f in vendor_dir.rglob("*"):
			if f.is_file():
				rel = f.relative_to(repo).as_posix()
				if rel not in tracked_names and is_runtime_path(rel):
					entries.append(("100644", rel))
	entries.sort(key=lambda pair: pair[1].encode("utf-8"))
	names = [name for _mode, name in entries]

	for req in REQUIRED_RUNTIME_PATHS:
		if req not in names:
			raise SystemExit(f"candidate zip missing required file {req}")
	if not any(n.startswith("lib/wenpai-admin-ui/") for n in names):
		raise SystemExit("candidate zip missing lib/wenpai-admin-ui/")
	for name in names:
		if name.startswith(FORBIDDEN_PREFIXES) or name in FORBIDDEN_EXACT or name in SKIP_FILES:
			raise SystemExit(f"refusing forbidden path in zip: {name}")
	return entries


def header_version(repo: Path) -> str:
	text = git(repo, "show", f"HEAD:{MAIN_FILE}").decode("utf-8")
	m = re.search(r"^ \* Version:\s*(.+)$", text, re.M)
	if not m:
		raise SystemExit(f"no Version header in {MAIN_FILE}")
	return m.group(1).strip()


def validate_metadata(repo: Path, version: str) -> None:
	plugin = git(repo, "show", f"HEAD:{MAIN_FILE}").decode("utf-8")
	readme = git(repo, "show", "HEAD:readme.txt").decode("utf-8")
	const = re.search(r"define\(\s*'WPDOCS_VERSION'\s*,\s*'([^']+)'\s*\)", plugin)
	stable = re.search(r"^Stable tag:\s*(\S+)\s*$", readme, re.M)
	header = re.search(r"^ \* Version:\s*(\S+)\s*$", plugin, re.M)
	for label, match in (
		("plugin header", header),
		("WPDOCS_VERSION", const),
		("Stable tag", stable),
	):
		actual = match.group(1) if match else "<missing>"
		if actual != version:
			raise SystemExit(f"{label} mismatch: expected {version}, got {actual}")
	uri = re.search(r"^ \* Update URI:\s*(\S+)\s*$", plugin, re.M)
	if not uri or uri.group(1) != EXPECTED_UPDATE_URI:
		raise SystemExit(f"Update URI must remain {EXPECTED_UPDATE_URI}")


def zip_datetime(epoch: int) -> tuple[int, int, int, int, int, int]:
	epoch = max(epoch, 315532800)
	utc = time.gmtime(epoch)
	return (utc.tm_year, utc.tm_mon, utc.tm_mday, utc.tm_hour, utc.tm_min, utc.tm_sec - utc.tm_sec % 2)


def write_deterministic_zip(
	target: Path | io.BytesIO,
	repo: Path,
	entries: list[tuple[str, str]],
	timestamp: tuple[int, int, int, int, int, int],
) -> None:
	with zipfile.ZipFile(target, "w", compression=zipfile.ZIP_DEFLATED, compresslevel=9) as zf:
		for mode, name in entries:
			disk_path = repo / name
			if name.startswith("vendor/") and disk_path.is_file():
				data = disk_path.read_bytes()
			else:
				data = git(repo, "show", f"HEAD:{name}")
			arc = f"{PLUGIN_SLUG}/{name}"
			info = zipfile.ZipInfo(arc, timestamp)
			info.create_system = 3
			info.external_attr = ((0o755 if mode == "100755" else 0o644) & 0xFFFF) << 16
			info.compress_type = zipfile.ZIP_DEFLATED
			zf.writestr(info, data, compress_type=zipfile.ZIP_DEFLATED, compresslevel=9)


def verify_zip_archive(source: Path | io.BytesIO) -> list[str]:
	with zipfile.ZipFile(source, "r") as zf:
		bad_crc = zf.testzip()
		if bad_crc is not None:
			raise SystemExit(f"corrupted zip entry failed CRC check: {bad_crc}")
		entries = zf.namelist()

	prefix = f"{PLUGIN_SLUG}/"
	for entry in entries:
		if not entry.startswith(prefix):
			raise SystemExit(f"unexpected zip entry outside {prefix}: {entry}")
		rel = entry[len(prefix) :]
		if not rel:
			continue
		if rel.startswith(FORBIDDEN_PREFIXES) or rel in FORBIDDEN_EXACT or rel in SKIP_FILES:
			raise SystemExit(f"forbidden path leaked into zip: {entry}")
		if any(part.startswith(".") for part in rel.split("/")):
			raise SystemExit(f"hidden dotfile leaked into zip: {entry}")

	entry_set = set(entries)
	for req in REQUIRED_RUNTIME_PATHS:
		expected_arc = f"{PLUGIN_SLUG}/{req}"
		if expected_arc not in entry_set:
			raise SystemExit(f"verified zip missing required entry: {expected_arc}")
	return entries


def main() -> int:
	ap = argparse.ArgumentParser(description=__doc__)
	ap.add_argument("--version", help="default: header Version")
	ap.add_argument("-o", "--output", type=Path, help="Explicit output ZIP path")
	ap.add_argument("--output-dir", type=Path, default=Path("dist"))
	ap.add_argument("--archive-name")
	ap.add_argument("--check", action="store_true", help="Run offline metadata and in-memory ZIP smoke validation")
	args = ap.parse_args()

	repo = Path(__file__).resolve().parents[1]
	version = args.version or header_version(repo)
	validate_metadata(repo, version)
	entries = tracked_runtime_files(repo)

	source_date_epoch = int(
		os.environ.get("SOURCE_DATE_EPOCH", git(repo, "show", "-s", "--format=%ct", "HEAD").strip())
	)
	timestamp = zip_datetime(source_date_epoch)

	if args.check:
		buf = io.BytesIO()
		write_deterministic_zip(buf, repo, entries, timestamp)
		raw_zip = buf.getvalue()
		buf.seek(0)
		verify_zip_archive(buf)
		digest = hashlib.sha256(raw_zip).hexdigest()
		print(
			f"OK (--check): plugin={PLUGIN_SLUG} version={version} "
			f"files={len(entries)} zip_bytes={len(raw_zip)} sha256={digest}"
		)
		return 0

	if args.output is not None:
		out = args.output
	else:
		name = args.archive_name or f"{PLUGIN_SLUG}-{version}-candidate.zip"
		out = args.output_dir / name

	out.parent.mkdir(parents=True, exist_ok=True)
	if out.exists():
		out.unlink()
	write_deterministic_zip(out, repo, entries, timestamp)
	verify_zip_archive(out)

	digest = hashlib.sha256(out.read_bytes()).hexdigest()
	sha_path = out.parent / f"{out.name}.sha256"
	sha_path.write_text(f"{digest}  {out.name}\n", encoding="ascii")
	recorded = sha_path.read_text(encoding="ascii").strip().split()[0]
	if recorded != digest:
		raise SystemExit(f"sha256 sidecar verification failed for {out.name}")
	print(f"archive={out}")
	print(f"sha256={digest}")
	print(f"files={len(entries)}")
	return 0


if __name__ == "__main__":
	raise SystemExit(main())
