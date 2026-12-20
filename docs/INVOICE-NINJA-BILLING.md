# Invoice Ninja billing cutover (draft, phases 1–2)

## Decision

Use the existing Laravel application; no new service or changes to the Invoice Ninja fork. Invoice Ninja owns client records, products, tax calculation, invoices, payment collection (Stripe gateway), refunds and recurring schedules. Studio owns site entitlements and provisioning. Native invoice/recurring invoice records are mapped to one Studio website with unique references. No generic checkout links, no Stripe charge directly from Studio in Invoice Ninja mode.

The legacy Cashier flow and schema remain intact until staging has proven the replacement and the operator has reconciled every old Stripe subscription and checkout. No live migration, product creation, payment, webhook configuration or deployment is performed by this branch.

## Configuration and staging prerequisites

Use a separate Invoice Ninja test company or instance, a Stripe test-mode gateway, a Studio staging database and synthetic users. Do not run initial checkout tests against the existing production client base.

1. Back up the Studio database. Apply migrations and build the front end (Wayfinder generates the cancellation route).
2. In Invoice Ninja, create monthly and annual Plus products as USD unit prices, with product keys AS-PLUS-M / AS-PLUS-Y. Record their hashed product IDs. Verify tax policy and that the client account's effective currency is USD. Studio requires explicit USD settings on linked clients. Product costs are shown before tax; the hosted invoice displays the final total. Validate tax treatment and revised legal copy before launch.
3. Set BILLING_PROVIDER=invoice_ninja, INVOICE_NINJA_URL, INVOICE_NINJA_PORTAL_URL (the trusted HTTPS portal origin), INVOICE_NINJA_API_TOKEN, INVOICE_NINJA_PRODUCT_MONTHLY, INVOICE_NINJA_PRODUCT_YEARLY, INVOICE_NINJA_USD_CURRENCY_ID, and a random 32+ character INVOICE_NINJA_WEBHOOK_TOKEN. Store credentials outside version control. Leave INVOICE_NINJA_CHECKOUT_ENABLED=false until ready for sandbox checkout.
4. Arrange a working queue worker and scheduler (billing:ninja-reconcile every 15 minutes). Set worker timeout and queue retry_after so the retry interval exceeds the reconciliation job timeout. Set INVOICE_NINJA_GRACE_DAYS (default 7, clamped to 0–30). Use HTTPS.
5. In Invoice Ninja configure create/update/delete payment and invoice webhooks targeting /billing/invoice-ninja/webhook, POST, header X-Arcane-Webhook-Token set to the configured secret. Verify payload client_id (root or data.client_id); periodic reconciliation is the fallback. Webhooks are hints only, no event grants access directly.
6. For test checkout only, set INVOICE_NINJA_CHECKOUT_ENABLED=true and clear config cache. New verified users get a client only on purchase; an existing matching email requires an operator link, not another client. Run php artisan billing:ninja-link user@example.test HASHED_CLIENT_ID after verifying actual ownership, contact permissions and USD. Do not overwrite existing contact or client settings. A changed Studio email needs operator review before checkout or portal login.
7. In hosted checkout, explicitly opt in to autobill. Validate that the fork remembers this for the recurring invoice, including if a payment method is already stored. The first invoice must never autobill before consent. Verify direct invitations, portal link and return to Studio. Plan remains Free until reconciled paid status, balance and paid_to_date confirm the mapped product.

## Lifecycle and failure rules

- Each order gets a local reference before the create call. Existing records are recovered by exact recurring invoice number, client ID and reference. An ambiguous create with no remote match must be reviewed, never blindly retried. The same rule governs creating a client. Repeated checkout resumes the pending invoice. A linked client is unique per Studio user.
- The scheduler and webhook jobs read the authenticated recurring invoice and all matching invoices, including archived/deleted records. A fully settled invoice for the expected client, recurring ID, reference and product contributes coverage from its invoice date through one calendar period. Replaying events cannot extend the period. No raw card data enters Studio.
- For previously paid service, preserve verified coverage and a bounded renewal grace period. Refunds/reversals that change invoice settlement cause coverage to be recomputed. A refund or failed API call must not be treated as a new paid invoice. Validate full/partial refunds and disputes against Stripe test mode: if the gateway/fork has not reflected the change in Invoice Ninja, the operator must reconcile it there. Do not accept orders until this behavior is confirmed.
- Cancellation stops the recurring schedule, confirms it is stopped, then cancels unpayable/unpaid outstanding invoices; partial payments require manual review. Retain paid access until its paid-through date. A pending unpaid first invoice is stopped after two days. Archive does not cancel. Site/account deletion shares the checkout lock and fails if cancellation cannot be confirmed.
- Credential outages do not turn off hosted limits or erase known paid coverage. Review failed/incomplete synchronizations with php artisan billing:ninja-review. No sensitive provider response bodies or invitation links in logs. php artisan billing:ninja-reconcile queues an immediate authenticated refresh. Fix issues in Invoice Ninja and rerun; do not delete local references to unknown remote charges.
- A legacy Stripe-linked user cannot start an Invoice Ninja order until their existing account is reviewed. Audit even test users, open checkout sessions, subscription records and customer IDs. Do not remove Cashier/Stripe keys or clear IDs until remote cancellation and expiry are confirmed. After migration, Stripe remains the gateway inside Invoice Ninja.

## Acceptance gates before production

- Run composer ci:check, including new Pest tests; exercise existing self-hosted and Stripe flows and inspect the billing page on phone and desktop.
- Verify client creation/duplicate existing email, verified contact linking, product price, initial invoice creation, failed/abandoned checkout, retry after ambiguous create, repeat clicks, two sites for the same customer, monthly and yearly auto-bill opt-in/renewals, invoice date/timezone boundaries, bad webhook token, duplicates, out-of-order notifications, missed-webhook recovery, partial/unpaid/refunded invoices and payment chargebacks.
- Verify cancel before payment, cancel after payment, expiry, archive, deletion with API outage, and rollback; confirm no new remote invoices after cancel. Review invoice cancellation races with the gateway. Check exact returned invoice paid_to_date for full settlement/refunds and portal links from installed fork.
- Confirm tax treatment, client matching, pricing and checkout expectations. Update privacy/terms to describe Invoice Ninja and Stripe, get operator approval.
- Follow-up before launch: test project creation/status sync to the existing Arcane Tech portal (use stable IDs; do not overwrite unrelated projects) and decide client portal branding; add an operator-facing billing review UI if desired. Once staging acceptance gates are complete, turn off direct Stripe checkout and remove unused Cashier code in a separately reviewed change. Domains/Dynadot and mailbox/MXroute are subsequent phases.

## References

- https://invoiceninja.github.io/docs/user-guide/recurring-invoices
- https://invoiceninja.github.io/docs/developer-guide
- Installed fork source inspected: RecurringInvoiceController, RecurringService::triggeredActions/sendNow, SendRecurring job, InvoiceTransformer, ClientContactTransformer, RecurringInvoiceTransformer, InvoiceFilters and Webhook headers.
