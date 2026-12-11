# Architecture

Laravel 13 serves HTTP routes, Fortify authentication, policies, and Eloquent persistence. Inertia 3 passes server data to React 19 and TypeScript. Tailwind 4 and shadcn/ui provide the application UI. The project is one Laravel deployment with MySQL in hosted environments. SQLite supports lightweight local use and isolated tests.

## Current request flow

- Fortify handles registration, login, email verification, and password recovery. Builder routes require a verified session.
- A user owns each website. Laravel scopes dashboard queries by owner and nested page bindings by site. The policies reject access outside that ownership boundary.
- Puck edits an allowlisted JSON document. The draft endpoint validates the complete document and saves it with a version condition. The standalone preview uses the same component registry through Puck’s renderer.
- Keep metadata, editing state, and saved page content distinct. Browser state can change before the next successful save. Preview always reads the persisted draft.

- The AI proposal job uses the Laravel queue and a provider interface. Generation and Puck review write to the proposal. An explicit apply checks current page versions and writes the affected drafts in one database transaction.

## Hosting direction

Deploy the first hosted app through Ploi with HTTPS, real mail delivery, MySQL backups, and a restore procedure. Use a supervised database queue worker for generation. Move to Redis when queue volume calls for it. Keep media on Laravel’s filesystem abstraction with R2 as a candidate production driver. Laravel can initially serve published snapshots. Review Cloudflare delivery after publication has a stable contract and traffic justifies it.

Require explicit migrations, immutable publication snapshots, and a well-defined separation between the authenticated dashboard origin and customer websites before public hosting. Carry forward the page ownership invariant if team workspaces replace user ownership.
