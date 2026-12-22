# Data model

| Table      | Current fields and constraints                                                                                                                                                             |
| ---------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `users`    | Laravel authentication identity, unique email, verification timestamp, credentials, and the operator's `is_admin` flag.                                                                    |
| `passkeys` | Account-owned WebAuthn public credential records with a name and last-used timestamp. Deleting the account removes its passkeys.                                                           |
| `sites`    | Numeric ID, required owner `user_id`, name, optional JSON theme, and timestamps. Deleting the owner removes their sites.                                                                   |
| `pages`    | Numeric ID, required parent `site_id`, title, per-site unique slug, JSON content, optional search title and description, draft version, and timestamps. Deleting a site removes its pages. |

`sites.website_details` stores the private settings answers. Saving Website settings generates `sites.website_brief` from the answers when the site type and description are complete. Older websites can import answers from an earlier brief.

`page_generations` belongs to a site. It stores the requested title, path, and optional notes, job status, a per-site unique request ID, and the ID of the draft page the job created (cleared if that page is later deleted). The generated document is saved on the page, not here. Deleting a site removes its generation history. The earlier `site_proposals` table was dropped.

`assistant_messages` belongs to a site and a page. Each row is one turn: the owner's message, selected block ID, request key (unique per site), queue status, reply, and what the editor changed or left alone. The draft as sent and as changed are kept only until the editor applies the change. Deleting the page or site removes its rows.

`page_edit_proposals` is left from the earlier review-then-apply flow and is no longer read or written.

`page_revisions` belongs to a page. It stores an immutable document snapshot keyed by the replaced draft version within that page. An assistant change or restore always creates a snapshot. Editor autosaves share one snapshot, holding the draft as it was before the session, for 10 minutes from when it was taken. A publication or another kind of replacement ends the session. Version numbers in history can therefore skip. New revision rows record the operation that superseded the version and the time it happened. Restoring an earlier document advances the same draft version and preserves the replaced content as another revision. Existing history entries keep their original versions and timestamps. Deleting a page removes its edit proposals and revisions.

`sites.theme` stores the brand and page background colors as six-digit hex values and the heading and body font presets. A null theme uses the default burgundy and white palette and the existing serif headings and sans-serif body. Theme changes leave page documents and draft versions intact.

`sites.chrome` stores optional shared header and footer settings, including a site-owned logo ID and ordered navigation and footer links. A null value preserves the original publication header. The layout keys (`headerLayout`, `headerTone`, `headerSticky`, `headerHidden`, `headerTitleHidden`, `headerButton`, `footerLayout`, `footerTone`, `footerCopyright`, `socialLinks`) are optional, and a missing key keeps the original look, so older snapshots need no migration.

`pages.show_in_header` (default true) and `pages.show_in_footer` (default false) place a page in the automatic menus. Snapshot page entries copy both; entries without them use the same defaults.

`site_images` belongs to a site and stores a UUID, display filename, validated MIME type, and optional archive timestamp. A document stores that UUID in its section props. The bytes live on the private media disk under the owner and site IDs. Uploads are re-encoded before storage, which drops camera metadata, applies the JPEG orientation, and limits the longest side to 2560 pixels. Files stored before this change keep their original bytes. Archived images remain resolvable by existing documents. `bytes` records the stored size, backfilled from the media disk by migration, and the sum for a site is checked against its storage allowance under the site row lock when an image is added.

Site creation writes both a site and its initial Home page in one transaction. Page routes use numeric IDs and parent-scoped binding. Slugs are lower-case path segments reserved within each site. The initial Home page is editable like any other page. The nullable `sites.homepage_page_id` holds the private homepage choice, scoped to that site’s active pages. Archiving or deleting the selected page clears the choice. The publication captures the homepage slug to serve the public root. An individual homepage publish preserves the homepage's identity if its slug changes.

`draft_version` starts at 1. A full draft update matches the current version and increments it in the same database statement. A stale request receives HTTP 409. Updating a page’s title or slug leaves draft content and draft version intact.

