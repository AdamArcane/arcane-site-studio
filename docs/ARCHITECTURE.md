# Architecture

Laravel 13 serves HTTP routes, Fortify authentication, policies, and Eloquent persistence. Inertia 3 passes server data to React 19 and TypeScript. Tailwind 4 and shadcn/ui provide the application UI. The project is one Laravel deployment with MySQL in hosted environments. DDEV and CI use MySQL 8.4, and Pest defaults to a separate MySQL test database so JSON storage behaves as it does when hosted. SQLite supports lightweight local use.

## Current request flow

The authenticated site layout uses the authorized site summary to display website navigation. The site show route is its Pages list, and website settings has its own owner-authorized route. Puck uses a standalone page editor layout with draft editing, preview, and page switching. Creating a blank page uses the same nested page endpoint and redirects to that page’s editor.

- Vite emits asset preload tags in the HTML. Keep the generated preload list out of HTTP response headers so a growing editor bundle can load behind both hosted and self-hosted FastCGI servers with standard header buffers.
- Fortify handles registration, login, email verification, and password recovery. Builder routes require a verified session.
- Fortify also provides WebAuthn sign-in and recent-session confirmation. A passkey requires authenticator user verification and is an alternative to the password and TOTP flow. Registration and removal require recent confirmation, and credentials belong to individual accounts. Each WebAuthn ceremony selects a dashboard origin from the explicit allowlist formed by `APP_URL` and `PASSKEYS_ADDITIONAL_URLS`. The request host and port can select a configured origin behind a TLS-terminating proxy. The browser must then prove that exact origin, and its hostname is the relying-party ID. Both deployment models use this configuration.
- A user owns each website. Laravel scopes dashboard queries by owner and nested page bindings by site. The policies reject access outside that ownership boundary.
- Puck edits an allowlisted JSON document. The draft endpoint validates the complete document and saves it with a version condition. The standalone preview uses the same component registry through Puck’s renderer.
- Below the dashboard’s 768 px breakpoint, the editor canvas uses the available width and its interactive preview uses mobile block visibility. Wider screens offer the canvas viewport switcher. Both deployment models use the same editor behavior.
- Keep metadata, editing state, and saved page content distinct. Browser state can change before the next successful save. Preview always reads the persisted draft.
- Authenticated site screens show the site name and back navigation in the app header. The editors use their own toolbar, and private draft previews put the app link above the rendered site. Public pages render the publication without app navigation.
- Link-in-bio generation maps provider link items into existing Button group and Social links props, with stacked layouts and empty social URLs for missing destinations. The normal Puck validator applies before saving.
- The page generation job uses the Laravel queue and a provider interface. It writes the new draft page and marks the request ready in one transaction, and never overwrites an existing page. DDEV runs its worker as a supervised local daemon.
- **Decision (2026-12-15):** generation creates one page at a time through **Add page**, and the result is saved straight to a private draft that opens in the editor. The multi-page proposal, its review screens, and the `site_proposals` table were removed; existing proposals were dropped by migration. **Add page** offers a single-page template, AI, or a blank page, so every new page is created from one place.
- Website settings stores the structured answers and the generated brief in one update. The generation endpoint validates the title, path, and notes, reads the saved brief under the site lock, and records the request before queueing it.

- Assistant turns use their own queue job and share the structured OpenAI client with page generation. Each turn records the page, draft snapshot, and reply. Assistant and revision routes inherit verified-session authorization and resolve through the parent page.
- The editor's right sidebar has **Edit** and **Assistant** tabs; below 1051px each opens in place of the canvas, without tabs. The assistant never writes drafts: the editor merges its change and saves through the normal draft route, so undo, version checks, and revisions apply. See [Editor assistant](AI-ENGINE.md#editor-assistant).
- AI page edits expose allowlisted text fields from additional blocks and nested widgets as block-ID and field-path pairs. The server applies only paths present in the captured source, preserves protected properties and validates the complete resulting document before review.
- Draft saves, including saves of assistant changes, and revision restores use the same snapshot writer while holding a page lock. The prior document, its replacement source, and the new version are written in one transaction. Editor autosaves advance the version on every save but add a revision only when a new editing session starts. Owner-only history compares an earlier document with the current saved draft.

