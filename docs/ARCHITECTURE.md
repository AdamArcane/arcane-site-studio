# Architecture

Laravel 13 serves HTTP routes, Fortify authentication, policies, and Eloquent persistence. Inertia 3 passes server data to React 19 and TypeScript. Tailwind 4 and shadcn/ui provide the application UI. The project is one Laravel deployment with MySQL in hosted environments. SQLite supports lightweight local use and isolated tests.

## Current request flow

- Fortify handles registration, login, email verification, and password recovery. Builder routes require a verified session.
- A user owns each website. Laravel scopes dashboard queries by owner and nested page bindings by site. The policies reject access outside that ownership boundary.
- Puck edits an allowlisted JSON document. The draft endpoint validates the complete document and saves it with a version condition. The standalone preview uses the same component registry through Puck’s renderer.
- Keep metadata, editing state, and saved page content distinct. Browser state can change before the next successful save. Preview always reads the persisted draft.
- The AI proposal job uses the Laravel queue and a provider interface. Generation and Puck review write to the proposal. An explicit apply checks current page versions and writes the affected drafts in one database transaction.
- The proposal walkthrough keeps answers in browser state and requests a server-validated, owner-authorized brief for review. Only the final edited brief is persisted with the proposal and sent to the provider. Existing brief submissions remain compatible. The generator follows business, personal, or other site goals and does not require a contact page.

- Page edit requests use a separate queue job and share the structured OpenAI client with site generation. Each request records the saved document and its version. Page-scoped proposal and revision routes inherit verified-session authorization and resolve through the parent page.
- AI page edits expose allowlisted text fields from additional blocks and nested widgets as block-ID and field-path pairs. The server applies only paths present in the captured source, preserves protected properties and validates the complete resulting document before review.
- Draft saves, proposal applies, and revision restores use the same snapshot writer while holding a page lock. The prior document, its replacement source, and the new version are written in one transaction. Owner-only history compares an earlier document with the current saved draft.

- The site owns its theme. Puck and the preview renderer apply the same theme to the page root, and the Image and text section responds to the width of the rendered canvas.
- Image bytes live on the private `site-media` disk. An owner-authorized Laravel route serves uploads with their validated image type and private cache headers. Documents refer to image IDs. Draft and proposal saves verify that each image belongs to the website.
- The media disk can use local storage or a private Cloudflare R2 bucket. R2 uses the S3 adapter with unsupported ACL headers removed on upload; bucket access stays private and Laravel continues to stream authorized images. Changing the driver requires copying existing object keys and verifying them before the switch.
- Archiving removes images from new selections while keeping references usable in drafts, proposals, and revisions. The website and account deletion flows remove media from the corresponding storage directory.
- Header and footer settings and all Puck editors use the shared asset picker. Inline uploads use the existing owner-authorized media endpoint with a JSON response. The returned image joins the editor’s media list immediately, and choosing it writes its ID through the existing form or draft flow.

## Publication

- The publishing screen shows saved pages and records a fingerprint of the site name, theme, and page identities, metadata, and draft versions. The publish transaction locks the site and its pages, checks that fingerprint and the publication version, verifies referenced images, and activates a new immutable snapshot.
- The public routes run without the dashboard's web middleware or Inertia session sharing. Customer hosts are under the configured publishing domain. A route-match guard rejects dashboard routes on those hosts. A separate Blade and React entry renders snapshots using the same component registry and theme styles as private previews.
- Public images are authorized by the active snapshot's manifest and streamed from the private disk. Reference IDs resolve to the original immutable uploads. Public page and image responses use `no-store` so follow-up requests reflect unpublish and rollback. Unpublish clears the live pointer. Rollback moves it to a saved publication.

- The publication fingerprint includes search metadata. The customer HTML head uses the active snapshot for the title and description and generates the canonical URL from the configured customer host and snapshot homepage. Earlier snapshots use their saved page and site names if they lack search metadata.

