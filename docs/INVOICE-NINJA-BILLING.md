# Invoice Ninja account billing (staging only)

Invoice Ninja native Payment Links own subscription creation, invoices, Stripe payments and cancellation. Studio owns account-level entitlements: Free one website, Plus three. The legacy direct Stripe flow remains the default; no production cutover is authorized.

## Sandbox setup

- Use an isolated Invoice Ninja company, Stripe test gateway and Studio staging database.
- Configure a native monthly and/or annual subscription with one recurring USD product, no other or optional items, no trial, discount, plan change, seat or query override; require registration. Studio uses the product's sales price (`price`), not its internal acquisition `cost`. The checkout page shows the final price and tax. Record native subscription hashed IDs, not product IDs.
- Set `BILLING_ACCOUNT_PLANS=true`, `BILLING_PROVIDER=invoice_ninja`, `INVOICE_NINJA_URL`, `INVOICE_NINJA_PORTAL_URL`, `INVOICE_NINJA_API_TOKEN`, `INVOICE_NINJA_PLAN_MONTHLY` / `INVOICE_NINJA_PLAN_YEARLY`, `INVOICE_NINJA_USD_CURRENCY_ID`, and a random 32+ character `INVOICE_NINJA_WEBHOOK_TOKEN` in the environment. Keep checkout disabled until sandbox review.
- Native subscription webhook: POST `/billing/invoice-ninja/webhook` with header `X-Arcane-Webhook-Token`. The native Payment Link posts both eligibility and purchase events inside a JSON `body` envelope; generic events may be flat. Configure eligibility and post-purchase callbacks and a return URL to Studio plan and billing. Verify the installed fork actually enforces eligibility on all purchase entry points. Do not expose links outside the sandbox until duplicate-tab and payment race tests pass.
- An operator must link the verified client/contact before checkout: `php artisan billing:ninja-link user@example.test HASHED_CLIENT_ID`. The API verifies an exact active contact email, explicit USD settings, and unique ownership; no automatic link by email or changes to existing client metadata.
- Run a queue worker and scheduler (every 15 minutes). `php artisan billing:ninja-reconcile` queues authenticated reads and `php artisan billing:ninja-review` shows reconciliation errors. Enable `INVOICE_NINJA_CHECKOUT_ENABLED=true` only in sandbox.

## Eligibility response and returning from checkout

- The eligibility webhook must answer `{"status_code": 200, "message": "Success"}` to allow a purchase. The portal fork continues only when `message` is exactly `Success`; any other message, such as `Eligible`, blocks checkout and shows the generic payment error with that message beneath it. A denial returns a non-200 `status_code` and a customer-facing message. Check the message text, not only the HTTP status, when verifying a deployment.
- Plus is granted only after the purchase webhook runs `ReconcileNinjaAccount`, which can finish after the owner returns to Studio. Starting a checkout sets a 15-minute `billing-awaiting-{user}` marker. While it is set and the account is still Free, the plan page shows a status message, polls every 3 seconds for up to two minutes, and queues a reconcile at most every 10 seconds. The marker clears once Plus is active. A marker left by an abandoned checkout only produces the neutral "If you just paid" message until it expires.

## Security and lifecycle

Native checkout redirects to the purchase page returned by the authenticated subscription API after checking the trusted HTTPS portal origin. Studio does not create recurring invoices. Eligibility checks the known account/contact and existing native schedules; a replayed or forged payment payload cannot grant access. The queue discovers subscriptions for the verified client, rejects ambiguous matches, records recurring ID and configured terms and recomputes coverage from fully paid matching invoices. A provider outage preserves last confirmed paid coverage and bounded renewal grace (default 7 days); cancellation preserves paid coverage but not grace. Customer cancellation and invoice management stay in Invoice Ninja. Deleting a website does not cancel the account subscription. For safety, account deletion with a linked client requires operator review.

Before launch: verify real native callbacks and dates, fully/partially paid invoices, refunds and chargebacks, failed renewals and cancellation, missed callbacks, duplicate checkout races, first-time client onboarding without duplicate clients, user-facing downgrade selection and grace expiry for excess active sites, and desktop/mobile UX. Reconcile legacy Stripe customers before switching. Pricing and legal copy are not finalized. No payment or live configuration was performed.

## Optional application SSO (review only)

When the ArcaneHub billing SSO endpoint is installed on the verified provider, configure `INVOICE_NINJA_SSO_ENABLED=true`, `INVOICE_NINJA_SSO_APP=studio`, and the separate shared `INVOICE_NINJA_SSO_SECRET`. Set `INVOICE_NINJA_PORTAL_URL` to the exact portal HTTPS origin. Keep SSO disabled until Invoice Ninja synthetic tests, company/origin setup and real browser checkout checks pass. The native API token remains company-scoped.

Studio rechecks the existing verified contact link and checkout eligibility, then requests a 60-second one-use code from the provider. Store it in the authenticated Studio session until the local handoff page is loaded; send via a top-level form POST, not in URLs. On failure do not silently fall back to a persistent contact login link. Existing non-SSO mode remains the default. Provider SSO session is restricted to the linked native contact; signing out of Studio does not revoke the separate portal session. No live configuration is changed by this branch.
