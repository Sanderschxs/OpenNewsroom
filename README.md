# OpenNewsroom

An evidence-first WordPress plugin for small independent newsrooms. Monitor your chosen RSS and Atom feeds, organize leads in an editorial desk, and prepare manual or optionally AI-assisted drafts. Editors remain responsible for verification and publication.

**Current version: 0.2.0 (preview).** Test on a staging site before use. This project has not undergone a production security audit.

## Features

- A responsive editorial desk with status counts, search, source and priority filters, and pagination.
- Review workflow: new, in review, draft linked, dismissed. Set private notes and high priority, and see who started a review.
- Monitor up to 12 public RSS/Atom feeds in rotating batches of six, manually or via opt-in hourly WP-Cron.
- Per-source health indicators, the last 15 scan reports, duplicate and date-window diagnostics.
- URL fingerprinting, similar-title hints, and a bounded queue that preserves unresolved editorial work before evicting old closed tips.
- Manual drafts without an AI account. Optional editor-triggered AI drafts with server-side OpenAI or Gemini credentials, bounded requests, source-origin restrictions, and evidence-format checks.
- Review metadata and source links. No automatic publishing, telemetry, bundled credentials, or private newsroom configurations.

## Install

Requires WordPress 6.2+, PHP 7.4+ with SimpleXML, and outbound HTTP for the configured feeds.

1. Download the source archive, extract it, and place the plugin directory at `wp-content/plugins/opennewsroom/`. The directory must directly contain `opennewsroom.php`. An installation ZIP can also be generated with the packaging script below.
2. Activate OpenNewsroom in the WordPress Plugins screen.
3. An administrator opens **OpenNewsroom → Sources & settings** and adds their own public RSS/Atom feeds.
4. Save settings, return to **Editorial desk**, and select **Scan next sources**. If more than six sources are configured, another scan continues with the remaining sources.
5. Review the original sources, add notes and create drafts after verifying the tips. Publish manually using normal WordPress workflow.

Existing 0.1 queues and configured sources are retained when updating; new review fields are initialized on read. WP-Cron depends on site traffic and hosting configuration. Reachability is not fact verification, and unknown feed dates remain unknown.

## Optional model providers

AI is off by default. AI drafting requires an explicit editor action and may incur provider charges. See [configuration and data handling](docs/providers.md). Only eligible, same-origin source text is sent to the configured provider on that action. A draft can be created without any provider.

## Development and packaging

Run where PHP and SimpleXML are installed:

```sh
find . -name '*.php' -print0 | xargs -0 -n1 php -l
php tests/run.php
python3 scripts/package.py
```

The CI workflow runs the core and editorial unit tests and a disposable WordPress installation smoke test with mocked feed responses, without live publisher or AI traffic. The WordPress smoke test may also be run using WP-CLI against a **disposable** local WordPress site: `wp eval-file tests/wordpress-smoke.php --user=YOUR_TEST_ADMIN`.

Packaging creates `dist/opennewsroom.zip` with the plugin directory, runtime files, documentation, and license. See [CONTRIBUTING.md](CONTRIBUTING.md), [editorial workflow](docs/editorial-workflow.md), and [SECURITY.md](SECURITY.md).

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
