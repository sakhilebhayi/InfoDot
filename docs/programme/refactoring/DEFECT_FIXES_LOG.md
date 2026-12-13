# Defect fixes log

The defects found while reading (Phase 4 and Phase 5 close-out reports, section F), fixed smallest first on the owner's go of 2026-12-12. Each batch commits its tests first, on their own, failing on the unchanged code; then the fix. Wording that needs the owner's own words, and anything that needs a decision, is left for the owner.

## Batch 1

| Defect | Found in | Fix |
|---|---|---|
| A licence reminder whose recipients had no email address was recorded as sent and counted | 5c | A reminder that reached nobody is never recorded; the next run tries again, so it goes once the owner has an address |
| "renew with 1 licences instead" | 5c | "1 licence" in the singular (email wording) |
| "Already in the company" was checked with exact capitals, so a member's address written differently got an invitation | 5d | Compared without regard to capitals, as the in-app invitation lookup already did |
| An unknown security notice kind was sent as "Two-factor sign-in was turned off" | 5e | Every kind is listed; an unknown one is refused when the mail is made. No caller passes one today |

**Tests edited, not just added:** four Phase 5 pins recorded these defects as they were, and now expect the fix: `LicenceRemindersPinTest` (two), `InviteTeamMemberPinTest` (one), `AccountMailsPinTest` (the `unknown_kind` rows replaced by a refusal test).

**Left alone, related:** the invitation's "already invited" rule and the clean-up of expired invitations still compare addresses as the database does (exact capitals on PostgreSQL). Changing them widens the fix; reported for a later batch.

**Checks:** full suite 5,551 passed; PHPStan clean, baseline 58 of 58; Pint clean on the changed files.
