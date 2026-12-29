#!/usr/bin/env python3
"""Build a WordPress-installable ZIP containing only intended runtime files."""
from pathlib import Path
from zipfile import ZipFile, ZipInfo, ZIP_DEFLATED

ROOT = Path(__file__).resolve().parents[1]
OUT = ROOT / "dist" / "opennewsroom.zip"
FILES = ["opennewsroom.php", "uninstall.php", "LICENSE", "README.md", "readme.txt", "CHANGELOG.md"]
for folder in ("includes", "assets", "docs"):
    FILES.extend(p.relative_to(ROOT).as_posix() for p in (ROOT / folder).rglob("*") if p.is_file() and not p.is_symlink())
OUT.parent.mkdir(exist_ok=True)
with ZipFile(OUT, "w", compression=ZIP_DEFLATED) as archive:
    for name in sorted(FILES):
        item = ZipInfo(f"opennewsroom/{name}", date_time=(2020, 1, 1, 0, 0, 0))
        item.compress_type = ZIP_DEFLATED
        item.external_attr = 0o100644 << 16
        archive.writestr(item, (ROOT / name).read_bytes())
with ZipFile(OUT) as archive:
    assert archive.testzip() is None
    assert "opennewsroom/opennewsroom.php" in archive.namelist()
print(f"Verified package: {OUT} ({len(FILES)} files)")
