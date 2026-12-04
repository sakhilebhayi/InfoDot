# 09 Technical architecture concept

Index: [00-README](00-README.md). CONCEPT only. No tables, models, routes or migrations have been created. Names are conceptual.

## Repository context (VERIFIED 2026-12-05)
Laravel 12 on PHP 8.4+ (composer requires `^8.4`; local PHP is 8.5), Jetstream 5, Livewire 3, Tailwind 4 via Vite, PHPUnit, PHPStan level 5, kernel-style structure (Laravel 10 layout). Companies are `Team` records with a one-to-one `TeamProfile`; the owner is `teams.user_id` and members are in `team_user` with roles. Existing, reusable pieces: business verification (`BusinessVerification`, `VerificationEvent`, `VerificationService`), the directory (`BusinessDirectory`), enquiries and inbox (`Enquiry`, `EnquiryMessage`, `EnquiryService`), attachments on a private disk (`AttachmentService`), notification preferences and in-app notices, an audit-event pattern (`TeamLicenceEvent`, `SupportEvent`, `GigEvent`), explainable recommendations (`PlatformRecommender`), the gig workflow and payment event records, `TransferTeamOwnership` (member to member only), and the journey service. Reuse these before creating anything new.

## Module boundaries (PROPOSED)
`App\Services\Legacy\*` (readiness, listings, matching, interest, transition), `App\Models\Legacy*`, `App\Http\Controllers\Legacy\*`, `resources/views/legacy/*`, `config/legacy.php`, routes grouped under `/legacy` behind a feature switch (default off). Keep a clear seam so it can be lifted into a standalone Dot platform later.

## Conceptual entities (names from the brief; relationships PROPOSED)
- LegacyBusinessProfile: extends Team context with exit intent, readiness summary, visibility.
- SuccessionAssessment, SuccessionAssessmentResponse: versioned answers and computed result.
- BusinessListing: category, coded public summary, private detail, status lifecycle, owning Team and authorising User.
- BuyerProfile (user or organisation Team), AcquisitionRequirement (many per buyer).
- BuyerSellerMatch: listing, requirement, score components, explanation text, created and dismissed history.
- ExpressionOfInterest: buyer, listing, status, seller decision, reason.
- ConfidentialityAgreement: parties, version of the text, signed at, expiry, status.
- ProfessionalProfile, ProfessionalVerification (credentials, checked by, checked at, expiry, status).
- TransactionWorkspace, TransactionMilestone (the 13 stages), DueDiligenceItem.
- SecureDocument (owner, workspace, version, access grants with expiry and revocation).
- OwnershipTransferRequest, OwnershipTransferApproval.
- LegacyAuditEvent: append-only record of every disclosure, decision and access.

## Roles and permissions (PROPOSED)
Seller (company owner only to list or release documents: align with InfoDot's owner-only rules for money and ownership), Buyer, Professional, Moderator, Administrator. Authority to list requires being the owner or an authorised administrator and passes verification. Document access is per document and per party, checked server side.

## Lifecycles (PROPOSED)
Listing: draft, submitted, in review, published, paused, under offer, withdrawn, closed. Buyer profile and seller profile: draft, active, paused, closed. Interest: submitted, accepted, declined, withdrawn, lapsed. Transfer request: submitted, evidence requested, under review, approved, rejected, applied.

## Integration points
Verification service for business and professional checks; notification system and preferences (new category Legacy); the journey service (a post-acquisition continuity journey); Dot.Files and Dot.Tasks and Dot.Projects through the existing platform entitlement and SSO model; Dot.Finance for payments later (see [06](06-Ecosystem-Integration.md)).

## Engineering cautions
Confidential data in ranges only unless released; encryption at rest for documents; no personal data in logs; no listing visible before moderation; rate limits on enquiries; matching should be rule-based and explainable first (same approach as the platform recommender); avoid duplicating the directory, enquiry and verification code; accessibility and mobile like the rest of InfoDot.
