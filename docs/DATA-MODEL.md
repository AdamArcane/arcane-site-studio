# Data model

| Table   | Current fields and constraints                                                                                                                      |
| ------- | --------------------------------------------------------------------------------------------------------------------------------------------------- |
| `users` | Laravel authentication identity, unique email, verification timestamp, and credentials.                                                             |
| `sites` | Numeric ID, required owner `user_id`, name, and timestamps. Deleting the owner removes their sites.                                                 |
| `pages` | Numeric ID, required parent `site_id`, title, per-site unique slug, JSON content, draft version, and timestamps. Deleting a site removes its pages. |

`site_proposals` belongs to a site. It stores the brief, job status, per-site unique request ID, source page identities and draft versions, proposed page documents, and an optimistic review version. Deleting a site removes its proposals.

Site creation writes both a site and its initial Home page in one transaction. Page routes use numeric IDs and parent-scoped binding. Slugs are lower-case path segments reserved within each site. The initial Home page is an ordinary editable page. A routable homepage designation belongs to the publication milestone.

`draft_version` starts at 1. A full draft update matches the current version and increments it in the same database statement. A stale request receives HTTP 409. Updating a page’s title or slug leaves draft content and draft version intact.

Content currently uses a flat Puck document with a root object and an ordered list of sections. Persisted component identifiers and field keys are compatibility boundaries. Add a document version and migration before introducing breaking schema changes.

Future migrations can introduce site themes, asset references, revision history, public snapshots, domains, form submissions, and AI usage tracking when the corresponding workflows need them.
