# Progress

## 2026-12-11

- Both draft editors now share an Arcane Sites workspace with page search, layer and block panels, a section inspector, responsive viewports, in-editor preview, and undo and redo. Compact screens support tap-to-add sections and switch between the canvas and panels.
- Export, publishing, the media library, themes, translations, and advanced inspector controls are labeled placeholders.

## 2026-12-10

- GitHub initially had no branches or commits. The application starts from Laravel’s official React starter kit.
- Implemented the verified-account dashboard, owned website and page management, Puck editing, three responsive sections, versioned draft saves, and private previews.
- Added feature coverage for the full management workflow, draft persistence, stale saves, validation, and tenant isolation. Added component rendering tests and a MySQL-backed GitHub Actions workflow.
- Verified the production asset build, 45 Pest tests on MariaDB, 2 Vitest tests, and the PHP and TypeScript checks. A local Chromium smoke test covered registration, email verification, site creation, keyboard saving after a Puck edit, mobile preview, and guest access to the preview redirecting to login.
- Added business briefs, queued OpenAI generation, proposal history, per-page Puck review, and explicit transactional apply. The review identifies matching drafts and new pages. Applying an outdated proposal leaves existing drafts unchanged.
- Added tests for queue idempotency, tenant isolation, stale approvals, atomic apply, invalid provider output, and the Responses API contract. The production build, 51 Pest tests, and 2 Vitest tests passed. Chromium verified brief submission, queued generation, Puck editing, approval, and the applied preview using a fake provider.
- Next increment is conversational editing proposals tied to saved draft versions, with revision history before apply.