- Fonts are bundled by Vite at build time (`laravel-vite-plugin` Bunny provider, files served from the app, no runtime third-party request). Site fonts do not preload. The editor shell loads every family's `@font-face` rules, and a published page renders only the aliases its snapshot theme and that page's blocks name (`SiteDesign::fontAliases`). The theme gained optional `radius` and no migration: missing values keep the earlier look. Sites with no saved theme use `DEFAULT_THEME`, the Midnight preset (Inter, blue brand color, soft corners), for private previews and new publications. Sites that already saved a theme keep it.
- The site owns its theme. Puck and the preview renderer apply the same theme to the page root, and the Image and text section responds to the width of the rendered canvas.
- Image bytes live on the private `site-media` disk. An owner-authorized Laravel route serves uploads with their validated image type and private cache headers. Documents refer to image IDs. Draft saves verify that each image belongs to the website.
- The media disk can use local storage or a private Cloudflare R2 bucket. R2 uses the S3 adapter with unsupported ACL headers removed on upload; bucket access stays private and Laravel continues to stream authorized images. Changing the driver requires copying existing object keys and verifying them before the switch.
- Archiving removes images from new selections while keeping references usable in drafts and revisions. The website and account deletion flows remove media from the corresponding storage directory.
- An owner can permanently delete an image once no page (archived ones included), header logo, or live publication shows it. An earlier publication that used a deleted image can no longer be restored. A page revision that used one needs a different image before it can be saved.
- Archiving a page sets `pages.archived_at` through Eloquent soft deletes, so lists, navigation, publishing, and route bindings skip it. It leaves the live website at once, keeps its draft, history, and URL path, and returns unpublished when restored. The live homepage cannot be archived or deleted. Deleting a page uses `forceDelete()` and is permanent.
- Owners can permanently delete individual contact messages.
- Header and footer settings and all Puck editors use the shared asset picker. Inline uploads use the existing owner-authorized media endpoint with a JSON response. The returned image joins the editor’s media list immediately, and choosing it writes its ID through the existing form or draft flow.

## Publication

- The page editor debounces private draft saves and serializes requests against the draft version. Publishing waits for the latest local edits to save. An immediate retry of an already applied save can recover its accepted version without creating another revision.
- The Pages list publishes the selected saved draft through the same owner-authorized endpoint as the editor. It shares first-publish setup and refreshes the Pages list after publication.
- Setting a page as homepage saves an owner-scoped page ID privately. Publishing the selected page can activate it at the site root in a new snapshot. First and whole-site publish preselect the saved choice.
- A page publish locks the site and checks its publication version and the target's saved draft version. It replaces the selected page in an immutable snapshot while retaining the other live pages and shared settings. First-time setup captures the selected page, its chosen homepage, and the shared settings. Page snapshots carry stable page IDs and draft versions. Older snapshots use the public path for matching, so a path changed since a legacy publication can be reconciled with a full website publish.
- The Publishing screen fingerprints the saved settings and pages before a whole-site publish. **Publish site settings** updates the shared settings on the current live page set. Both paths verify referenced images and activate a new immutable snapshot. Page-level and settings-level updates retain the manifest only for images still referenced by the live snapshot.
- The public routes run without the dashboard's web middleware or Inertia session sharing. Customer hosts are under the configured publishing domain. A route-match guard rejects dashboard routes on those hosts. A separate Blade and React entry renders snapshots using the same component registry and theme styles as private previews.
- Published pages are rendered to HTML on the server so search engines and link previews see their content. `npm run build` also writes `bootstrap/published/published-server.js`, which `PageRenderer` runs with Node, passing the page on standard input. The browser then hydrates the same markup. HTML is cached for a day under a hash of everything shown and the build time, so publishing, rollback, and deploys need no cache clearing. No service has to run. Without Node or the bundle, or with `PUBLISHED_RENDERER_NODE` empty, or if rendering fails, the browser renders the page as before. The contact form stays disabled until the page is interactive.
- The website sidebar reads publication status from the authorized route-bound site and derives its public link from the publishing host configuration. Publish, unpublish, and restore invalidate prefetched sidebar destinations for that site.
- Public images are authorized by the active snapshot's manifest and streamed from the private disk. Reference IDs resolve to the original immutable uploads. Public page and image responses use `no-store` so follow-up requests reflect unpublish and rollback. Unpublish clears the live pointer. Rollback moves it to a saved publication.

- Deleting a page also removes it from the live snapshot in the same transaction, as a new publication, so rollback can still restore it. The live homepage cannot be deleted until another homepage is published or the website is unpublished.

