#!/usr/bin/env python3
"""Build a deterministic WordPress ZIP from an explicit runtime allowlist."""
import hashlib
import re
from pathlib import Path
from zipfile import ZipFile, ZipInfo, ZIP_DEFLATED

ROOT = Path(__file__).resolve().parents[1]
OUT = ROOT / "dist" / "opennewsroom.zip"
FILES = (
    "opennewsroom.php", "uninstall.php", "LICENSE", "readme.txt", "CHANGELOG.md",
    "assets/admin.css", "includes/class-admin.php", "includes/class-core.php",
    "includes/class-editorial.php", "includes/class-plugin.php", "includes/class-providers.php",
    "docs/getting-started.md", "docs/editorial-workflow.md", "docs/providers.md",
)

def build():
    versions = []
    for path, pattern in [
        ("opennewsroom.php", r"^ \* Version: ([0-9.]+)$"),
        ("includes/class-plugin.php", r"const VERSION = '([0-9.]+)';"),
        ("readme.txt", r"^Stable tag: ([0-9.]+)$"),
        ("CHANGELOG.md", r"^## ([0-9.]+)"),
    ]:
        match = re.search(pattern, (ROOT / path).read_text(encoding="utf-8"), re.M)
        if not match:
            raise ValueError(f"Missing version in {path}")
        versions.append(match[1])
    if len(set(versions)) != 1:
        raise ValueError(f"Inconsistent plugin versions: {versions}")
    contents = {}
    for name in sorted(FILES):
        path = ROOT / name
        if path.resolve() != path or not path.is_file():
            raise ValueError(f"Invalid package path: {name}")
        contents["opennewsroom/" + name] = path.read_bytes()
    OUT.parent.mkdir(exist_ok=True)
    with ZipFile(OUT, "w") as archive:
        for name, payload in contents.items():
            item = ZipInfo(name, date_time=(2020, 1, 1, 0, 0, 0))
            item.create_system = 3
            item.compress_type = ZIP_DEFLATED
            item.external_attr = 0o100644 << 16
            archive.writestr(item, payload)
    with ZipFile(OUT) as archive:
        if archive.namelist() != list(contents) or any(
            archive.read(name) != data for name, data in contents.items()
        ):
            raise ValueError("ZIP verification failed")
    digest = hashlib.sha256(OUT.read_bytes()).hexdigest()
    OUT.with_suffix(".zip.sha256").write_text(f"{digest}  {OUT.name}\n", encoding="ascii")
    print(f"Verified OpenNewsroom {versions[0]} ({len(contents)} files) SHA-256 {digest}")

if __name__ == "__main__":
    build()
