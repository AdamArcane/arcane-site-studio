# Data model

| Table   | Current fields and constraints                                                                                                                                                             |
| ------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `users` | Laravel authentication identity, unique email, verification timestamp, and credentials.                                                                                                    |
| `sites` | Numeric ID, required owner `user_id`, name, optional JSON theme, and timestamps. Deleting the owner removes their sites.                                                                   |
| `pages` | Numeric ID, required parent `site_id`, title, per-site unique slug, JSON content, optional search title and description, draft version, and timestamps. Deleting a site removes its pages. |

`site_proposals` belongs to a site. It stores the brief, job status, per-site unique request ID, source page identities and draft versions, proposed page documents, and an optimistic review version. Deleting a site removes its proposals.

`page_edit_proposals` belongs to a page. It stores the edit instruction, per-page request key, queue status, source draft version and document, proposed document, and proposal review version.

`page_revisions` belongs to a page. It stores an immutable document snapshot keyed by the replaced draft version within that page. Every draft replacement creates a snapshot. New revision rows record the operation that superseded the version and the time it happened. Restoring an earlier document advances the same draft version and preserves the replaced content as another revision. Existing history entries keep their original versions and timestamps. Deleting a page removes its proposals and revisions.

`sites.theme` stores the brand and page background colors as six-digit hex values and the heading and body font presets. A null theme uses the default burgundy and white palette and the existing serif headings and sans-serif body. Theme changes leave page documents and draft versions intact.

`sites.chrome` stores optional shared header and footer settings, including a site-owned logo ID and ordered navigation and footer links. A null value preserves the original publication header.

`site_images` belongs to a site and stores a UUID, display filename, validated MIME type, and optional archive timestamp. A document stores that UUID in its section props. The bytes live on the private media disk under the owner and site IDs. Archived images remain resolvable by existing documents.

Site creation writes both a site and its initial Home page in one transaction. Page routes use numeric IDs and parent-scoped binding. Slugs are lower-case path segments reserved within each site. The initial Home page is editable like any other page. Owners choose a homepage each time they publish. The chosen homepage slug is captured in the publication and serves the public root path.

`draft_version` starts at 1. A full draft update matches the current version and increments it in the same database statement. A stale request receives HTTP 409. Updating a page’s title or slug leaves draft content and draft version intact.

Content uses a Puck root and an ordered list of sections. The Two columns block adds bounded widget arrays in its left and right props. Older flat documents retain the same representation. Persisted component identifiers and field keys are compatibility boundaries. Add a document version and migration before introducing breaking schema changes.

`site_publications` belongs to a site. An immutable JSON snapshot stores the site name, theme, homepage slug, ordered page titles, slugs, search metadata, and documents, optional header and footer settings, and an image manifest keyed by UUID. The manifest includes images in gallery rows, columns, and the site logo. Image bytes remain in the private media disk and are immutable for the lifetime of the site.

A site reserves its unique `public_subdomain` on first publish. `live_publication_id` identifies the active snapshot within the site's own publications. A null live pointer takes public routes offline and retains the subdomain reservation and publication history. The owner-side operations update this pointer under a site lock and increment `publication_version`. Site deletion cascades to snapshots.

`contact_submissions` belongs to a site and records the publication ID, captured page title and form heading, the visitor's name, email and message, and the received timestamp. Messages remain available in the site inbox after a different publication goes live. Deleting the site cascades to its messages.

Future migrations can introduce custom domains and AI usage tracking when the corresponding workflows need them.
