# Progress

## 2026-12-11

- The draft editors share an Arcane Sites workspace with page search, layer and block panels, a section inspector, responsive viewports, in-editor preview, and undo and redo. Compact screens support tap-to-add sections and switch between the canvas and panels.
- Export, translations, and advanced inspector controls are labeled placeholders.
- Added AI edit requests for individual saved pages. Owners can review and adjust proposals in Puck, apply against the original draft version, and preview and restore prior revisions.
- Verified the production build and the full check command, including 55 Pest tests on SQLite and 2 Vitest tests. A mobile Chromium smoke test with a fake provider covered requesting an edit, saving the proposal in Puck, applying it, and restoring the earlier draft.
- Added shared site colors and typography, a private media library with upload and archive controls, and a responsive Image and text section in Puck. Existing references continue to render when an image is archived.
- Verified the production build and the full check command, including 61 Pest tests on SQLite and 3 Vitest tests. A Chromium smoke test covered theme editing, uploading and selecting an image in Puck, phone and desktop layout in Puck and private preview, and previewing the draft after archiving its image.
- Added publishing to hosted subdomains with owner approval, homepage selection, immutable snapshots, unpublish, and rollback. Public pages and referenced images use the separate customer host.
- Verified the production build and full check command with 66 Pest tests on SQLite and 3 Vitest tests. The 5 publishing feature tests also passed with cached routes and on MariaDB. Chromium verified guest navigation and image access, draft isolation, republishing, rollback, and unpublishing across separate local hosts.
- Added per-page search titles and descriptions, publishing review, and canonical URLs. Search metadata follows the approved snapshot and rolls back with it. The production build and full check command passed with 67 Pest tests and 3 Vitest tests.
- Added a Contact form section for published pages and an owner-only contact inbox. Public submissions are validated against the active publication and rate limited. Messages remain in the inbox after a site is unpublished.
- Added a dedicated page revision history with comparison and restore. Manual draft saves, AI applies, website proposal applies, and restores now preserve the prior document and record how it was replaced.
- Verified the production build and full check command with 71 Pest tests and 3 Vitest tests. The four contact and revision feature tests also passed on MariaDB. Mobile Chromium verified adding a form in Puck, receiving a visitor submission in the owner inbox, comparing and restoring a prior draft, and keeping the active publication intact.
- Branded the login and Your websites dashboard with a shared burgundy palette and responsive light and dark layouts. Chromium verified desktop and mobile sign-in, opening a website, and creating a website from the empty state.
- Extended the same branding to the website management page, including site tools, the page list, and settings. Chromium verified desktop and mobile layouts, editing search metadata, and adding a page.
- Extended the shared Arcane Sites palette and page header to Media library, Site theme, Publishing, Contact inbox, proposals, revision history, account settings, and the other authentication screens. The editor uses the same accent, and customer previews continue to render the saved site theme. Chromium checked 15 app views at desktop and phone widths, including media upload, archive, and restore.
- Expanded Puck to 20 blocks, including business sections, image and link widgets, supported provider embeds, and a responsive two-column layout. The site-wide header and footer use the same preview and publication renderers and follow snapshot rollback.
- Verified the production build and full suite with 75 Pest tests and 5 Vitest tests. Chromium covered mobile gallery media selection and column insertion, shared logo and footer in private and public views, and click-to-load video with an intercepted provider response. Applied the header and footer migration on local DDEV and verified the Tailscale health endpoint.
- Next is private pilot preparation in staging, including restore, monitoring, mail delivery, account recovery, and abuse handling.

## 2026-12-10

- GitHub initially had no branches or commits. The application starts from Laravel’s official React starter kit.
- Implemented the verified-account dashboard, owned website and page management, Puck editing, three responsive sections, versioned draft saves, and private previews.
- Added feature coverage for the full management workflow, draft persistence, stale saves, validation, and tenant isolation. Added component rendering tests and a MySQL-backed GitHub Actions workflow.
- Verified the production asset build, 45 Pest tests on MariaDB, 2 Vitest tests, and the PHP and TypeScript checks. A local Chromium smoke test covered registration, email verification, site creation, keyboard saving after a Puck edit, mobile preview, and guest access to the preview redirecting to login.
- Added business briefs, queued OpenAI generation, proposal history, per-page Puck review, and explicit transactional apply. The review identifies matching drafts and new pages. Applying an outdated proposal leaves existing drafts unchanged.
- Added tests for queue idempotency, tenant isolation, stale approvals, atomic apply, invalid provider output, and the Responses API contract. The production build, 51 Pest tests, and 2 Vitest tests passed. Chromium verified brief submission, queued generation, Puck editing, approval, and the applied preview using a fake provider.