- **Pages** reports unpublished changes by comparing the live snapshot with a fresh reading of the saved pages and settings, ignoring key order and draft version numbers. Its publish button is the same whole-site publish, guarded by the same fingerprint and version. It stores no extra state.
- The publication fingerprint includes search metadata. The customer HTML head uses the active snapshot for the title and description and generates the canonical URL from the configured customer host and snapshot homepage. Earlier snapshots use their saved page and site names if they lack search metadata.

- Public contact submissions resolve against the named contact section in the active snapshot. An origin check, request rate limit, and honeypot guard the stateless JSON route. The submission is stored under the owning site while holding the publication lock. Owners read messages through a separate authenticated inbox.

- The Puck registry and validator support bounded widget slots in Two columns. Asset collection traverses section items and slots when validating ownership and capturing publication manifests. Published and private previews use the same header, footer, and block renderers. Embeds use allowlisted provider URLs and load on visitor interaction.

- The inspector uses Puck’s field renderer and native field tabs. The editor registers the existing appearance, presentation, column width, and social link props as fields. Block Style and Settings edit different parts of the same `presentation` prop. The column and social style resets apply their related props in one history entry. Edits share the existing undo, redo, draft version, and revision flow. PHP validates presentation presets and unique anchors. Publication capture filters draft-only blocks from the page tree before building its media manifest.

- The shared draft editor adds a pencil to Puck’s selected block action bar. The pencil opens the compact inspector panel and moves focus to its heading. The compact inspector keeps a Close button visible while its fields scroll. Closing switches back to the canvas and returns focus to the toolbar’s inspector toggle while preserving Puck’s selection. The inspector reads Puck’s selection for both page sections and nested widgets.
- The shared draft editor enables Puck’s action bar drag handle for draggable blocks, including widgets inside columns. A capture listener in the preview iframe keeps the block body from starting Puck’s default canvas drag. Block clicks, interactive field portals, Layers, and the block drawer retain their own controls. The hover outline uses Puck’s block overlay tokens with a transparent fill. Visible copy uses Puck’s inline text editor with the existing field paths, including array items. The same history and save flow applies to edits from either surface. Canvas image buttons open the existing site media dialog outside the iframe. Canvas site buttons select their block, open Content, and expand the matching item in Puck’s array field. In interactive Preview, links and embeds use their visitor behavior. Each column’s **Add widget** select registers as a Puck overlay portal so it can receive input without starting a drag.
- Empty block prompts render only in Puck edit mode. Their **Edit content** button registers as an overlay portal so it receives clicks and taps while the block is selectable. The action selects the block by its ID, including widgets nested in columns, and opens the shared inspector on Content. The prompts derive from editable props and require no stored data.
- Text bodies use Puck’s rich-text field and the shared renderer. Laravel accepts a bounded set of formatting tags and the numeric starting value of an ordered list. Drafts, revisions, and publications carry the same validated format. Legacy plain bodies remain readable across all render paths. The editor creates the formatted value on demand, so the change uses the same storage and deployment contracts for self-hosting and the hosted service.
- The shared React icon picker searches the installed Lucide catalog. Selections use plain `lucide:Name` identifiers and render bundled SVG components. The catalog loads on demand when opened or when a saved page renders a selected icon. Social links uses it alongside domain-based defaults. The Style tab updates Social links appearance through the same Puck action as other style edits and retains the stored properties, including support for legacy icon size presets.
- Call to action uses the shared picker for its optional `linkIcon` prop. The common block renderer displays the icon in the canvas, previews, and published pages. Assistant changes carry the prop forward for retained CTA blocks.
- CTA appearance uses an optional, allowlisted `ctaStyle` object on the block. The Style tab writes these overrides through the same Puck action used by the other inspector controls. The shared renderer applies them through scoped CSS variables with theme fallbacks and uses the hover palette for keyboard focus. Publication captures the overrides with the document, and AI copy edits carry them forward for retained CTA blocks.
- The React inspector and Laravel validator read the same `style-registry.json`. It defines which controls each block offers, along with their permitted units, ranges, and values. Blocks store internal overrides in `contentStyle`, with CTA retaining `ctaStyle`. Shared outer overrides live in `presentation.container`, including an optional `backgroundImage` (a media-library image UUID, validated, ownership-checked and included in publication snapshots like other images). A field of kind `image` in the registry holds such a UUID. The common renderer applies the stored values in the editor, preview, and published page.
- Social links color fields pair the browser swatch picker with a hex input. The editor keeps incomplete text in the field and writes a valid six-digit color to Puck when the user presses Enter or leaves the field. Reset restores the automatic color.

