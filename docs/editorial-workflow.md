# Editorial workflow

1. Configure eligible original sources with permission to access them. Respect publisher terms, copyright, request limits and privacy.
2. Scan. The queue contains source headlines, URLs and date hints, not scraped articles. Tracking-only URL parameters and default ports are normalized for stable fingerprints. Up to six of twelve configured feeds are attempted per scan; a rotating cursor continues with the next batch.
3. Inspect source health and scan reports for failures. A reachable feed does not establish accuracy. Use status, source, headline/note search and priority filters to find work.
4. Start review to show who is handling a tip. Add an editorial note or mark a time-sensitive tip high priority. Review ownership is informational, not an exclusive edit lock. Notes are local and visible to permitted editors, and accompany generated posts as private review metadata.
5. Open the original source and compare existing coverage. Similarity is a warning, not a determination that two stories are identical. Dismiss irrelevant tips or restore them later.
6. Create a manual draft, or (if enabled) explicitly request an AI-assisted draft from an eligible, currently configured same-origin source page. Redirects fail closed. AI hold decisions leave the tip available for manual review.
7. The draft's source link and private editor metabox help you check claims. Matching text fragments are only a structural evidence check; they do not prove accuracy, completeness or originality. Independently validate the headline, excerpt, dates, quotes, names, context and publication permissions. Do not publish sensitive or unverified claims.
8. Rewrite as needed and publish manually using normal WordPress roles and workflow.

The queue is capped at 300 entries under normal operation. When full, old **closed** tips are evicted first. If every tip is unresolved, newly detected tips are deferred; the report explains this. Closed tips can return if their history is evicted and the feed still lists them. Draft fingerprints help avoid repeat drafts for posts still available to the query, including trashed posts. A similar title from a different URL is not automatically rejected.

The last 15 scan reports and last result per configured feed are stored locally. In an update from 0.1, existing queue rows are kept and given defaults for note, priority and review state.

OpenNewsroom does not send emails, auto-publish, process PDFs, or verify facts independently. Use a staging site before processing real sources.
