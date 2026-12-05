# Journey emails: going live

Journey emails are off. Nothing is sent until `JOURNEY_MAIL_ENABLED=true` on the host. Do these in order; stop at any step that fails.

1. **Check the host.** `php artisan journey:mail-check`. It must exit clean (real mailer, real SMTP host, real From address). It also shows how many people would get an email on the first run and from which sequences.
2. **Send one sample to yourself.** `php artisan journey:mail-check --send-to=you@yourdomain`. Look in the inbox and spam. Confirm the From name, the layout on a phone, the action link, and that the unsubscribe link opens the confirmation page. Check the message headers show SPF and DKIM passing.
3. **Read the dry run.** `php artisan journey:mail --dry-run`. Look at who gets what. The first run is capped (`JOURNEY_MAIL_PER_RUN`, default 60) and only reaches people whose start point is within `JOURNEY_MAIL_MAX_AGE_DAYS` (default 30).
4. **Publish the DMARC record** (`v=DMARC1; p=none; rua=mailto:dmarc@infodot.co.za`) if not done, so you can see failures.
5. **Switch on.** Set `JOURNEY_MAIL_ENABLED=true`, clear config cache. The hourly `journey:mail` cron (in the essential list) picks it up.
6. **Watch the first day.** Admin, Growth Centre, Journey emails tab: sent, failed, opted out. Any bounce or complaint: `php artisan journey:suppress person@example.com bounce` (or `complaint`). Bounces are not picked up automatically yet.
7. **Switch off at once** if failures climb or complaints arrive: set `JOURNEY_MAIL_ENABLED=false`.