## Administration

`/admin` holds views of accounts, websites, and AI usage for the operator of an installation, hosted or self-hosted. Access is a single `users.is_admin` flag, set only with `php artisan admin:set`. Roles can follow if more than one kind of operator needs access. Guests are sent to sign in, other accounts receive 404, and an admin without confirmed two-factor authentication is sent to Security settings. A passkey alone does not qualify, because password sign-in would still work without a second factor.

The admin views select account and website metadata and token counts. They do not show drafts, website briefs, or contact messages, and the flag does not change site policies. Keep hosted billing administration separate from these views.

Admins can also open and close new registration from `/admin/settings`. The single-row `app_settings` table holds this and any future site-wide operator toggles. Closing it blocks `CreateNewUser` and hides the sign-up links on the welcome, login, and register pages; existing accounts can still sign in. Registration starts open, so a new installation can create its first account. Both deployment models use the same setting.

Admins can suspend and reinstate an account or a website from the account and website lists. `users.suspended_at` and `sites.suspended_at` record it; nothing is deleted, so reinstating restores the same live publication. A suspended account is signed out on its next request, however it signs in, and all its websites stop serving pages, media, and contact forms. A suspended website stops serving and refuses publishing, restoring, and AI requests, including queued ones; its owner can still edit drafts, read the inbox, unpublish, and delete it. Admin accounts cannot be suspended until their admin access is revoked. Each change is written to the application log.

## Terms and privacy pages

`/terms` and `/privacy` render `terms.md` and `privacy.md` from the folder named by `LEGAL_PATH`, and the welcome, login, and register pages link to them. Both files must exist. With the setting unset, the pages return 404 and no links appear, so a self-hosted installation never shows another operator's terms. Raw HTML and unsafe links are removed. The hosted service's drafts are in `legal/arcanetech`. The marketing footer links to these Studio pages when both documents are available.

## Custom domains

