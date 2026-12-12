# Architecture

Laravel 13 serves HTTP routes, Fortify authentication, policies, and Eloquent persistence. Inertia 3 passes server data to React 19 and TypeScript. Tailwind 4 and shadcn/ui provide the application UI. The project is one Laravel deployment with MySQL in hosted environments. SQLite supports lightweight local use and isolated tests.

## Current request flow

- Fortify handles registration, login, email verification, and password recovery. Builder routes require a verified session.
- A user owns each website. Laravel scopes dashboard queries by owner and nested page bindings by site. The policies reject access outside that ownership boundary.
- Puck edits an allowlisted JSON document. The draft endpoint validates the complete document and saves it with a version condition. The standalone preview uses the same component registry through Puck’s renderer.
- Keep metadata, editing state, and saved page content distinct. Browser state can change before the next successful save. Preview always reads the persisted draft.
- The AI proposal job uses the Laravel queue and a provider interface. Generation and Puck review write to the proposal. An explicit apply checks current page versions and writes the affected drafts in one database transaction.

- Page edit requests use a separate queue job and share the structured OpenAI client with site generation. Each request records the saved document and its version. Page-scoped proposal and revision routes inherit verified-session authorization and resolve through the parent page.
- Draft saves, proposal applies, and revision restores use the same snapshot writer while holding a page lock. The prior document, its replacement source, and the new version are written in one transaction. Owner-only history compares an earlier document with the current saved draft.

- The site owns its theme. Puck and the preview renderer apply the same theme to the page root, and the Image and text section responds to the width of the rendered canvas.
- Image bytes live on the private `site-media` disk. An owner-authorized Laravel route serves uploads with their validated image type and private cache headers. Documents refer to image IDs. Draft and proposal saves verify that each image belongs to the website.
- Archiving removes images from new selections while keeping references usable in drafts, proposals, and revisions. The website and account deletion flows remove media from the corresponding storage directory.

## Publication

- The publishing screen shows saved pages and records a fingerprint of the site name, theme, and page identities, metadata, and draft versions. The publish transaction locks the site and its pages, checks that fingerprint and the publication version, verifies referenced images, and activates a new immutable snapshot.
- The public routes run without the dashboard's web middleware or Inertia session sharing. Customer hosts are under the configured publishing domain. A route-match guard rejects dashboard routes on those hosts. A separate Blade and React entry renders snapshots using the same component registry and theme styles as private previews.
- Public images are authorized by the active snapshot's manifest and streamed from the private disk. Reference IDs resolve to the original immutable uploads. Public page and image responses use `no-store` so follow-up requests reflect unpublish and rollback. Unpublish clears the live pointer. Rollback moves it to a saved publication.

- The publication fingerprint includes search metadata. The customer HTML head uses the active snapshot for the title and description and generates the canonical URL from the configured customer host and snapshot homepage. Earlier snapshots use their saved page and site names if they lack search metadata.

- Public contact submissions resolve against the named contact section in the active snapshot. An origin check, request rate limit, and honeypot guard the stateless JSON route. The submission is stored under the owning site while holding the publication lock. Owners read messages through a separate authenticated inbox.

- The Puck registry and validator support bounded widget slots in Two columns. Asset collection traverses section items and slots when validating ownership and capturing publication manifests. Published and private previews use the same header, footer, and block renderers. Embeds use allowlisted provider URLs and load on visitor interaction.

## Hosting direction

Deploy the first hosted app through Ploi with HTTPS, real mail delivery, MySQL backups, and a restore procedure. Use a supervised database queue worker for generation. Move to Redis when queue volume calls for it. Back up the database and private media together. The current media disk is local, with R2 a candidate when deployment needs shared object storage. Laravel serves published snapshots. Review Cloudflare delivery when traffic justifies it, while preserving unpublish and rollback behavior.

Use wildcard DNS and TLS for the publishing domain and keep the dashboard host outside it. Keep session cookies host-only. Carry forward the page ownership invariant if team workspaces replace user ownership.
