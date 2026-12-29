# OpenNewsroom

An evidence-first WordPress plugin for small independent newsrooms. OpenNewsroom turns configured RSS/Atom sources into a bounded editorial queue, warns about potentially similar coverage, and lets editors create manual or optionally AI-assisted **drafts**. Publication always remains a manual WordPress editorial decision.

**Status:** 0.1.0, early preview. Not production-certified.

## Features
- Up to five administrator-configured public RSS/Atom feeds.
- Manual monitoring or opt-in hourly WP-Cron scanning, including per-scan diagnostics.
- URL fingerprinting and title-token similarity hints.
- Editorial queue with dismiss/restore and one draft per source fingerprint.
- Manual drafting without an AI account. Optional explicit AI-assisted drafting with configurable OpenAI or Gemini models, source-origin restrictions, bounded requests and a local evidence-format check.
- Source links and a private review metabox with evidence and limitations.
- No third-party analytics, bundled credentials, automated publishing, or private newsroom configurations.

## Install
Requires WordPress 6.2+, PHP 7.4+ with SimpleXML, and outbound HTTP for the configured feeds. Test on a staging installation first.

1. Download the source archive, extract it, and place the plugin directory at `wp-content/plugins/opennewsroom/`. The directory must directly contain `opennewsroom.php`.
2. Activate OpenNewsroom in the WordPress Plugins screen.
3. An administrator opens OpenNewsroom and sets their own RSS/Atom URLs.
4. Save, select **Scan now**, open original sources, and create drafts after reviewing tips. Optionally enable hourly scanning.

WP-Cron depends on site traffic and hosting configuration. A scan is bounded and may fail if a site blocks or redirects requests. Feed dates are reported as supplied; an unknown date is not treated as verified. See [editorial workflow](docs/editorial-workflow.md).

## Optional model providers
AI is off by default. AI drafting is optional, requires an explicit editor action and may incur provider charges. See [configuration and data handling](docs/providers.md). The plugin sends the readable source text and headline to the selected provider only on that action. A draft can be created without any provider.

## Development
Run locally where PHP and SimpleXML are installed:
```sh
find . -name '*.php' -print0 | xargs -0 -n1 php -l
php tests/run.php
```
See [CONTRIBUTING.md](CONTRIBUTING.md) and [SECURITY.md](SECURITY.md). Integration testing on a staging WordPress site is still needed. This is a new, compact extraction from an existing newsroom codebase; local-specific features, internal workflows, branding assets, bundled content, and unverified dependencies are deliberately not included.

## License
GPL-2.0-or-later. See [LICENSE](LICENSE).