- Public contact submissions resolve against the named contact section in the active snapshot. An origin check, request rate limit, and honeypot guard the stateless JSON route. The submission is stored under the owning site while holding the publication lock. Owners read messages through a separate authenticated inbox.

- The Puck registry and validator support bounded widget slots in Two columns. Asset collection traverses section items and slots when validating ownership and capturing publication manifests. Published and private previews use the same header, footer, and block renderers. Embeds use allowlisted provider URLs and load on visitor interaction.

- The block inspector uses Puck’s selected item and replacement action so presentation edits share the existing undo, redo, draft version, and revision flow. Block Style edits shared presentation props for the whole block. Style edits block-specific appearance props. Each reset restores the settings in its own tab. PHP validates the optional presentation presets and unique anchors. Publication capture filters draft-only blocks from the page tree before building its media manifest.

- The shared draft editor adds a pencil to Puck’s selected block action bar. The pencil opens the compact inspector panel and moves focus to its heading. The compact inspector keeps a Close button visible while its fields scroll. Closing switches back to the canvas and returns focus to the toolbar’s inspector toggle while preserving Puck’s selection. The inspector reads Puck’s selection for both page sections and nested widgets.
- Empty block prompts render only in Puck edit mode. Their Edit content action selects the block by its ID, including widgets nested in columns, and opens the shared inspector on Content. The prompts derive from editable props and require no stored data.
- The shared React icon picker searches the installed Lucide catalog. Selections use plain `lucide:Name` identifiers and render bundled SVG components. The catalog loads on demand when opened or when a saved page renders a selected icon. Social links uses it alongside domain-based defaults. The Style tab updates Social links appearance through the same Puck action as other style edits and retains the stored properties, including support for legacy icon size presets.
- Call to action uses the shared picker for its optional `linkIcon` prop. The common block renderer displays the icon in the canvas, previews, and published pages. AI edits carry the prop forward for retained CTA blocks.
- CTA appearance uses an optional, allowlisted `ctaStyle` object on the block. The Style tab writes these overrides through the same Puck action used by the other inspector controls. The shared renderer applies them through scoped CSS variables with theme fallbacks and uses the hover palette for keyboard focus. Publication captures the overrides with the document, and AI copy edits carry them forward for retained CTA blocks.
- The React inspector and Laravel validator read the same `style-registry.json`. It defines which controls each block offers, along with their permitted units, ranges, and values. Blocks store internal overrides in `contentStyle`, with CTA retaining `ctaStyle`. Shared outer overrides live in `presentation.container`. The common renderer applies the stored values in the editor, preview, and published page.
- Social links color fields pair the browser swatch picker with a hex input. The editor keeps incomplete text in the field and writes a valid six-digit color to Puck when the user presses Enter or leaves the field. Reset restores the automatic color.

## Deployment models

Use the same Laravel application, Puck document format, and publication snapshots for self-hosted installations and the Arcane Tech hosted service. Operators configure their own app and publishing hostnames, database, storage, queue, and mail. AI workflows use credentials configured by the operator. Manual building, previewing, publishing, and the contact inbox must work independently of Arcane Tech accounts, billing, and infrastructure.

Apply the hosted service’s plans, quotas, and managed provisioning at the boundary of the operations they govern. Keep those policies out of stored site documents and the shared editor and renderer. When adding a hosted integration, document how the affected workflow behaves on a self-hosted installation and which services the operator configures.

## Hosting direction

Deploy the first hosted app through Ploi with HTTPS, real mail delivery, MySQL backups, and a restore procedure. Use a supervised database queue worker for generation. Move to Redis when queue volume calls for it. Back up the database and private media together. The current media disk is local, with R2 a candidate when deployment needs shared object storage. Laravel serves published snapshots. Review Cloudflare delivery when traffic justifies it, while preserving unpublish and rollback behavior.

Use wildcard DNS and TLS for the publishing domain and keep the dashboard host outside it. Keep session cookies host-only. Carry forward the page ownership invariant if team workspaces replace user ownership.
