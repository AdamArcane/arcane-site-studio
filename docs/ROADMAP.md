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

**Revised December 20, 2026:** move hosted plans to the account before launch: Free = one active website, Plus = three, extensible to another tier later. One shared AI and storage allowance per account; archived sites remain saved and do not use active slots. **Launch decisions, December 21, 2026:** Plus is $20 a month or $192 a year per account, with no refunds; Free and Plus launch together; an account over its limit gets 30 days before extra websites are archived; and the existing staging deployment is promoted to production. Invoice Ninja native Payment Links and verified account reconciliation are implemented in staging-only code; first-time onboarding, payment lifecycle acceptance, and downgrade handling remain launch blockers. The older per-website design below remains relevant to legacy Stripe mode until cutover.

Free supports building, publishing, and maintaining a complete website. Plus charges for convenience, customization, and higher usage. A Plus subscription covers one website. An account can have one website without Plus, with no limit on Plus websites.

| Feature         | Free                                                                                                              | Plus                                                            |
| --------------- | ----------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------- |
| Website builder | Multiple pages, the full visual editor and existing design controls, media, private preview, and revision history | Everything in Free                                              |
| Publishing      | Arcane-hosted subdomain, SEO settings, republishing, and rollback                                                 | Connect a domain the owner already owns and serve it over HTTPS |
| Contact forms   | Collect submissions in the site inbox, with email notifications to the owner                                      | Optional visitor confirmation emails per form                   |
| AI              | Starter allowance, per account, for a full website generation and a few page edits                                | Larger monthly allowance for the subscribed website             |
| Analytics       | Visit counts without cookies; the last 30 days                                                                    | Last 12 months                                                  |
| Image storage   | 500 MB per website                                                                                                | 5 GB per website                                                |
| Account emails  | Email verification and password reset                                                                             | Same account emails                                             |

Plus also includes site-wide custom CSS, built December 16, 2026.

Image storage allowances, built December 18, 2026: Free 500 MB and Plus 5 GB per website (`STORAGE_FREE_MB`, `STORAGE_PLUS_MB`; 0 means no limit). They are provisional until storage costs are measured. They apply only while Plus is for sale, so a self-hosted installation gets the Plus value. An upload, sample, or stock image that would pass the allowance is refused, and existing images are never removed. Archived images count until deleted.

Free hosted sites carry a small “Made with Arcane Sites” badge, which Plus removes. Self-hosted sites do not carry it.

### Delivery order

1. Verify the Free workflow in staging. Build a site manually, preview it, publish to a hosted subdomain, submit a contact form as a visitor, and read the submission in the site inbox.
2. Record AI token usage, then add AI allowances and abuse controls in Laravel. Show the remaining usage before submission. Reserve usage when a request is queued, count it when a valid page is ready, and release it on failure. A duplicate request uses its original reservation. At the limit, owners can still ask the assistant questions, edit manually, and publish. Let operators turn registration off and suspend an account or website.
3. Customer sites use `*.arcanesite.com`, separate from the dashboard (`arcanesitestudio.com`) and the marketing site (`arcanesites.com`), so an abuse report or blocklist entry for one site does not affect them or their email. Keep this domain stable, because moving later changes addresses customers may have shared. Publish terms and a privacy policy.
4. Send contact form notifications to the verified site owner, free on every plan. Save every accepted submission to the inbox before queuing email. Email delivery failures and exhausted sending allowances leave contact collection available. Use a monthly sending allowance with no automatic overages.
5. Add custom domains. Verify domain ownership and working HTTPS before activation. Support bare domains such as `example.com` as well as `www`, or give owners clear redirect steps. Check public pages, media, forms, and canonical URLs. Retain the hosted subdomain so the same publication can go back to it.
6. Render published pages on the server so their content is in the HTML for search engines and link previews. Built December 16, 2026; verify it on staging.
7. Launch billing after custom domains work end to end. Before building it, ask a few businesses to pay, by manual invoice if needed. Explain each upgrade where owners use it. Show when paid access ends and when the custom address will stop serving the site. After the communicated grace period, serve the same publication at its reserved hosted address. Owners retain their drafts, editor access, and inbox. Add the Free badge in the same release, controlled by hosted-service configuration, so Plus can remove it from that day.
8. Add visitor confirmations to Plus, with editable acknowledgement and sign-off. Limit them, since anyone can type any address into a form.

