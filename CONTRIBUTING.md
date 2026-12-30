# Contributing

OpenNewsroom is an early preview. Contributions that improve source reliability, privacy, accessibility, localization, and WordPress integration tests are welcome.

- Search issues first. Include the environment/version, reproduction steps and expected behavior.
- Do not share credentials, private source texts, account information or personal information in issues.
- Keep fixes small and include or update tests. Run PHP lint, `php tests/run.php`, and the disposable WordPress smoke test when modifying the plugin integration.
- Never add automatic publication or weaken evidence and permission checks without a clear design discussion.
- By contributing, you agree to license your contribution under GPL-2.0-or-later and confirm you have the right to contribute it.

The repository does not yet have a promised maintenance or response SLA.

## Local checks

With PHP, SimpleXML and Python 3 installed, run from the project root:

```sh
find . -name '*.php' -print0 | xargs -0 -n1 php -l
php tests/run.php
python3 scripts/package.py
```

The build produces `dist/opennewsroom.zip` and its SHA-256 checksum. The package uses an explicit allowlist. Add new runtime files to it. Keep demo data outside the installation ZIP.

GitHub Actions also installs the ZIP on a fresh WordPress site and runs a smoke test with mocked feed responses. The smoke test changes users, posts, settings and the queue. Run it only on a disposable installation with this build activated. From the repository root use `wp eval-file tests/wordpress-smoke.php --path=/path/to/disposable-wordpress --user=YOUR_TEST_ADMIN`.
