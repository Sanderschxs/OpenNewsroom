=== OpenNewsroom ===
Tags: editorial, newsroom, rss, atom, drafts
Requires at least: 6.2
Requires PHP: 7.4
Stable tag: 0.3.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html

Monitor public RSS and Atom feeds, review editorial leads, and create drafts in WordPress.

== Description ==

OpenNewsroom provides an editorial desk for independent newsrooms. Configure public sources, check feed health, organize leads by status and priority, and create manual drafts. Optional AI-assisted drafting is disabled by default, requires a compatible provider account and server-side credentials, and runs only on an explicit editor action.

The plugin never automatically publishes articles. Matching evidence fragments and similarity suggestions are not independent fact checks. Editors must verify claims, rights, privacy and publication dates.

This is a preview release. Test in a staging environment.

== Installation ==

1. On a staging site, check that PHP SimpleXML is enabled. Go to Plugins > Add New Plugin > Upload Plugin and choose opennewsroom.zip.
2. Activate OpenNewsroom.
3. Open OpenNewsroom > Sources & settings and configure your own permitted public RSS or Atom feeds.
4. Save settings and run a scan from the Editorial desk. Review each source before drafting.

== External services ==

Source monitoring makes HTTP requests to administrator-configured public feeds. Article fetching for AI drafting is restricted to eligible same-origin sources. Do not configure private feed URLs, credentials or sensitive material.

If explicitly configured and requested by an editor, the plugin sends readable source text, the headline, feed timestamp and drafting instructions to OpenAI or Google Gemini. The provider may charge for use. Operators must follow their provider's terms and privacy policies. Provider secrets are kept in server-side configuration, not stored by the plugin.

OpenAI: https://openai.com/policies/
Google Gemini: https://ai.google.dev/gemini-api/terms

== Frequently Asked Questions ==

= Does it publish automatically? =

No. It creates draft posts only; editors make all publication decisions.

= Is an AI subscription required? =

No. Feed monitoring and manual drafting work without an AI provider.

= What is stored? =

Feed URLs, source headline/date hints, source health, the last 15 scan reports, queue status, private notes and draft source/evidence metadata. Uninstall removes settings and queue data but retains existing posts and their associated attribution and review metadata.

== Changelog ==

= 0.3.0 =
* First-run instructions for administrators and editors.
* Open the linked WordPress post from the draft confirmation.
* Updated installation and troubleshooting instructions.

= 0.2.0 =
* Editorial dashboard, review state, notes, priorities, filters and pagination.
* Up to 12 feeds in rotating batches, source health, scan history and improved queue retention.
* URL normalization and empty-feed parsing, stronger concurrent-operation protection.
* Extended tests and WordPress smoke-test workflow.

= 0.1.0 =
* Initial preview.
