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
| 10. Commercial features    | Free and Plus plans                         | Owners can publish and maintain a Free site. Plus adds custom domains, more AI usage, and outgoing contact form email.    |

Commercial plans apply to the Arcane Tech hosted service. Keep shared workflows independently deployable throughout this work. See [Deployment models](ARCHITECTURE.md#deployment-models).

## Free and Plus

Free supports building, publishing, and maintaining a complete website. Plus charges for convenience, customization, and higher usage.

| Feature         | Free                                                                                                              | Plus                                                                        |
| --------------- | ----------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------- |
| Website builder | Multiple pages, the full visual editor and existing design controls, media, private preview, and revision history | Everything in Free                                                          |
| Publishing      | Arcane-hosted subdomain, SEO settings, republishing, and rollback                                                 | Connect a domain the owner already owns and serve it over HTTPS             |
| Contact forms   | Collect submissions in the site inbox                                                                             | Optional owner email notifications and visitor confirmation emails per form |
| AI              | Starter allowance for a full website generation and a few page edits                                              | Larger monthly allowance for website generation and page edits              |
| Account emails  | Email verification and password reset                                                                             | Same account emails                                                         |

### Delivery order

1. Verify the Free workflow in staging. Build a site manually, preview it, publish to a hosted subdomain, submit a contact form as a visitor, and read the submission in the site inbox.
2. Add account-level entitlements and AI allowances in Laravel. Show the remaining usage before submission. Reserve usage when a request is queued, count it when a valid proposal is ready, and release it on failure. A duplicate request uses its original reservation. At the limit, owners can still review and apply finished proposals, edit manually, and publish.
3. Add outgoing contact form email. Start with notifications to the verified site owner, then add visitor confirmations with editable acknowledgement and sign-off. Save every accepted submission to the inbox before queuing email. Email delivery failures, exhausted allowances, and loss of Plus access leave contact collection available. Use a monthly sending allowance with no automatic overages.
4. Add custom domains. Verify domain ownership and working HTTPS before activation. Check public pages, media, forms, and canonical URLs. Retain the hosted subdomain so the same publication can go back to it.
5. Launch billing after the Plus benefits work end to end. Explain each upgrade where owners use it. Show when paid access ends and when the custom address will stop serving the site. After the communicated grace period, serve the same publication at its reserved hosted address. Owners retain their drafts, editor access, and inbox.

Set the Plus price and final AI and email allowances after measuring usage and delivery costs. Start with included allowances and no automatic overages. Reusable brand kits and saved section presets are candidates for later Plus customization.

See [Progress](PROGRESS.md) for the latest implementation status.

The existing Ploi deployment is staging. The dashboard is at `studio.arcanesites.com` and published sites use `*.arcanesites.com`. The apex redirects dashboard links to Studio. Use test accounts and preserve existing data while exercising workflows. Operational checks remain in [operations](PILOT-OPERATIONS.md). The owner handles alerts and backups.

Keep public site addresses independent of the serving infrastructure. After the first hosted workflow is verified, prove that a second origin can serve an approved publication, its media, and its contact forms under the same public address. A dedicated Ploi origin, Cloudflare delivery, and external targets such as Vercel are options. Add provider integrations after that serving contract is verified.
