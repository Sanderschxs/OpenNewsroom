# AI providers and data handling

AI is disabled by default; no model requests are made during feed scans. Operators must have an eligible provider account, permission to send source material, and a compatible model. Add the appropriate secret constant to your site's own server-side configuration (never to GitHub):
```php
define('OPENNEWSROOM_OPENAI_KEY', 'YOUR_OWN_SERVER_SIDE_KEY');
// or:
define('OPENNEWSROOM_GEMINI_KEY', 'YOUR_OWN_SERVER_SIDE_KEY');
```
Set the model and a daily request limit in the plugin. A limit of zero disables requests. The configured model must support structured JSON responses on the provider endpoint. There are no automatic retries or publishing actions. The local request count is not a spending limit; monitor provider-side charges separately.

Only the chosen provider receives the headline, feed timestamp, editorial instructions and up to 12,000 characters of readable source text. Do not send sensitive, confidential, copyrighted, or otherwise unauthorized source material. Evidence snippets are stored as private post metadata for editorial use. No secrets are stored by OpenNewsroom or passed to feed websites. Administrators control the configured sources; editorial users can request drafts.

The original source is fetched through WordPress's safe HTTP client only if its feed is still configured. Redirects are disabled, responses are bounded, and only same-origin article URLs qualify for AI drafting. These are defense-in-depth measures, not a substitute for securely configuring WordPress, network egress, access controls, or a full audit.
