# Roadmap

| Milestone                  | Outcome                                     | Acceptance                                                                                                                |
| -------------------------- | ------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------- |
| 1. Foundation              | Verified account and branded dashboard      | A new user can register, verify, sign in, and request a password reset.                                                   |
| 2. Website management      | Owned websites and pages                    | The owner can create, list, update, and delete both. Cross-account routes reject access.                                  |
| 3. Visual editing          | Puck, initial sections, and private preview | The owner can save and reopen a draft, preview the saved version, and receive a conflict on stale saves.                  |
| 4. AI generation           | Business brief to multi-page draft          | A queued request creates an editable, validated proposal. Failed or repeated requests preserve existing drafts.           |
| 5. Conversational editing  | Proposed section and page changes           | The owner can review a change, apply it conditionally against the current version, and revisit the previous revision.     |
| 6. Themes and media        | Shared site styles and managed images       | The same theme and assets render in the editor and preview at phone and desktop sizes.                                    |
| 7. Publishing              | Hosted subdomains                           | The public route serves an approved snapshot, and the owner can unpublish or roll back.                                   |
| 8. Site features           | SEO, forms, and revision browsing           | Owners can update discovery metadata, receive submissions, and restore earlier content.                                   |
| 9. Complete core workflows | Functional hosted application               | Verify and fix the end-to-end editing, AI, media, publishing, account, and contact workflows on the current staging site. |
| 10. Commercial features    | Domains, billing, and usage limits          | Verify domain ownership, manage subscriptions, and enforce entitlements server-side.                                      |

Commercial plans apply to the Arcane Tech hosted service. Keep shared workflows independently deployable throughout this work. See [Deployment models](ARCHITECTURE.md#deployment-models).

See [Progress](PROGRESS.md) for the latest implementation status.

The existing Ploi site at `arcanesites.com` is the staging environment for now; there are no live customers. A separate staging site or pilot is not a prerequisite for continuing product development. Use test accounts and preserve existing data while exercising workflows. Operational checks remain in [operations](PILOT-OPERATIONS.md); the owner handles alerts and backups.