Decided December 14, 2026: build custom domains before any billing code, sell Plus per website at a price the operator can configure, and add a Plan and billing page for owners along with billing. Until then an admin enables custom domains per website. Start Plus at about $10 a month or $96 a year per website, and confirm the price and AI and email allowances after measuring usage and delivery costs. Start with included allowances and no automatic overages. Reusable brand kits and saved section presets are candidates for later Plus customization.

Built December 14, 2026: the Plus AI allowances, the Free badge, and visitor confirmations. Step 4, owner notifications, is built too. The allowance defaults (Free: 1 generation and 5 page edits per account; Plus: 5 and 100 per website each month) are provisional until usage is measured.

### Next up

Added December 18, 2026 from a review of what other website builders offer. Build in this order. The first three give Arcane Sites something concrete to say that hosted builders do not. Each item keeps core workflows deployable on a self-hosted install, and anything sold stays outside the editing and publishing flow.

1. **Search plumbing.** A generated `sitemap.xml` and a `robots.txt` for each published site, honoring the hide-from-search setting. Redirects, and a custom 404 page. These are small and are the first things people look for when moving from another builder.
2. **Privacy-friendly analytics.** Built December 19, 2026: server-side visit counts for each site, with no cookies, no scripts on published pages, and no cookie banner, shown on an **Analytics** screen in the dashboard. Free shows 30 days and Plus 12 months. See [Architecture](ARCHITECTURE.md#analytics). Verify it on staging.
3. **Full site export.** One download of the published site as static HTML plus its images, so owners can always leave and self-hosters can serve it anywhere. Pair it with a clear self-hosting guide.
4. **Agent access (MCP), hosted only.** Added December 21, 2026; not started. Let an owner connect their own AI client to read their websites and edit drafts and previews over MCP with a per-account token. Plus includes full draft editing; Free may get a small read-only or rate-limited taste, to be decided with measured usage. It costs little to offer, since the owner's own model does the work and the built-in `AiAllowance` is not involved, but the server still pays for writes, validation, revisions, and image storage. It is a hosted-service feature: self-hosted installations do not expose it, and the plan check sits where the token is issued, not in the editor or renderer. Tokens never publish by default; publishing stays a separate step in the dashboard or behind an explicit extra scope. Reuse the Puck validator and the `AssistantBlocks` rules so an agent cannot write what the editor would refuse, add per-account rate limits, and keep revision restore points. Build it after the launch blockers above (billing cutover, downgrade handling, custom domains end to end) and once the Plus price and allowances are settled.
5. **Embed and custom code.** A header and body snippet for analytics, pixels, and chat widgets. Decide whether it joins custom CSS under Plus. Treat it as untrusted owner code and keep it out of the dashboard origin.
6. **Page types for small personal sites.** Link-in-bio, one-page business card, portfolio, and a family or event page with RSVP, built on the existing blocks and page templates.
7. **More forms.** Custom fields, a newsletter signup, and a connection to an email service. Reuse the inbox and the sending limits.
8. **A payment link block.** A button that opens a Stripe payment link. This covers most solo sellers without building a shop.
9. **Blog or collections.** Posts with a list page and individual pages. This is the largest gap and the largest build, so schedule it after the items above.
10. **Later.** Roles and collaboration, and multiple languages. These matter less for solo operators, hobbyists, and families.

Where Arcane Sites should stand apart: self-hosting and portability, privacy by default, an assistant that only edits private drafts with validated blocks and keeps undo and restore points, purpose-built page types for personal sites, and plain pricing. Weigh new work against those.

### License

Arcane Sites is licensed under AGPL-3.0-or-later. Before releasing the source, add a visible source link to the app and published sites, and decide what outside contributors must agree to. Without a contributor agreement, Arcane Tech cannot later relicense their work.

See [Progress](PROGRESS.md) for the latest implementation status.

The existing Ploi deployment is staging. The dashboard is at `app.arcanesitestudio.com` and published sites use `*.arcanesite.com`. The marketing site is at `arcanesites.com`, and the old `studio.arcanesites.com` host redirects to the dashboard. Use test accounts and preserve existing data while exercising workflows. Operational checks remain in [operations](PILOT-OPERATIONS.md). The owner handles alerts and backups.

Keep public site addresses independent of the serving infrastructure. After the first hosted workflow is verified, prove that a second origin can serve an approved publication, its media, and its contact forms under the same public address. A dedicated Ploi origin, Cloudflare delivery, and external targets such as Vercel are options. Add provider integrations after that serving contract is verified.
