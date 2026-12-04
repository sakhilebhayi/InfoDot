# 06 Ecosystem integration

Everything here is PROPOSED unless marked VERIFIED against the repository on 2026-12-05. Index: [00-README](00-README.md).

## What exists today (VERIFIED in the InfoDot repository)
- Business identity: `Team` with `TeamProfile`, and business verification (`BusinessVerification` with statuses pending, under review, info required, verified, rejected, suspended, revoked, expired, withdrawn; `VerificationService`).
- A **member-to-member ownership swap**: `App\Actions\Teams\TransferTeamOwnership` hands a company to an existing member (the two swap roles, seats unchanged, audit trail and in-app notices). It does **not** support transfer to an outside buyer, evidence review or credential separation. Dot.Legacy would extend this, not replace it.
- Business directory, enquiries/inbox, gigs, attachments, notification preferences, the platform entitlement model and per-company platform activation, a guided growth journey in progress, and the support desk.
- Dot.Finance is a separate Dot platform. Whether it can take third-party payments or hold funds is NOT verified here; nothing below assumes it can.

## Proposed integration points
| Platform | Role for Dot.Legacy | Status |
|---|---|---|
| InfoDot | Central identity, business profiles, discovery, knowledge, accounts and access, notifications | PROPOSED |
| Dot.Finance | Future payment processing for service fees and subscriptions; billing records; post-acquisition finance administration. Remains the central payment engine; users may start payments from other Dot platforms. **No escrow or regulated settlement implied.** | FUTURE, REQUIRES REVIEW |
| Dot.Files | Secure document storage, due diligence documents, ownership transfer papers, version history | FUTURE |
| Dot.HR | Employee and management transition, authorised admin changes, post-acquisition HR | FUTURE |
| Dot.Projects | Handover and integration projects, improvement plans | PROPOSED |
| Dot.Tasks | Due diligence checklists, transfer tasks, professional follow-ups | PROPOSED |
| Dot.Analytics | Post-acquisition performance reporting and growth measurement | FUTURE |
| Dot.Brains | Possible AI assistance for preparation and discovery. AI output is labelled and never replaces professional advice | FUTURE |

## Ownership transfer is several events, not one
Keep these separate; a completed marketplace stage must not automatically move any of them:
1. Legal ownership of the business (happens outside InfoDot, with professionals).
2. Control of the InfoDot business profile.
3. Platform administration.
4. Employee access.
5. Documents and records.
6. Operational responsibility.

### Proposed controlled transition (12 steps)
1. Seller and buyer identify the intended legal transaction.
2. Professionals assist where required.
3. The parties establish the legal completion conditions.
4. Authorised parties provide evidence of the ownership change.
5. InfoDot reviews the business profile ownership change.
6. The new authorised representative is approved.
7. Administrative access is reassigned securely.
8. Former owner access is reviewed and revoked where appropriate.
9. Existing users and permissions are reviewed.
10. Historical financial and operational records are preserved.
11. Audit trails remain intact.
12. The new owner begins a guided continuity journey.

Hard rules: never transfer the previous owner's login credentials; the new owner uses their own verified account; historical ownership is kept distinct from current control; platform entitlements and paid licences are reviewed (they belong to the company, not the person: REQUIRES REVIEW against the licensing model).
