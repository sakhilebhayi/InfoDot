# Rotating a platform's service secret

Owner decision 2026-12-04: rotate the platform secrets. Each platform proves itself to InfoDot with `Authorization: Bearer <secret>`
(code redemption, the company platforms read, resource registry). InfoDot holds `ECOSYSTEM_SECRET_<KEY>` for each of the 24 platforms
and the platform holds the same value in its own `.env`. A secret that leaks can no longer map every company (the platforms read now
answers only about companies that hold the caller), but it should still be replaced.

InfoDot accepts **two** values per platform while one is being replaced: `ECOSYSTEM_SECRET_<KEY>` (current) and
`ECOSYSTEM_SECRET_<KEY>_NEXT` (replacement). That makes a rotation a three-step change with no downtime.

## For each platform (one at a time; Finance last)

1. Make a new value: `openssl rand -hex 32`. Put it in the password manager under the platform's name. Never in chat, a commit or a log.
2. InfoDot host `.env`: add `ECOSYSTEM_SECRET_<KEY>_NEXT=<new value>`, then `php artisan config:cache`. InfoDot now accepts both.
3. The platform's host `.env`: change its secret (the variable that platform sends to InfoDot) to the new value, then `php artisan config:cache`. Check one real sign-in from that platform.
4. InfoDot host `.env`: set `ECOSYSTEM_SECRET_<KEY>=<new value>`, delete the `_NEXT` line, `php artisan config:cache`. The old value stops working.
5. Note the date in the password manager. Do the next platform.

If step 3 fails, put the platform's old secret back: InfoDot still accepts it until step 4. Nothing else changes.

## Who can do it
The host `.env` files are not in the repository and no workflow edits them, so this is a host action for the owner (cPanel File Manager or SSH).
Ask the assistant to walk through it one platform at a time, or to build a workflow like the Ehail mail-config one if you want it automated.
