# Staging operations

The existing Ploi deployment is staging. The dashboard is at `https://app.arcanesitestudio.com`, its direct health endpoint is `https://app.arcanesitestudio.com/up`, and published sites use `https://<site>.arcanesite.com`. Record the environment, date, result, and owner for operational exercises. Do not restore test data over an active database or send test email to real customers. The owner handles backups and alerts.

## Deployment

- Keep staging data, credentials, and media separate from any future production environment. Restrict access as appropriate before introducing real customer data.
- Deploy a reviewed revision with a script that stops on the first failure. Run migrations before caching routes or generating frontend route bindings; build the locked dependencies and restart the supervised queue worker after deployment.
- Verify the dashboard and `/up` over HTTPS. Check the configured application URL, publishing domain, wildcard DNS and TLS, proxy headers, and session cookie scope before testing customer subdomains.
- The existing Ploi site has since deployed successfully, uses MySQL and private R2 media, and has a supervised queue worker and health URL. Its deployment script stops on errors and restarts the worker, but still runs migrations after the frontend build; correct that ordering.

- Published pages are rendered on the server by Node. The deploy script must run `npm run build`, which builds that bundle too. After deploying, view the source of a published page and confirm its text is in the HTML. If only an empty `published-site` element appears, set `PUBLISHED_RENDERER_NODE` to the full path of `node` for the PHP user and check the log.

## Custom domains

Not yet set up on staging. Each step changes shared infrastructure, so do them in order and check the dashboard and a published site after the web server change.

1. In Cloudflare, enable Cloudflare for SaaS on the `arcanesite.com` zone (SSL/TLS, Custom Hostnames). It needs a payment method; the first 100 hostnames are free.
2. Add a proxied `origin.arcanesite.com` A record for the server and set it as the fallback origin. Add a proxied `customers.arcanesite.com` CNAME to it.
3. Create an API token limited to that zone with SSL and Certificates edit permission.
4. Make this site's Nginx server block the default for unknown hostnames on port 443, because Cloudflare forwards the customer's hostname. Other sites share the server, so check for an existing default first.
5. Set `CUSTOM_DOMAIN_TARGET=customers.arcanesite.com`, `CUSTOM_DOMAIN_PROVIDER=cloudflare`, `CLOUDFLARE_SAAS_TOKEN`, and `CLOUDFLARE_ZONE_ID`, add `origin` to `PUBLISHING_RESERVED_SUBDOMAINS`, then redeploy and check that the queue worker restarted.
6. Enable one test website, connect a domain you own, and confirm HTTPS, images, the contact form, and disconnecting.

The zone's SSL mode is Full, which does not verify the origin certificate. A Cloudflare origin certificate would allow Full (strict).

## Billing

Not yet set up. Do these in a Stripe sandbox first; live mode needs its own product, key, webhook, and portal settings. Keep keys out of chat and the repository.

