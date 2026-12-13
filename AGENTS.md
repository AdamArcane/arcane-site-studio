# Working on Arcane Sites

Start with [README.md](README.md) and [docs/PROGRESS.md](docs/PROGRESS.md). Use the [roadmap](docs/ROADMAP.md) to identify the next usable workflow. Read the relevant product, architecture, data, component, and AI documents before changing their contracts.

## Clarify and raise concerns before acting

- If a request is unclear, ask focused clarifying questions and wait for the answers before starting work on it.
- Push back when a requested action could cause problems or a dependency blocks it. Explain the specific concern, suggest a safer or feasible approach when one is available, and ask the user how to proceed if resolving it requires their decision.
- Offer concrete suggestions when they could improve the outcome or make the work easier, including when the request is clear and can proceed.

## Development and handoff

- Evaluate design and feature changes for both independent self-hosting and Arcane Tech’s paid hosted service. Keep core workflows deployable with operator-configured infrastructure. Keep hosted billing, plan limits, and managed provisioning outside the core editing and publishing workflows. See [Deployment models](docs/ARCHITECTURE.md#deployment-models).
- Keep the Laravel monolith and React/Inertia application deployable after each increment. Use existing Fortify, Eloquent, Inertia, and shadcn/ui conventions.
- Treat UI and UX quality as equally important as functionality. For user-facing changes, review the actual workflow on desktop and mobile. Check visual hierarchy, spacing, typography, keyboard use, and feedback for loading, empty, error, and success states where applicable. A change is ready when it works and the experience looks intentional and feels polished.
- Scope site data to the authenticated owner. Authorize every site and page operation server-side. Resolve nested pages through their parent site. Cover new access paths with cross-account tests.
- Treat Puck documents as stored data with a compatibility contract. Keep the validator, component registry, fixtures, and documentation in sync. Plan a migration before changing persisted component identifiers or props.
- Keep drafts private. Use validated components and plain data for AI-assisted editing. Handle preview, publish, and external integrations as separate operations in the product.
- Use migrations for schema changes. Keep credentials, provider responses with customer content, compiled bundles, and generated Wayfinder files out of version control. Commit dependency lockfiles.
- Run the checks in the README before handing off a change. Update the progress document with scope, verified results, and the next open step. Record substantive decisions in the relevant architecture document so the handoff works across tools and contributors.
