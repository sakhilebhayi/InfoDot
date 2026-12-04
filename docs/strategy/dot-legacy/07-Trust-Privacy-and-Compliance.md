# 07 Trust, privacy and compliance

Index: [00-README](00-README.md). Nothing here is legal advice or a legal conclusion; every item marked REQUIRES REVIEW needs a qualified South African legal, tax or regulatory professional.

## Legal boundary (REQUIRES REVIEW)
Initially position Dot.Legacy as a marketplace, discovery, education, matching and support-coordination service. Do not assume InfoDot may provide regulated financial advice, act as a licensed intermediary, broker transactions, hold purchase funds, provide escrow, or charge transaction success fees without legal and regulatory review.

## South African areas needing specialist review
- POPIA and personal information (buyer and seller identities, employee and customer data in documents, consent, cross-border sharing, operator agreements).
- Business and company registration and the Companies Act (what changes on a sale and who records it).
- Tax implications of business transfers.
- Employment and employee-transfer considerations.
- Competition law where applicable.
- Financial services and intermediary activity where applicable.
- Professional services and credential verification.
- Contractual confidentiality and non-disclosure arrangements (enforceability of platform-signed NDAs).
- Consumer protection where applicable.
Questions to put to specialists are in [11](11-Decisions-Assumptions-and-Open-Questions.md). Potential support organisations (SEDFA, CIPC, accountants, auditors, attorneys, valuers, M&A firms, industry associations, incubators, financial institutions, enterprise and supplier development programmes) are research targets and collaboration opportunities, **not partners**.

## Risk register (all PROPOSED controls)
| # | Risk | Controls |
|---|---|---|
| 1 | Fraudulent business listings | Business identity verification, authority-to-list check, moderation before publishing |
| 2 | Fake buyers | Identity checks proportionate to risk, seller screening, rate limits |
| 3 | Fake sellers | Same as 1, plus proof of ownership or authority |
| 4 | Misrepresented financial performance | Ranges labelled as seller-stated, "not verified" labels, independent due diligence required, reporting |
| 5 | Incorrect ownership claims | Evidence review, registry cross-check where possible |
| 6 | Unauthorised listings of someone else's business | Authority-to-list verification, takedown and dispute process |
| 7 | Disclosure of confidential information | Controlled disclosure, NDA workflow, document-level access, expiry, revocation, access logs |
| 8 | Fake professional credentials | Credential verification, never show unverified as verified, re-verification dates |
| 9 | Misleading valuations | Valuations only from verified providers, readiness score labelled as not a valuation |
| 10 | Buyers relying on incomplete information | Clear disclaimers, due diligence checklists, independent advice prompts |
| 11 | Sellers sharing sensitive data too early | Staged disclosure defaults, warnings in the listing flow |
| 12 | Impersonation | Verified accounts, name checks (reuse InfoDot anti-impersonation work), reporting |
| 13 | Payment fraud | No payment handling in early phases; later payments only through the central payment platform after review |
| 14 | Buyer and seller disputes | Reporting, escalation path, records preserved; InfoDot does not adjudicate the transaction (REQUIRES REVIEW) |
| 15 | Unauthorised changes to business administration | Controlled ownership transition, evidence, two-person review, audit trail |
| 16 | Data breaches | Encryption, least privilege, retention limits, incident process |
| 17 | Improper use of customer or employee data | Redaction guidance, no personal data in public listings, POPIA-aligned handling |

## Controls to design
Business identity verification (extend InfoDot's existing verification and anti-impersonation work); authority-to-list verification; buyer identity checks proportionate to risk; professional credential verification; moderation and listing approval; reporting and dispute escalation; controlled disclosure; audit logs; role-based permissions; consent management; POPIA-aligned data handling; secure account access (two-factor encouraged for anyone handling documents); clear terms and disclaimers; a standing requirement for independent due diligence.

## Ownership transition safeguards
Evidence of the legal change; review by InfoDot; approval of the new authorised representative; secure access reassignment; review and revocation of former access; preserved history and audit trail; never transfer credentials. See [06](06-Ecosystem-Integration.md).

## Statements Dot.Legacy must always make
Listings and ranges are provided by sellers and are not verified unless stated; readiness scores and matches are not valuations or advice; platform stages are not legal completion; AI output is labelled; users should take independent professional advice.