1. Create a product named `Arcane Sites Plus` with two recurring prices, monthly and yearly, and copy both price IDs.
2. Create a restricted API key with write access to Customers, Subscriptions, Checkout Sessions, and Customer portal, and read access to Prices, PaymentMethods, and Invoices. If a request is refused, the Stripe logs name the missing permission.
3. Add a webhook endpoint for `https://app.arcanesitestudio.com/stripe/webhook` on API version `2026-08-26.dahlia` with `customer.subscription.created`, `customer.subscription.updated`, `customer.subscription.deleted`, `customer.updated`, `customer.deleted`, `payment_method.automatically_updated`, `invoice.payment_action_required`, and `invoice.payment_succeeded`.
4. In the customer portal settings, allow updating the payment method, viewing invoices, and cancelling at the end of the period. If the account's default portal already serves another product, create a separate portal configuration through the API and set `STRIPE_PORTAL_CONFIGURATION` to its ID instead.
5. In the subscription settings, which apply to the whole Stripe account, choose what happens when retries run out: cancel the subscription or mark it unpaid. Either removes Plus. Turn on Stripe's customer emails for failed payments.
6. Set `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET`, `STRIPE_PRICE_MONTHLY`, and `STRIPE_PRICE_YEARLY`, plus `STRIPE_PORTAL_CONFIGURATION` if used, in the site environment and redeploy.
7. With a [test card](https://docs.stripe.com/testing), buy Plus for a test website, confirm the webhook delivery succeeds and the plan appears, cancel in the portal, and confirm the end date shows.

Before charging real money: add billing terms (renewal, cancellation, refunds) to the terms, name Stripe in the privacy policy, decide how to handle refunds and disputes, and check whether you must collect sales tax. Stripe Tax needs registrations and product tax codes before `automatic_tax` does anything, and it is not turned on in the code.

## Visit counts

Run Laravel's scheduler so old counts and visitor hashes are removed: a Ploi cron job running `php artisan schedule:run` every minute (self-hosters add the same to their crontab). Until it runs, visitor hashes are never deleted, which weakens the privacy promise on the Analytics screen. On staging, where Cloudflare proxies requests, set `ANALYTICS_IP_HEADER=CF-Connecting-IP`; without it all visitors share the proxy's address and count as one a day. Confirm by opening a published page from two networks and reading the Analytics screen.

## Website limit

With account plans on, the scheduler also runs `billing:site-limit` daily. It emails accounts over their limit and archives extra websites 30 days later, so it needs a working mailer and queue worker. Admin accounts are exempt; give the account that owns the public example websites admin access or Plus.

## Admin access

Register and verify the account, turn on two-factor authentication under Security settings, then run `php artisan admin:set you@example.com` on the server. Add `--revoke` to remove access. The admin area is at `/admin`.

Selling Plus also turns on the AI allowances and the Free-site badge for every website without Plus, at once, and limits each account to one website without it. Visitor confirmations need a running queue worker and a working mailer with a verified `MAIL_FROM_ADDRESS`. Change the limits with the `AI_*` and `CONFIRMATIONS_*` settings in `.env.example`.

Owners are emailed about new contact messages on every installation, which needs the same queue worker and mailer.

## AI usage

Each provider response that reports usage adds a row to `ai_usage_records`. The admin area shows totals by month, operation, and model. To query them directly:

```sql
SELECT operation, model, COUNT(*) AS calls,
       ROUND(AVG(input_tokens)) AS avg_input, SUM(input_tokens) AS input, SUM(cached_input_tokens) AS cached_input,
       ROUND(AVG(output_tokens)) AS avg_output, SUM(output_tokens) AS output
FROM ai_usage_records
GROUP BY operation, model;
```

Multiply by the model's current prices to estimate cost, charging cached input at its own rate. After deployment, submit one generation and one page edit on staging and confirm that both add a row.

## Backup and restore

- Back up the database and private media together (the R2 bucket when configured, otherwise `storage/app/site-media`). Protect backups, retain them outside the application host, and include the application key in separately protected recovery material. Confirm retention and ownership with the operator.
- Restore into an isolated environment, never the active database. Check accounts, sites, pages, drafts, revisions, publications, and representative uploaded files; verify published pages and private media permissions. Record restore duration and the backup timestamp.
- On 2026-12-12 a HomePC DDEV SQL export was imported into a newly created temporary database. Counts matched for users (1), sites (1), pages (1), and migrations (14); the temporary database was removed. This checks only a local database copy, not media recovery, off-host backups, or staging recovery.

## Monitoring and response

- Monitor HTTPS availability, database connectivity, disk usage, queue worker status, queued and failed jobs, and application errors. Assign an alert recipient and exercise an alert and its recovery.
- Check `php artisan queue:failed` and worker logs without exposing provider responses or customer content. Do not retry failed jobs blindly; diagnose whether the action is safe to repeat first.

## Mail and account recovery

- Postmark delivered a test message to the owner, who also reported that verification and password reset work. Verify the full registration and account recovery workflow on the staging HTTPS origin when exercising the app.
- Local DDEV uses a local environment and is not evidence of external mail delivery. Review the configured `APP_URL` for background-generated links.

## Abuse and support

- Exercise login throttling, invalid or expired recovery links, contact form origin checks, honeypot and rate limits, cross-account access, and unpublish in staging. Use test accounts and test domains.
- Agree on who receives abuse reports and how to suspend or unpublish an affected site, preserve relevant evidence, communicate with the owner, and recover service. Avoid storing credentials or customer content in incident notes.
