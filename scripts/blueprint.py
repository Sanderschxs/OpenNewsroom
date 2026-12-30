"""Generate the disposable Playground Blueprint for a verified package commit."""
import json
import re
import sys
from pathlib import Path

root = Path(__file__).resolve().parents[1]
commit = sys.argv[1]
if not re.fullmatch(r"[a-f0-9]{40}", commit):
    raise SystemExit("Pass the full commit SHA containing the preview ZIP.")
seed = (root / "demo/seed.php").read_text(encoding="utf-8")
code = seed.replace("<?php", """<?php
require_once '/wordpress/wp-load.php';
define('ONR_DISPOSABLE_DEMO', true);""", 1)
blueprint = {
    "$schema": "https://playground.wordpress.net/blueprint-schema.json",
    "landingPage": "/wp-admin/admin.php?page=opennewsroom",
    "login": True,
    "features": {"networking": False},
    "steps": [
        {"step": "installPlugin", "pluginData": {
            "resource": "url",
            "url": f"https://raw.githubusercontent.com/Sanderschxs/OpenNewsroom/{commit}/.github/preview/opennewsroom.zip"
        }, "options": {"activate": True}},
        {"step": "runPHP", "code": code}
    ]
}
(root / "demo/blueprint.json").write_text(json.dumps(blueprint, indent=2) + "\n", encoding="utf-8")
