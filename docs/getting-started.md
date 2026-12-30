# Your first story

Use a **staging site** that you can reset. This preview has no production security audit. For upgrades, back up your database and plugin folder before replacing anything. Keep the existing folder name. Deleting the plugin through WordPress removes its queue and settings.

## Set up one feed

1. Ask the administrator to confirm WordPress 6.2+, PHP 7.4+, SimpleXML and outbound HTTP access.
2. In **Plugins → Add New Plugin → Upload Plugin**, select the installation file named `opennewsroom.zip`. Leave it zipped. Install and activate it.
3. Go to **OpenNewsroom → Sources & settings**. Paste one public RSS or Atom URL you have permission to monitor. Avoid tokens and private links. Use the final feed address because redirects are disabled.
4. Keep hourly scans and AI disabled for the first test. Choose **Save settings**, then **Scan next sources**.

## Review a lead

Open a headline and check the original publication date, attribution and context. Choose **Start review** to let colleagues know who is checking it. Under **Edit note or priority**, record a question such as “Does the closure cover cyclists?” and save. Notes are visible to other authorized editors.

Choose **Create draft → Open post**. A manual draft contains a starting prompt and a source link. Replace the prompt with your own reporting, check the source link and inspect the review panel. Save the draft. The plugin never publishes it. To find it again, use **Drafts linked** on the desk.

## Troubleshooting

| Symptom | Next step |
| --- | --- |
| WordPress cannot find a valid plugin | Choose the installation ZIP, not the GitHub source archive or an outer CI artifact. Look for `opennewsroom/opennewsroom.php` inside. |
| No menu or setup button | Ask an administrator to configure sources. The desk requires both edit_posts and edit_others_posts. |
| Feed check failed | Check **Scan history** for HTTP errors, redirects or invalid XML. Confirm SimpleXML is enabled. |
| A feed is reachable but the queue is empty | Review the age window, duplicate count and filters. Check **All statuses**. For more than six sources, scan again to rotate through the list. |
| A linked post is missing | Check your editing permissions and WordPress Trash before creating another draft. |

Read [the editorial workflow](editorial-workflow.md) and [optional AI data handling](providers.md) before using real source material.
