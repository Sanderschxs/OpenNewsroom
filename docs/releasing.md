# Prepare a preview

1. Update the version in the main plugin header, Plugin::VERSION, readme.txt and the first changelog entry. Update the preview label in README.md. Review the allowlist in scripts/package.py.
2. Run the tests in [CONTRIBUTING.md](../CONTRIBUTING.md). Build the ZIP twice in a clean checkout and compare the results. Check that the archive has a single opennewsroom folder, no secrets and no test fixtures.
3. Copy the verified ZIP and its checksum from dist into .github/preview. Commit that snapshot and keep it reachable. Use its full commit hash in both download links and the checksum link in README.md.
4. Run `python3 scripts/blueprint.py PACKAGE_COMMIT_SHA`. Review the generated JSON, commit it, and use that commit hash for the Playground links in README.md. Keep the referenced commits in history when merging.
5. On a disposable site, verify ZIP installation, activation, feed setup, duplicate handling, notes and the draft link. Check the Playground link in a new browser session. Review CI and confirm the candidate matches the package.
6. When approved, create a GitHub prerelease tagged with the version, paste the matching changelog notes and attach opennewsroom.zip and opennewsroom.zip.sha256. Check the download after publication. Directory submission is separate.

For a rollback, deactivate the preview and restore the previous plugin directory and matching database backup. Uninstalling deletes queue data.