Account-plan preview: `users.account_plan` and `account_plan_ends_at` are operator-owned entitlements when no native provider is selected. With Invoice Ninja enabled, `ninja_billing_accounts` links one Studio user to one verified client/contact; `ninja_subscriptions` maps native recurring invoice and plan IDs, interval, verified product/amount, paid-through date and synchronization status. Recurring IDs are unique. The authenticated provider read is authoritative for paid access; website deletion does not delete the account subscription.

`users.stripe_id` links an account to its Stripe customer. `subscriptions` and `subscription_items` are Laravel Cashier's copy of Stripe's state, updated by webhooks. A subscription's `type` is `site-{id}`, naming the website it pays for. Cancelled rows remain after a website is deleted; deleting the account removes them.

Content uses a Puck root and an ordered list of sections. The Two columns block adds bounded widget arrays in its left and right props. Older flat documents retain the same representation. Persisted component identifiers and field keys are compatibility boundaries. Add a document version and migration before introducing breaking schema changes.

Text blocks can store a formatted body in the optional `bodyHtml` prop with `body` set to null. Laravel validates the markup and text length at save time. Existing plain `body` strings continue to render as literal text, including in revision and publication snapshots. The editor prepares an escaped rich-text value when opening old copy and preserves the plain representation when the body is untouched.

`site_publications` belongs to a site. An immutable JSON snapshot stores the site name, theme, homepage slug, ordered page titles, slugs, search metadata, and documents, optional header and footer settings, and an image manifest keyed by UUID. New page entries also store the page ID and approved draft version. Older entries can be looked up by published slug. The manifest includes images in gallery rows, columns, and the site logo. Image bytes remain in the private media disk and are immutable for the lifetime of the site.

A site reserves its unique `public_subdomain` on first publish. `live_publication_id` identifies the active snapshot within the site's own publications. A null live pointer takes public routes offline and retains the subdomain reservation and publication history. The owner-side operations update this pointer under a site lock and increment `publication_version`. Site deletion cascades to snapshots.

`pages.archived_at` marks an archived page; its slug stays reserved within the site.

`site_domains` holds at most one custom domain per site: `hostname`, `status` (`pending`, `securing`, or `active`), the TXT `token`, the provider's identifier, and the last problem. `claimed_hostname` is unique and set only once DNS proves control. `sites.custom_domains_enabled` is the operator's switch.

`contact_submissions` belongs to a site and records the publication ID, captured page title and form heading, the visitor's name, email and message, and the received timestamp. Messages remain available in the site inbox after a different publication goes live. Deleting the site cascades to its messages.

`analytics_days` holds views and visitors for each site and UTC day. `analytics_breakdowns` holds views for each site, day, kind (`page` or `referrer`), and value (a page path or a referring host). `analytics_visitors` holds salted one-day visitor hashes and is emptied of earlier days daily. All three cascade when the site is deleted and hold no address, browser, or visitor content.

`ai_usage_records` holds one row for each AI provider response that reports token usage: the account, website ID, request ID, operation, model, input and output tokens, and the cached and reasoning tokens included in those totals. It holds no prompt or output. Rows outlive the pages and websites they describe. `site_id` has no foreign key, and deleting an account clears `user_id`.

`sites.contact_notifications_enabled` (on by default), `contact_notification_email` (null for the account email), and `contact_notification_email_verified_at` hold each website's notification settings.

`contact_notifications` records each owner notification claimed for sending: the account, submission ID, and time. It has no foreign key to the submission, so deleting a message does not refund the allowance.

`ai_allowance_uses` holds one row for each AI request made while Plus is for sale: the account, website ID, allowance (`free` or `plus`), kind (`generation` or `edit`), request ID, and when it was counted. A failed request's row is deleted.

`contact_confirmations` records each confirmation claimed for sending: the account, submission ID, a SHA-256 hash of the recipient address, and the time. Neither table has a foreign key to the website or submission, so deleting those does not refund an allowance. Deleting the account removes both.
