# Roadmap

| Milestone                  | Outcome                                     | Acceptance                                                                                                                |
| -------------------------- | ------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------- |
| 1. Foundation              | Verified account and branded dashboard      | A new user can register, verify, sign in, and request a password reset.                                                   |
| 2. Website management      | Owned websites and pages                    | The owner can create, list, update, and delete both. Cross-account routes reject access.                                  |
| 3. Visual editing          | Puck, initial sections, and private preview | The owner can save and reopen a draft, preview the saved version, and receive a conflict on stale saves.                  |
| 4. AI generation           | Business brief to page draft                | A queued request writes one validated draft page. Failed or repeated requests preserve existing drafts.                   |
| 5. Conversational editing  | Proposed section and page changes           | The owner can review a change, apply it conditionally against the current version, and revisit the previous revision.     |
| 6. Themes and media        | Shared site styles and managed images       | The same theme and assets render in the editor and preview at phone and desktop sizes.                                    |
| 7. Publishing              | Hosted subdomains                           | The public route serves an approved snapshot, and the owner can unpublish or roll back.                                   |
| 8. Site features           | SEO, forms, and revision browsing           | Owners can update discovery metadata, receive submissions, and restore earlier content.                                   |
| 9. Complete core workflows | Functional hosted application               | Verify and fix the end-to-end editing, AI, media, publishing, account, and contact workflows on the current staging site. |
| 10. Commercial features    | Free and Plus plans                         | Owners can publish and maintain a Free site. Plus adds custom domains, more AI usage, and visitor confirmation emails.    |

Commercial plans apply to the Arcane Tech hosted service. Keep shared workflows independently deployable throughout this work. See [Deployment models](ARCHITECTURE.md#deployment-models).

## Free and Plus

Free supports building, publishing, and maintaining a complete website. Plus charges for convenience, customization, and higher usage. A Plus subscription covers one website. An account can have one website without Plus, with no limit on Plus websites.

| Feature         | Free                                                                                                              | Plus                                                            |
| --------------- | ----------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------- |
| Website builder | Multiple pages, the full visual editor and existing design controls, media, private preview, and revision history | Everything in Free                                              |
| Publishing      | Arcane-hosted subdomain, SEO settings, republishing, and rollback                                                 | Connect a domain the owner already owns and serve it over HTTPS |
| Contact forms   | Collect submissions in the site inbox, with email notifications to the owner                                      | Optional visitor confirmation emails per form                   |
| AI              | Starter allowance, per account, for a full website generation and a few page edits                                | Larger monthly allowance for the subscribed website             |
| Image storage   | 500 MB per website                                                                                                | 5 GB per website                                                |
| Account emails  | Email verification and password reset                                                                             | Same account emails                                             |

Plus also includes site-wide custom CSS, built December 16, 2026.

Image storage allowances, built December 18, 2026: Free 500 MB and Plus 5 GB per website (`STORAGE_FREE_MB`, `STORAGE_PLUS_MB`; 0 means no limit). They are provisional until storage costs are measured. They apply only while Plus is for sale, so a self-hosted installation gets the Plus value. An upload, sample, or stock image that would pass the allowance is refused, and existing images are never removed. Archived images count until deleted.

Free hosted sites carry a small “Made with Arcane Sites” badge, which Plus removes. Self-hosted sites do not carry it.

### Delivery order

1. Verify the Free workflow in staging. Build a site manually, preview it, publish to a hosted subdomain, submit a contact form as a visitor, and read the submission in the site inbox.
2. Record AI token usage, then add AI allowances and abuse controls in Laravel. Show the remaining usage before submission. Reserve usage when a request is queued, count it when a valid page is ready, and release it on failure. A duplicate request uses its original reservation. At the limit, owners can still ask the assistant questions, edit manually, and publish. Let operators turn registration off and suspend an account or website.
3. Customer sites stay on `*.arcanesites.com` for now, so an abuse report or blocklist entry for one site can also affect the dashboard, other sites, and any email sent from that domain. Revisit a separate customer-site domain before opening registration; moving later changes addresses customers may have shared. Publish terms and a privacy policy.
4. Send contact form notifications to the verified site owner, free on every plan. Save every accepted submission to the inbox before queuing email. Email delivery failures and exhausted sending allowances leave contact collection available. Use a monthly sending allowance with no automatic overages.
5. Add custom domains. Verify domain ownership and working HTTPS before activation. Support bare domains such as `example.com` as well as `www`, or give owners clear redirect steps. Check public pages, media, forms, and canonical URLs. Retain the hosted subdomain so the same publication can go back to it.
6. Render published pages on the server so their content is in the HTML for search engines and link previews. Built December 16, 2026; verify it on staging.
7. Launch billing after custom domains work end to end. Before building it, ask a few businesses to pay, by manual invoice if needed. Explain each upgrade where owners use it. Show when paid access ends and when the custom address will stop serving the site. After the communicated grace period, serve the same publication at its reserved hosted address. Owners retain their drafts, editor access, and inbox. Add the Free badge in the same release, controlled by hosted-service configuration, so Plus can remove it from that day.
8. Add visitor confirmations to Plus, with editable acknowledgement and sign-off. Limit them, since anyone can type any address into a form.

Decided December 14, 2026: build custom domains before any billing code, sell Plus per website at a price the operator can configure, and add a Plan and billing page for owners along with billing. Until then an admin enables custom domains per website. Start Plus at about $10 a month or $96 a year per website, and confirm the price and AI and email allowances after measuring usage and delivery costs. Start with included allowances and no automatic overages. Reusable brand kits and saved section presets are candidates for later Plus customization.

Built December 14, 2026: the Plus AI allowances, the Free badge, and visitor confirmations. Step 4, owner notifications, is built too. The allowance defaults (Free: 1 generation and 5 page edits per account; Plus: 5 and 100 per website each month) are provisional until usage is measured.

### License

Arcane Sites is licensed under AGPL-3.0-or-later. Before releasing the source, add a visible source link to the app and published sites, and decide what outside contributors must agree to. Without a contributor agreement, Arcane Tech cannot later relicense their work.

See [Progress](PROGRESS.md) for the latest implementation status.

The existing Ploi deployment is staging. The dashboard is at `studio.arcanesites.com` and published sites use `*.arcanesites.com`. The apex redirects dashboard links to Studio. Use test accounts and preserve existing data while exercising workflows. Operational checks remain in [operations](PILOT-OPERATIONS.md). The owner handles alerts and backups.

Keep public site addresses independent of the serving infrastructure. After the first hosted workflow is verified, prove that a second origin can serve an approved publication, its media, and its contact forms under the same public address. A dedicated Ploi origin, Cloudflare delivery, and external targets such as Vercel are options. Add provider integrations after that serving contract is verified.
