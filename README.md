![OpenNewsroom. From the first lead to a working draft.](.github/media/masthead.png)

OpenNewsroom gives small newsrooms one place in WordPress to follow RSS and Atom feeds, decide who is covering a story and start a draft with the original source attached. You can use the entire workflow without an AI account. Editors decide what gets published.

**[Try the browser demo](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/Sanderschxs/OpenNewsroom/0933e4fad73393a3465d4ac43464087a22955b25/demo/blueprint.json)** · **[Download the installation ZIP](https://raw.githubusercontent.com/Sanderschxs/OpenNewsroom/65f31cb483be75aa90709e2d8c494a5a7d54c66f/.github/preview/opennewsroom.zip)** · [Setup guide](docs/getting-started.md) · [What's new](CHANGELOG.md)

> **0.3.0 preview** · Start on a staging site. This plugin has not had a production security audit. Requires WordPress 6.2+, PHP 7.4+ and SimpleXML.

## Try a story

The [WordPress Playground demo](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/Sanderschxs/OpenNewsroom/0933e4fad73393a3465d4ac43464087a22955b25/demo/blueprint.json) opens a temporary desk with three fictional leads. No live feeds or API keys are configured. The example source pages exist only inside the demo.

1. Open the **River crossing** headline. Look for a missing detail in the notice.
2. Select **Start review**. Use **Edit note or priority** to record the question you want to ask the council.
3. Choose **Create draft → Open post**. Check the source link and the editorial note in the review panel. Save your changes as a draft.

![Illustration of the desk with a high-priority bridge story in review and a note asking about the cycle path.](.github/media/editorial-desk.png)

*Illustration of a configured desk with sample data. The demo starts with an offline queue.*

## Install on a test site

Download **[opennewsroom.zip](https://raw.githubusercontent.com/Sanderschxs/OpenNewsroom/65f31cb483be75aa90709e2d8c494a5a7d54c66f/.github/preview/opennewsroom.zip)** ([SHA-256](https://raw.githubusercontent.com/Sanderschxs/OpenNewsroom/65f31cb483be75aa90709e2d8c494a5a7d54c66f/.github/preview/opennewsroom.zip.sha256)). Use the prepared ZIP directly. GitHub's **Code → Download ZIP** contains the development repository.

1. As an administrator, open **Plugins → Add New Plugin → Upload Plugin**, select the ZIP, install it and activate OpenNewsroom.
2. Under **OpenNewsroom → Sources & settings**, enter a public feed you have permission to monitor, one URL per line. Save settings.
3. Choose **Scan next sources**. Open the original before drafting. If nothing appears, see the [troubleshooting table](docs/getting-started.md#troubleshooting).

**Upgrading?** Back up the database and plugin folder first. Replace the old version in place. Uninstalling clears settings and the queue.

## How the desk works

| Task | What to expect |
| --- | --- |
| Follow sources | Up to 12 public feeds, six per scan in rotation. Scan manually or opt in to hourly WP-Cron. Timing depends on site traffic and hosting. |
| Plan coverage | Filter by source, status or priority. Search headlines and notes. See who started a review and flag possible duplicates. |
| Check a scan | Inspect per-source health and the last 15 reports. A full queue preserves unresolved leads and flags deferred items. |
| Start writing | Manual drafts include the source URL. AI drafting is optional, requires server-side configuration and may incur provider charges. |

There is no telemetry or automatic publication. A reachable feed, a similar headline or a matching quotation cannot establish accuracy. Verify dates, facts, attribution and rights before publishing. See the [editorial workflow](docs/editorial-workflow.md) and [external services and data handling](docs/providers.md).

## Give feedback

[Report a bug or suggest a change](https://github.com/Sanderschxs/OpenNewsroom/issues/new). Tell us which step was difficult and what you expected. Keep private sources, credentials and personal information out of public reports. For sensitive issues follow [SECURITY.md](SECURITY.md).

[Roadmap](ROADMAP.md) · [Contributing and tests](CONTRIBUTING.md) · [Release process](docs/releasing.md) · [GPL-2.0-or-later](LICENSE)
