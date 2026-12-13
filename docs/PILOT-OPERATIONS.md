# Private pilot preparation

The pilot is not ready until these checks pass in a separate staging environment. Record the environment, date, result, and owner for each exercise. Do not restore test data over an active database or send test email to real customers.

## Deployment

- Use an isolated database, private media directory, application key, mail configuration, and hostname for staging. Restrict access to the intended pilot team.
- Deploy a reviewed revision with a script that stops on the first failure. Run migrations before caching routes or generating frontend route bindings; build the locked dependencies and restart the supervised queue worker after deployment.
- Verify the dashboard and `/up` over HTTPS. Check the configured application URL, publishing domain, wildcard DNS and TLS, proxy headers, and session cookie scope before testing customer subdomains.
- The existing Ploi `arcanesites.com` site reported failed deployments on 2026-12-12. Its last recorded build could not find generated `routes/proposals`; the Ploi deploy script did not stop after errors and ran migrations after the build. It has no staging site, configured site queue worker, or health URL. Investigate and correct the actual staging configuration before deploying.

## Backup and restore

- Back up the database and private media together (the R2 bucket when configured, otherwise `storage/app/site-media`). Protect backups, retain them outside the application host, and include the application key in separately protected recovery material. Confirm retention and ownership with the operator.
- Restore into an isolated environment, never the active database. Check accounts, sites, pages, drafts, revisions, publications, and representative uploaded files; verify published pages and private media permissions. Record restore duration and the backup timestamp.
- On 2026-12-12 a HomePC DDEV SQL export was imported into a newly created temporary database. Counts matched for users (1), sites (1), pages (1), and migrations (14); the temporary database was removed. This checks only a local database copy, not media recovery, off-host backups, or staging recovery.

## Monitoring and response

- Monitor HTTPS availability, database connectivity, disk usage, queue worker status, queued and failed jobs, and application errors. Assign an alert recipient and exercise an alert and its recovery.
- Check `php artisan queue:failed` and worker logs without exposing provider responses or customer content. Do not retry failed jobs blindly; diagnose whether the action is safe to repeat first.

## Mail and account recovery

- Configure a staging mail transport and sender. Verify delivery to a controlled test mailbox and confirm verification and password-reset links use the staging HTTPS origin. Complete registration, email verification, password reset, and sign-in with a test account.
- Local DDEV uses a local environment and is not evidence of external mail delivery. Review the configured `APP_URL` for background-generated links.

## Abuse and support

- Exercise login throttling, invalid or expired recovery links, contact form origin checks, honeypot and rate limits, cross-account access, and unpublish in staging. Use test accounts and test domains.
- Agree on who receives abuse reports and how to suspend or unpublish an affected site, preserve relevant evidence, communicate with the owner, and recover service. Avoid storing credentials or customer content in incident notes.