A website can connect one domain. The feature is off until `CUSTOM_DOMAIN_TARGET` names the hostname owners point a CNAME at, and each website must then be allowed to use it: an admin grants it (`sites.custom_domains_enabled`) or the owner pays for [Plus](#billing). Both are read through `Site::customDomainsAllowed()`.

A domain is served only after two proofs. A TXT record with a per-request token shows control of DNS, and an HTTPS request to `/.well-known/arcane-domain` shows that the hostname reaches this application with a valid certificate. That request is never sent to a private or reserved address. Only a proven domain holds the unique claim, so asking for a name reserves nothing, and a later proof from another website takes it over.

`DomainProvider` obtains certificates. `manual` leaves that to the operator's web server or proxy. `cloudflare` registers a Cloudflare for SaaS custom hostname, and deleting a domain, website, or account queues its removal. Public routes then accept any host outside the dashboard and publishing domain, and no other host can reach the dashboard. The hosted subdomain keeps working, the canonical URL follows the connected domain, and a website with custom domains switched off redirects back to its subdomain.

Checks run when the owner asks. Nothing yet rechecks a connected domain, so a domain whose DNS later moves away stays listed as connected.

## Billing

Billing is off until `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET`, and at least one of `STRIPE_PRICE_MONTHLY` or `STRIPE_PRICE_YEARLY` are set, and custom domains are on. A self-hosted installation without them has no billing pages or routes that respond. Core editing and publishing never call billing; they ask a website what it is allowed to do.

Plus is one subscription per website, held by the owner's Stripe customer through Laravel Cashier, with the subscription type `site-{id}`. Owners buy it with Stripe Checkout and manage cards, invoices, and cancellation in Stripe's billing portal, so this application never sees card details. Amounts and currency are read from the Stripe prices and cached for an hour.

The webhook at `/stripe/webhook` on the dashboard hostname is the only way a payment grants access. It responds only when a signing secret is set, and rejects unsigned requests. Returning from Checkout grants nothing by itself. Webhooks do not touch `custom_domains_enabled`, so an operator's grant and a subscription are independent.

A website keeps Plus while Stripe retries a failed renewal (`past_due`) and until the end of a cancelled period. It loses it when Stripe marks the subscription cancelled or unpaid; its domain then redirects to the hosted address and stays saved. Removing the Stripe keys does not take paid websites offline.

Before starting a checkout the application asks Stripe for an existing subscription and expires older open checkouts for that website, so one website is not sold twice. Deleting a website or account cancels its subscriptions at once, without proration, and does not proceed if Stripe cannot confirm. Suspending a website or account does not cancel anything: the operator decides and acts in Stripe.

`Billing::offersUpgrade()` decides whether to suggest Plus for a website: Plus is for sale and the website is neither allowed custom domains nor suspended. It drives the sidebar link, the Website settings summary, and the card on Publishing, so self-hosted installations show none of them. `resources/js/components/plus-benefits.tsx` holds the benefits the prompts list.

### Image storage

`SiteImageQuota` compares a website's stored image bytes with `billing.storage.free` or `billing.storage.plus` (megabytes, 0 for unlimited), chosen by `Site::hasPlusFeatures()`, so an installation that does not sell Plus applies the Plus value. `SiteImageStore::add` is the only way images are written and checks the allowance under the site row lock, which covers uploads, sample art, and stock photos. A refusal never removes existing images.

### Archiving a website

`sites.archived_at` marks an archived website. It goes offline (`LivePublication` skips it) but keeps `live_publication_id`, so restoring brings back the last published version without republishing. Archived websites do not count toward the Free-website limit in `Billing::websitesBlockingAnother`; restoring a non-Plus website is refused while another active non-Plus website exists. Archiving does not cancel a Plus subscription (the confirmation says so); deleting still does. `EnsureSiteNotArchived` redirects every route under an archived website to the archived list, except archive/restore and delete. Both actions are on each dashboard card and in Website settings.

### Search and sharing

`sites.seo` (JSON) holds `faviconId`, `description`, `shareImageId`, and `hideFromSearch`, edited from **Search and sharing** in the site navigation (also linked from Website settings). Both image IDs are checked against the website's own media library, and the snapshot's image list includes them so `/_media/{id}` serves them. Publications copy the object as `snapshot.seo`, so it goes live with **Publish site settings** or a full publish and rolls back with the publication; publishing one page keeps the live value. Published pages add a favicon link, `og:` and `twitter:` tags, and use the website description when a page has no search description of its own. The share image URL is absolute, built from the website's public address. When `hideFromSearch` is set, published pages send a `robots` noindex meta tag and an `X-Robots-Tag` header; draft previews are always noindex. Without a chosen favicon, browsers get `public/favicon.*`, the Arcane Sites icon. The image has no dimension checks; the form advises a square favicon and a 1200 × 630 share image.

Every published host (hosted subdomain or connected domain) also answers `/robots.txt` and `/sitemap.xml`, built from the live publication on each request, so they follow publishing, rollback, and unpublishing with no stored copy. The sitemap lists each published page at its canonical address (`PublicAddress`) and carries no `lastmod`, because pages record no change time. A website hidden from search gets a `robots.txt` that disallows everything and no sitemap (404); otherwise `robots.txt` allows everything and names the sitemap. Both are 404 when nothing is live, and neither route can collide with a page slug, which has no dots.

### Custom CSS

`sites.custom_css` holds one site-wide stylesheet of up to 20,000 characters, edited from **Website settings → Custom CSS**. Publications copy it as `snapshot.css`, so it goes live with **Publish site settings** (or a first or full publish) and rolls back with the publication. Publishing a single page keeps the live CSS.

Published pages write it into a style element after the site's own styles, and only while `Site::hasPlusFeatures()` is true, so losing Plus needs no republishing and keeps the saved text. `CustomCss::forStyleElement()` escapes `</` so CSS cannot close the element and add scripts. External URLs and `@import` are allowed. The editor canvas does not apply custom CSS; the preview on the CSS page renders a draft page with the published page's markup in a frame, away from the dashboard's interface.

Custom JavaScript is deliberately absent. Customer sites share the dashboard's registrable domain (see [Roadmap](ROADMAP.md#free-and-plus)).

### What Plus changes

`Site::hasPlus()` is a subscription or an admin grant (`sites.custom_domains_enabled`, shown to admins as **Grant Plus**). `Site::hasPlusFeatures()` is also true wherever Plus is not for sale, so an installation without billing has unlimited AI, no badge, and confirmations for every website. Custom domains still need the grant.

- **Website count**. While Plus is for sale, an account can have only one website without it, so it must upgrade that one before adding another. `Billing::websitesBlockingAnother()` decides, and website creation checks it with the account row locked. Suspended websites count. Nothing is removed from an account that already has more, for example after cancelling Plus.
- **AI allowance** (`App\Billing\AiAllowance`). Limits apply only while Plus is for sale, and earlier requests are not counted. A Free website draws on a one-time starter allowance shared by its account. A Plus website has its own allowance for each calendar month in UTC. A request is reserved before the provider is called, with the account row locked, counted when its result is ready, and released when it fails. Single-field suggestions have a separate allowance from page edits; see [Field suggestions](AI-ENGINE.md#field-suggestions). A duplicate request keeps its original reservation. A reservation that never finishes expires after a day. Deleting a page or website refunds nothing.
- **Badge**. Published pages decide it on each visit, so buying or losing Plus needs no republishing.
- **Visitor confirmations**. Each contact form block turns them on, with an optional message and sign-off. The submission is saved first, then `SendContactConfirmation` checks the website again, claims the send in `contact_confirmations`, and tries once. The email is plain text, carries nothing the visitor typed, comes from `MAIL_FROM_ADDRESS`, and sets as Reply-To the website's confirmed notification address, or the verified account email without one, even with notifications off. An account can send 20 a day and 200 a month, and one address receives at most one a day from the installation. Over a limit, the message is still saved and no email is sent. The owner is not told.

Not handled yet: refunds, disputes, and early fraud warnings (act on Stripe's notices), and sales tax.

## Contact notifications

Every accepted contact submission is emailed, on every plan and every installation, unless the owner turns it off for the website. It goes to the verified account email, or to an address the owner chooses on the Contact inbox page. The submission is saved first. `SendContactNotification` then claims the send in `contact_notifications` and tries once, so a mail failure is not retried and the message waits in the inbox. The email is plain text from `MAIL_FROM_ADDRESS`, carries the visitor's name, email, and message, links to the inbox on `APP_URL`, and sets the visitor as Reply-To.

A chosen address is used only after someone with access to it presses the button behind a signed link, valid for three days; until then the account email is used. Opening the link alone confirms nothing, so mail scanners cannot. Changing the address voids earlier links. An account can trigger five confirmation emails a day. An account can receive 50 a day and 500 a month. Over a limit, messages are still saved and no email is sent. It needs a queue worker and a working mailer.

## Deployment models

Use the same Laravel application, Puck document format, and publication snapshots for self-hosted installations and the Arcane Tech hosted service. Operators configure their own app and publishing hostnames, database, storage, queue, and mail. AI workflows use credentials configured by the operator. Manual building, previewing, publishing, and the contact inbox must work independently of Arcane Tech accounts, billing, and infrastructure.

Apply the hosted service’s plans, quotas, and managed provisioning at the boundary of the operations they govern. Keep those policies out of stored site documents and the shared editor and renderer. When adding a hosted integration, document how the affected workflow behaves on a self-hosted installation and which services the operator configures.

The Studio shell links its favicon, home-screen icons, and web app manifest from `public/studio-icons`. The manifest launches the dashboard on the current origin, so the same assets work on self-hosted installations. Published sites use their own layout without Studio manifest metadata.

## Planned commercial features

- Keep subscription and usage state outside Puck documents and publication snapshots.
- Account verification and password reset use the existing account mail flow.

## Hosting direction

Deploy the first hosted app through Ploi with HTTPS, real mail delivery, MySQL backups, and a restore procedure. Use a supervised database queue worker for generation. Move to Redis when queue volume calls for it. Back up the database and private media together. The current media disk is local, with R2 a candidate when deployment needs shared object storage. Laravel serves published snapshots. Review Cloudflare delivery when traffic justifies it, while preserving unpublish and rollback behavior.

The dashboard is at `studio.arcanesites.com`. Published sites use `*.arcanesites.com`. Laravel reserves the dashboard hostname and any configured infrastructure labels, including `www` on Arcane Sites. Cloudflare proxies both hostnames to the existing Ploi origin, preserving the visitor's hostname. A temporary redirect sends requests for the previous dashboard on the apex to Studio. Keep session cookies host-only. Carry forward the page ownership invariant if team workspaces replace user ownership.

Keep the public hostname independent of the serving infrastructure. Start with the existing Ploi origin. A dedicated origin should prove it can serve approved snapshots, media, and contact forms behind the same URLs before adding provider-specific deployment targets.
