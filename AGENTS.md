# Working on Arcane Sites

Start with [README.md](README.md) and [docs/PROGRESS.md](docs/PROGRESS.md). Use the [roadmap](docs/ROADMAP.md) to identify the next usable workflow. Read the relevant product, architecture, data, component, and AI documents before changing their contracts.

- Keep the Laravel monolith and React/Inertia application deployable after each increment. Use existing Fortify, Eloquent, Inertia, and shadcn/ui conventions.
- Scope site data to the authenticated owner. Authorize every site and page operation server-side. Resolve nested pages through their parent site. Cover new access paths with cross-account tests.
- Treat Puck documents as stored data with a compatibility contract. Keep the validator, component registry, fixtures, and documentation in sync. Plan a migration before changing persisted component identifiers or props.
- Keep drafts private. Use validated components and plain data for AI-assisted editing. Handle preview, publish, and external integrations as separate operations in the product.
- Use migrations for schema changes. Keep credentials, provider responses with customer content, compiled bundles, and generated Wayfinder files out of version control. Commit dependency lockfiles.
- Run the checks in the README before handing off a change. Update the progress document with scope, verified results, and the next open step. Record substantive decisions in the relevant architecture document so the handoff works across tools and contributors.
