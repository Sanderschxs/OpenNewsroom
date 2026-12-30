# Changelog

## 0.3.0 (preview)
- Guide new teams from their first feed to a draft. Editors see who can configure feeds, and the scan button appears once a source is set.
- Open a newly created or linked post from the confirmation message if you have permission to edit it.
- Add a browser demo with fictional leads, a staging guide and a version-checked installation package.
- Keep existing settings, source data and posts. No database migration or new external service is required.

## 0.2.0
- Responsive editorial desk with searchable, paginated queues, priority and source filters, and overview cards.
- Start review, return to new, dismiss, restore, add private notes, assign review ownership by starting review, and link draft posts.
- Monitor up to twelve feeds in rotating batches of six; show source health, date-window and duplicate counts, queue-full warnings, and the last fifteen scan reports.
- Preserve unresolved tips when the bounded queue fills; retain older 0.1 queue data and initialize review metadata without rewriting existing posts.
- Improve URL normalization, empty RSS handling, namespaced RSS dates, stale operation lock recovery and draft duplicate checks (including trashed posts).
- Distinguish provider hold decisions, reject AI drafting from removed configured sources, and check daily request allowance before article retrieval.
- Add editorial unit tests, a disposable WordPress integration smoke-test workflow, WordPress-style readme, and reproducible installation ZIP script.

## 0.1.0
- Initial standalone preview derived from an editorial newsroom workflow.
- Configurable RSS/Atom monitoring, bounded queue, URL fingerprints and title similarity hints.
- Manual draft creation and optional evidence-structured AI drafts.
- Documentation, source attribution and core test suite.
- Automatic publication, site-specific integrations, and private branding are excluded.
